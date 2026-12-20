<?php
declare(strict_types=1);

namespace RelaisAsso\Sync;

use PDO;

/**
 * Synchronisation avec l'appli hors-ligne.
 * pull : le référentiel visible par l'utilisateur. push : la file d'envoi du client (idempotente).
 */
final class SyncService
{
    public function __construct(private PDO $pdo) {}

    /**
     * @param array{id:string,role:string} $user
     * @return array<string,list<array<string,mixed>>>
     */
    public function pull(array $user): array
    {
        $scope = $user['role'] === 'admin'
            ? ['', []]
            : ['WHERE a.id IN (SELECT activity_id FROM activity_users WHERE user_id = ?)', [$user['id']]];
        [$where, $args] = $scope;
        $q = fn(string $sql): array => $this->all($sql, $args);

        return [
            'activities' => $q("SELECT a.id, a.name, a.category FROM activities a $where ORDER BY a.name"),
            'members' => $q("SELECT m.id, m.activity_id AS activityId, m.first_name AS firstName, m.last_name AS lastName
                             FROM members m JOIN activities a ON a.id = m.activity_id $where"),
            'sessions' => $q("SELECT s.id, s.activity_id AS activityId, s.date
                              FROM meetings s JOIN activities a ON a.id = s.activity_id $where"),
            'attendances' => array_map(
                static fn(array $r): array => [...$r, 'present' => (bool) $r['present']],
                $q("SELECT t.id, t.meeting_id AS sessionId, t.member_id AS memberId, t.present
                    FROM attendances t JOIN meetings s ON s.id = t.meeting_id JOIN activities a ON a.id = s.activity_id $where"),
            ),
        ];
    }

    /**
     * Rejoue la file du client. Idempotent (clé = id client). Refuse les éléments hors du périmètre
     * de l'utilisateur ; retourne les ids rejetés plutôt que d'échouer en bloc.
     *
     * @param array{id:string,role:string} $user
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
                'session.upsert' => $this->upsertMeeting($user, $p, $now),
                'attendance.upsert' => $this->upsertAttendance($user, $p, $now),
                default => false,
            };
            $ok ? $applied++ : $rejected[] = (string) ($item['id'] ?? '');
        }
        $this->pdo->commit();
        return ['applied' => $applied, 'rejected' => $rejected];
    }

    /** @param array{id:string,role:string} $user */
    private function canAccess(array $user, string $activityId): bool
    {
        if ($user['role'] === 'admin') {
            return true;
        }
        $st = $this->pdo->prepare('SELECT 1 FROM activity_users WHERE activity_id = ? AND user_id = ?');
        $st->execute([$activityId, $user['id']]);
        return (bool) $st->fetchColumn();
    }

    /** @param array{id:string,role:string} $user @param array<string,mixed> $p */
    private function upsertMeeting(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $activityId = $p['activityId'] ?? null;
        $date = $p['date'] ?? null;
        if (!is_string($id) || !is_string($activityId) || !is_string($date)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !$this->canAccess($user, $activityId)) {
            return false;
        }
        $this->pdo->prepare('INSERT OR IGNORE INTO meetings (id, activity_id, date, created_by, created_at) VALUES (?,?,?,?,?)')
            ->execute([$id, $activityId, $date, $user['id'], $now]);
        return true;
    }

    /** @param array{id:string,role:string} $user @param array<string,mixed> $p */
    private function upsertAttendance(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $meetingId = $p['sessionId'] ?? null;
        $memberId = $p['memberId'] ?? null;
        if (!is_string($id) || !is_string($meetingId) || !is_string($memberId) || !is_bool($p['present'] ?? null)) {
            return false;
        }
        $st = $this->pdo->prepare(
            'SELECT m.activity_id FROM meetings m JOIN members b ON b.activity_id = m.activity_id WHERE m.id = ? AND b.id = ?'
        );
        $st->execute([$meetingId, $memberId]);
        $activityId = $st->fetchColumn();
        if (!is_string($activityId) || !$this->canAccess($user, $activityId)) {
            return false;
        }
        $this->pdo->prepare(
            'INSERT INTO attendances (id, meeting_id, member_id, present, updated_at) VALUES (?,?,?,?,?)
             ON CONFLICT (meeting_id, member_id) DO UPDATE SET present = excluded.present, updated_at = excluded.updated_at'
        )->execute([$id, $meetingId, $memberId, (int) $p['present'], $now]);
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
