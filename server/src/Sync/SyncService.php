<?php
declare(strict_types=1);

namespace RelaisAsso\Sync;

use PDO;
use RelaisAsso\Calendar\SchoolCalendar;

/**
 * Synchronisation avec l'appli hors-ligne.
 * pull : le référentiel visible par l'utilisateur. push : la file d'envoi du client (idempotente).
 *
 * Droits (décision 0011) : animateurs et référents d'une activité écrivent ses présences ; les correspondants la
 * lisent ; l'administrateur voit tout mais n'écrit que s'il a l'un des deux premiers rôles sur l'activité.
 * Vérifiés ici, côté serveur, à chaque lecture et écriture.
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
     * @return array<string,mixed>
     */
    public function pull(array $user): array
    {
        [$where, $args] = $this->isAdmin($user)
            ? ['', []]
            : ['WHERE a.id IN (SELECT activity_id FROM activity_roles WHERE person_id = ?)', [$user['id']]];
        $q = fn(string $sql): array => $this->all($sql, $args);

        // SQLite rend des entiers : on renvoie des booléens (null = comme l'activité).
        $flags = static fn(array $rows): array => array_map(static function (array $r): array {
            foreach (['runsSchoolHolidays', 'runsPublicHolidays'] as $k) {
                $r[$k] = $r[$k] === null ? null : (bool) $r[$k];
            }
            return $r;
        }, $rows);

        return [
            'calendar' => (new SchoolCalendar($this->pdo))->current(),
            'activities' => $flags($q("SELECT a.id, a.name, a.category, a.description,
                    a.runs_school_holidays AS runsSchoolHolidays, a.runs_public_holidays AS runsPublicHolidays
                    FROM activities a $where ORDER BY a.name")),
            // Coordonnées (équipe et inscrits) : uniquement pour les activités visibles de la personne (voir $where).
            'team' => $q("SELECT r.activity_id || ':' || r.person_id || ':' || r.role AS id, r.activity_id AS activityId, p.id AS personId,
                                 p.first_name AS firstName, p.last_name AS lastName, p.email, p.phone, r.role
                          FROM activity_roles r JOIN activities a ON a.id = r.activity_id
                          JOIN people p ON p.id = r.person_id $where ORDER BY p.last_name, p.first_name"),
            'slots' => $flags($q("SELECT s.id, s.activity_id AS activityId, s.label, s.weekday, s.start_time AS startTime,
                           s.end_time AS endTime, s.runs_school_holidays AS runsSchoolHolidays, s.runs_public_holidays AS runsPublicHolidays
                           FROM slots s JOIN activities a ON a.id = s.activity_id $where ORDER BY s.weekday, s.start_time")),
            // Le proche à contacter accompagne l'inscription : il n'est pas forcément inscrit lui-même.
            'enrollments' => array_map(static function (array $r): array {
                $contact = $r['cFirstName'] === null ? null : [
                    'firstName' => $r['cFirstName'], 'lastName' => $r['cLastName'], 'email' => $r['cEmail'], 'phone' => $r['cPhone'],
                ];
                unset($r['cFirstName'], $r['cLastName'], $r['cEmail'], $r['cPhone']);
                return [...$r, 'contact' => $contact];
            }, $q("SELECT e.id, e.slot_id AS slotId, p.id AS personId,
                          p.first_name AS firstName, p.last_name AS lastName, p.email, p.phone, e.left_at AS leftAt,
                          c.first_name AS cFirstName, c.last_name AS cLastName, c.email AS cEmail, c.phone AS cPhone
                   FROM enrollments e JOIN slots s ON s.id = e.slot_id JOIN activities a ON a.id = s.activity_id
                   JOIN people p ON p.id = e.person_id LEFT JOIN people c ON c.id = p.contact_id $where")),
            'sessions' => $q("SELECT x.id, x.slot_id AS slotId, x.date, x.validated_at AS validatedAt
                              FROM sessions x JOIN slots s ON s.id = x.slot_id JOIN activities a ON a.id = s.activity_id $where"),
            'attendances' => array_map(
                static fn(array $r): array => [...$r, 'present' => $r['present'] === null ? null : (bool) $r['present']],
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
                'session.validate' => $this->validateSession($user, $p, $now),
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
     * Écriture des présences : animateur ou référent de l'activité seulement.
     *
     * @param array{id:string} $user
     */
    private function canWrite(array $user, string $activityId): bool
    {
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
        // Ignoré parce que la séance existe sous un autre identifiant : le dire, sinon ses présences se perdent.
        $st = $this->pdo->prepare('SELECT 1 FROM sessions WHERE id = ? AND slot_id = ? AND date = ?');
        $st->execute([$id, $slotId, $date]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Termine l'appel : les inscrits sans présence ni absence deviennent absents. Une marque déjà reçue, d'où
     * qu'elle vienne, n'est jamais remplacée. Rejouer la validation garde le premier auteur.
     *
     * @param array{id:string} $user
     * @param array<string,mixed> $p
     */
    private function validateSession(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        if (!is_string($id)) {
            return false;
        }
        $st = $this->pdo->prepare('SELECT s.activity_id, x.slot_id FROM sessions x JOIN slots s ON s.id = x.slot_id WHERE x.id = ?');
        $st->execute([$id]);
        $session = $st->fetch();
        if ($session === false || !$this->canWrite($user, $session['activity_id'])) {
            return false;
        }

        $this->pdo->prepare('UPDATE attendances SET present = 0, updated_at = ?, updated_by = ? WHERE session_id = ? AND present IS NULL')
            ->execute([$now, $user['id'], $id]);
        $insert = $this->pdo->prepare(
            'INSERT OR IGNORE INTO attendances (id, session_id, enrollment_id, present, updated_at, updated_by) VALUES (?,?,?,0,?,?)'
        );
        foreach ($this->all('SELECT id FROM enrollments WHERE slot_id = ? AND left_at IS NULL', [$session['slot_id']]) as $e) {
            $insert->execute([Ids::attendance($id, $e['id']), $id, $e['id'], $now, $user['id']]);
        }
        $this->pdo->prepare('UPDATE sessions SET validated_at = ?, validated_by = ? WHERE id = ? AND validated_at IS NULL')
            ->execute([$now, $user['id'], $id]);
        return true;
    }

    /** @param array{id:string} $user @param array<string,mixed> $p */
    private function upsertAttendance(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $sessionId = $p['sessionId'] ?? null;
        $enrollmentId = $p['enrollmentId'] ?? null;
        $present = $p['present'] ?? null;
        if (!is_string($id) || !is_string($sessionId) || !is_string($enrollmentId)
            || !array_key_exists('present', $p) || !($present === null || is_bool($present))) {
            return false;
        }
        // L'inscription doit appartenir au créneau de la session.
        $st = $this->pdo->prepare(
            'SELECT s.activity_id, x.validated_at FROM sessions x JOIN slots s ON s.id = x.slot_id
             JOIN enrollments e ON e.slot_id = x.slot_id WHERE x.id = ? AND e.id = ?'
        );
        $st->execute([$sessionId, $enrollmentId]);
        $row = $st->fetch();
        if ($row === false || !$this->canWrite($user, $row['activity_id'])) {
            return false;
        }
        // Appel terminé : « non renseigné » (envoi tardif d'un appareil hors ligne) vaut absent.
        if ($present === null && $row['validated_at'] !== null) {
            $present = false;
        }
        $this->pdo->prepare(
            'INSERT INTO attendances (id, session_id, enrollment_id, present, updated_at, updated_by) VALUES (?,?,?,?,?,?)
             ON CONFLICT (session_id, enrollment_id) DO UPDATE SET present = excluded.present,
               updated_at = excluded.updated_at, updated_by = excluded.updated_by'
        )->execute([$id, $sessionId, $enrollmentId, $present === null ? null : (int) $present, $now, $user['id']]);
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
