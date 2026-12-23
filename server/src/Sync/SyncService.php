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
    private const ACTIVE_SEASON = "(SELECT id FROM seasons WHERE status = 'active')";

    private const REASON_MAX = 200;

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
            : ['WHERE a.id IN (SELECT activity_id FROM activity_roles WHERE person_id = ? AND season_id = ' . self::ACTIVE_SEASON . ')', [$user['id']]];
        $q = fn(string $sql): array => $this->all($sql, $args);
        // Créneaux utilisables : validés, de la saison active.
        $slotWhere = ($where === '' ? 'WHERE' : "$where AND") . " s.status = 'approved' AND s.season_id = " . self::ACTIVE_SEASON;
        $teamWhere = ($where === '' ? 'WHERE' : "$where AND") . ' r.season_id = ' . self::ACTIVE_SEASON;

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
                          JOIN people p ON p.id = r.person_id $teamWhere ORDER BY p.last_name, p.first_name"),
            'slots' => $flags($q("SELECT s.id, s.activity_id AS activityId, s.label, s.weekday, s.start_time AS startTime,
                           s.end_time AS endTime, s.runs_school_holidays AS runsSchoolHolidays, s.runs_public_holidays AS runsPublicHolidays
                           FROM slots s JOIN activities a ON a.id = s.activity_id $slotWhere ORDER BY s.weekday, s.start_time")),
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
                   JOIN people p ON p.id = e.person_id LEFT JOIN people c ON c.id = p.contact_id $slotWhere")),
            'sessions' => $q("SELECT x.id, x.slot_id AS slotId, x.date, x.validated_at AS validatedAt,
                                     x.cancelled_at AS cancelledAt, x.cancel_reason AS cancelReason
                              FROM sessions x JOIN slots s ON s.id = x.slot_id JOIN activities a ON a.id = s.activity_id $slotWhere"),
            'attendances' => array_map(
                static fn(array $r): array => [...$r, 'present' => $r['present'] === null ? null : (bool) $r['present']],
                $q("SELECT t.id, t.session_id AS sessionId, t.enrollment_id AS enrollmentId,
                           CASE t.status WHEN 'present' THEN 1 WHEN 'absent' THEN 0 END AS present
                    FROM attendances t JOIN sessions x ON x.id = t.session_id JOIN slots s ON s.id = x.slot_id
                    JOIN activities a ON a.id = s.activity_id $slotWhere"),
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
                'session.cancel' => $this->cancelSession($user, $p, $now),
                'session.restore' => $this->restoreSession($user, $p),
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
     * Écriture des présences : animateur ou référent de l'activité, pour la saison du créneau.
     *
     * @param array{id:string} $user
     */
    private function canWrite(array $user, string $slotId): bool
    {
        // Un créneau non validé ou d'une saison en préparation ne se pointe pas.
        $st = $this->pdo->prepare(
            "SELECT 1 FROM slots s JOIN seasons n ON n.id = s.season_id
             JOIN activity_roles r ON r.activity_id = s.activity_id AND r.season_id = s.season_id
             WHERE s.id = ? AND r.person_id = ? AND s.status = 'approved' AND n.status <> 'preparation'
             AND r.role IN " . self::WRITE_ROLES
        );
        $st->execute([$slotId, $user['id']]);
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
        if (!$this->canWrite($user, $slotId)) {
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
        $st = $this->pdo->prepare('SELECT slot_id FROM sessions WHERE id = ? AND cancelled_at IS NULL');
        $st->execute([$id]);
        $session = $st->fetch();
        if ($session === false || !$this->canWrite($user, $session['slot_id'])) {
            return false;
        }

        $this->pdo->prepare('UPDATE attendances SET status = \'absent\', updated_at = ?, updated_by = ? WHERE session_id = ? AND status IS NULL')
            ->execute([$now, $user['id'], $id]);
        $insert = $this->pdo->prepare(
            'INSERT OR IGNORE INTO attendances (id, session_id, enrollment_id, status, updated_at, updated_by) VALUES (?,?,?,\'absent\',?,?)'
        );
        foreach ($this->all('SELECT id FROM enrollments WHERE slot_id = ? AND left_at IS NULL', [$session['slot_id']]) as $e) {
            $insert->execute([Ids::attendance($id, $e['id']), $id, $e['id'], $now, $user['id']]);
        }
        $this->pdo->prepare('UPDATE sessions SET validated_at = ?, validated_by = ? WHERE id = ? AND validated_at IS NULL')
            ->execute([$now, $user['id'], $id]);
        return true;
    }

    /**
     * La séance n'a pas eu lieu : plus d'appel attendu. Les présences déjà saisies sont conservées. Rejouer
     * l'annulation garde le premier auteur ; le dernier motif reçu l'emporte.
     *
     * @param array{id:string} $user
     * @param array<string,mixed> $p
     */
    private function cancelSession(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $reason = $p['reason'] ?? '';
        if (!is_string($id) || !is_string($reason) || mb_strlen($reason) > self::REASON_MAX || !$this->canWriteSession($user, $id)) {
            return false;
        }
        $this->pdo->prepare('UPDATE sessions SET cancelled_at = COALESCE(cancelled_at, ?), cancelled_by = COALESCE(cancelled_by, ?),
            cancel_reason = ? WHERE id = ?')->execute([$now, $user['id'], trim($reason), $id]);
        return true;
    }

    /** @param array{id:string} $user @param array<string,mixed> $p */
    private function restoreSession(array $user, array $p): bool
    {
        $id = $p['id'] ?? null;
        if (!is_string($id) || !$this->canWriteSession($user, $id)) {
            return false;
        }
        $this->pdo->prepare("UPDATE sessions SET cancelled_at = NULL, cancelled_by = NULL, cancel_reason = '', to_make_up = 0 WHERE id = ?")
            ->execute([$id]);
        return true;
    }

    /** @param array{id:string} $user */
    private function canWriteSession(array $user, string $sessionId): bool
    {
        $st = $this->pdo->prepare('SELECT slot_id FROM sessions WHERE id = ?');
        $st->execute([$sessionId]);
        $slotId = $st->fetchColumn();
        return $slotId !== false && $this->canWrite($user, $slotId);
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
            'SELECT x.slot_id, x.validated_at FROM sessions x
             JOIN enrollments e ON e.slot_id = x.slot_id WHERE x.id = ? AND e.id = ? AND x.cancelled_at IS NULL'
        );
        $st->execute([$sessionId, $enrollmentId]);
        $row = $st->fetch();
        if ($row === false || !$this->canWrite($user, $row['slot_id'])) {
            return false;
        }
        // Appel terminé : « non renseigné » (envoi tardif d'un appareil hors ligne) vaut absent.
        if ($present === null && $row['validated_at'] !== null) {
            $present = false;
        }
        $this->pdo->prepare(
            'INSERT INTO attendances (id, session_id, enrollment_id, status, updated_at, updated_by) VALUES (?,?,?,?,?,?)
             ON CONFLICT (session_id, enrollment_id) DO UPDATE SET status = excluded.status, made_up_on = NULL,
               updated_at = excluded.updated_at, updated_by = excluded.updated_by'
        )->execute([$id, $sessionId, $enrollmentId, $present === null ? null : ($present ? 'present' : 'absent'), $now, $user['id']]);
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
