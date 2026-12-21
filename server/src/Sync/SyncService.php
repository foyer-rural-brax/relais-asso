<?php
declare(strict_types=1);

namespace RelaisAsso\Sync;

use PDO;

/**
 * Synchronisation avec l'appli hors-ligne.
 * pull : le référentiel visible par l'utilisateur. push : la file d'envoi du client (idempotente).
 *
 * Droits (décision 0011) : l'administrateur voit et écrit tout ; animateurs et référents d'une activité écrivent
 * ses présences ; les correspondants la lisent seulement. Vérifiés ici, côté serveur, à chaque lecture et écriture.
 */
final class SyncService
{
    /** Rôles qui déclarent les présences d'une activité. */
    private const WRITE_ROLES = "('animateur','referent')";

    public function __construct(private PDO $pdo) {}

    /**
     * Les inscriptions terminées (`leftAt`) sont renvoyées : les sessions passées affichent leurs noms.
     *
     * @param array{id:string} $user
     * @return array<string,list<array<string,mixed>>>
     */
    public function pull(array $user): array
    {
        [$where, $args] = $this->isAdmin($user)
            ? ['', []]
            : ['WHERE a.id IN (SELECT activity_id FROM activity_roles WHERE person_id = ?)', [$user['id']]];
        $q = fn(string $sql): array => $this->all($sql, $args);

        return [
            'activities' => $q("SELECT a.id, a.name, a.category FROM activities a $where ORDER BY a.name"),
            'slots' => $q("SELECT s.id, s.activity_id AS activityId, s.label, s.weekday, s.start_time AS startTime, s.end_time AS endTime
                           FROM slots s JOIN activities a ON a.id = s.activity_id $where ORDER BY s.weekday, s.start_time"),
            'enrollments' => $q("SELECT e.id, e.slot_id AS slotId, p.id AS personId,
                                        p.first_name AS firstName, p.last_name AS lastName, e.left_at AS leftAt
                                 FROM enrollments e JOIN slots s ON s.id = e.slot_id JOIN activities a ON a.id = s.activity_id
                                 JOIN people p ON p.id = e.person_id $where"),
            'sessions' => $q("SELECT x.id, x.slot_id AS slotId, x.date
                              FROM sessions x JOIN slots s ON s.id = x.slot_id JOIN activities a ON a.id = s.activity_id $where"),
            'attendances' => array_map(
                static fn(array $r): array => [...$r, 'present' => (bool) $r['present']],
                $q("SELECT t.id, t.session_id AS sessionId, t.enrollment_id AS enrollmentId, t.present
                    FROM attendances t JOIN sessions x ON x.id = t.session_id JOIN slots s ON s.id = x.slot_id
                    JOIN activities a ON a.id = s.activity_id $where"),
            ),
        ];
    }

    /**
     * Rejoue la file du client. Idempotent (clé = id client). Refuse les éléments hors du périmètre
     * de l'utilisateur ; retourne les ids rejetés plutôt que d'échouer en bloc.
     *
     * @param array{id:string} $user
     * @param list<array<string,mixed>> $items
     * @return array{applied:int, rejected:list<string>}
     */
    public function push(array $user, array $items): array
    {
        $applied = 0;
        $rejected = [];
        $now = gmdate('c');
        $this->pdo->beginTransaction();
        foreach ($items as $item) {
            $p = is_array($item['payload'] ?? null) ? $item['payload'] : [];
            $ok = match ($item['type'] ?? '') {
                'session.upsert' => $this->upsertSession($user, $p, $now),
                'attendance.upsert' => $this->upsertAttendance($user, $p, $now),
                default => false,
            };
            $ok ? $applied++ : $rejected[] = (string) ($item['id'] ?? '');
        }
        $this->pdo->commit();
        return ['applied' => $applied, 'rejected' => $rejected];
    }

    /** @param array{id:string} $user */
    private function isAdmin(array $user): bool
    {
        $st = $this->pdo->prepare('SELECT is_admin FROM people WHERE id = ? AND active = 1');
        $st->execute([$user['id']]);
        return (int) $st->fetchColumn() === 1;
    }

    /**
     * Écriture des présences : administrateur, animateur ou référent de l'activité (pas le correspondant).
     *
     * @param array{id:string} $user
     */
    private function canWrite(array $user, string $activityId): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }
        $st = $this->pdo->prepare(
            'SELECT 1 FROM activity_roles WHERE activity_id = ? AND person_id = ? AND role IN ' . self::WRITE_ROLES
        );
        $st->execute([$activityId, $user['id']]);
        return (bool) $st->fetchColumn();
    }

    /** @param array{id:string} $user @param array<string,mixed> $p */
    private function upsertSession(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $slotId = $p['slotId'] ?? null;
        $date = $p['date'] ?? null;
        if (!is_string($id) || !is_string($slotId) || !is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $st = $this->pdo->prepare('SELECT activity_id FROM slots WHERE id = ?');
        $st->execute([$slotId]);
        $activityId = $st->fetchColumn();
        if (!is_string($activityId) || !$this->canWrite($user, $activityId)) {
            return false;
        }
        $this->pdo->prepare('INSERT OR IGNORE INTO sessions (id, slot_id, date, created_by, created_at) VALUES (?,?,?,?,?)')
            ->execute([$id, $slotId, $date, $user['id'], $now]);
        return true;
    }

    /** @param array{id:string} $user @param array<string,mixed> $p */
    private function upsertAttendance(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $sessionId = $p['sessionId'] ?? null;
        $enrollmentId = $p['enrollmentId'] ?? null;
        if (!is_string($id) || !is_string($sessionId) || !is_string($enrollmentId) || !is_bool($p['present'] ?? null)) {
            return false;
        }
        // L'inscription doit appartenir au créneau de la session.
        $st = $this->pdo->prepare(
            'SELECT s.activity_id FROM sessions x JOIN slots s ON s.id = x.slot_id
             JOIN enrollments e ON e.slot_id = x.slot_id WHERE x.id = ? AND e.id = ?'
        );
        $st->execute([$sessionId, $enrollmentId]);
        $activityId = $st->fetchColumn();
        if (!is_string($activityId) || !$this->canWrite($user, $activityId)) {
            return false;
        }
        $this->pdo->prepare(
            'INSERT INTO attendances (id, session_id, enrollment_id, present, updated_at) VALUES (?,?,?,?,?)
             ON CONFLICT (session_id, enrollment_id) DO UPDATE SET present = excluded.present, updated_at = excluded.updated_at'
        )->execute([$id, $sessionId, $enrollmentId, (int) $p['present'], $now]);
        return true;
    }

    /** @param list<mixed> $args @return list<array<string,mixed>> */
    private function all(string $sql, array $args): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }
}
