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
    private const NAME_MAX = 100;
    private const COMMENT_MAX = 200;
    private const STATUSES = ['present', 'absent', 'no_class', 'cancelled'];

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
                    a.runs_school_holidays AS runsSchoolHolidays, a.runs_public_holidays AS runsPublicHolidays, a.recurrence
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
            'sessions' => array_map(
                static fn(array $r): array => [...$r, 'toMakeUp' => (bool) $r['toMakeUp']],
                $q("SELECT x.id, x.slot_id AS slotId, x.date, x.validated_at AS validatedAt,
                           x.cancelled_at AS cancelledAt, x.cancel_reason AS cancelReason,
                           x.to_make_up AS toMakeUp, x.makes_up_session_id AS makesUpSessionId
                    FROM sessions x JOIN slots s ON s.id = x.slot_id JOIN activities a ON a.id = s.activity_id $slotWhere"),
            ),
            'attendances' => $q("SELECT t.id, t.session_id AS sessionId, t.enrollment_id AS enrollmentId, t.status, t.made_up_on AS madeUpOn
                    FROM attendances t JOIN sessions x ON x.id = t.session_id JOIN slots s ON s.id = x.slot_id
                    JOIN activities a ON a.id = s.activity_id $slotWhere"),
            'guests' => $q("SELECT g.id, g.session_id AS sessionId, g.first_name AS firstName, g.last_name AS lastName, g.comment
                    FROM guest_attendances g JOIN sessions x ON x.id = g.session_id JOIN slots s ON s.id = x.slot_id
                    JOIN activities a ON a.id = s.activity_id $slotWhere ORDER BY g.created_at"),
        ];
    }

    /**
     * Rejoue la file du client. Idempotent (clé = id client). Refuse les éléments hors du périmètre
     * de l'utilisateur ; retourne les ids rejetés plutôt que d'échouer en bloc. `conflicts` liste les marques d'une
     * autre personne remplacées sans que l'expéditeur les ait vues (le dernier envoi reçu l'emporte, ADR 0004).
     *
     * @param array{id:string} $user
     * @param list<array<string,mixed>> $items
     * @return array{applied:int, rejected:list<string>, conflicts:list<array{sessionId:string,enrollmentId:string,by:string}>}
     */
    public function push(array $user, array $items): array
    {
        $applied = 0;
        $rejected = [];
        $conflicts = [];
        $now = gmdate('c');
        $this->pdo->beginTransaction();
        foreach ($items as $item) {
            $p = is_array($item['payload'] ?? null) ? $item['payload'] : [];
            $ok = match ($item['type'] ?? '') {
                'session.upsert' => $this->upsertSession($user, $p, $now),
                'attendance.upsert' => $this->upsertAttendance($user, $p, $now, $conflicts),
                'session.validate' => $this->validateSession($user, $p, $now),
                'session.cancel' => $this->cancelSession($user, $p, $now),
                'session.restore' => $this->restoreSession($user, $p),
                'guest.upsert' => $this->upsertGuest($user, $p, $now),
                'guest.delete' => $this->deleteGuest($user, $p),
                default => false,
            };
            $ok ? $applied++ : $rejected[] = (string) ($item['id'] ?? '');
        }
        $this->pdo->commit();
        return ['applied' => $applied, 'rejected' => $rejected, 'conflicts' => $conflicts];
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

    /**
     * Crée la séance. Activité hebdomadaire : la date est le lundi de la semaine. `makesUpSessionId` en fait le
     * rattrapage d'une séance annulée « à rattraper » du même créneau (activités à jour fixe).
     *
     * @param array{id:string} $user
     * @param array<string,mixed> $p
     */
    private function upsertSession(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $slotId = $p['slotId'] ?? null;
        $date = $p['date'] ?? null;
        $makesUp = $p['makesUpSessionId'] ?? null;
        if (!is_string($id) || !is_string($slotId) || !$this->isDate($date) || !($makesUp === null || is_string($makesUp))) {
            return false;
        }
        if (!$this->canWrite($user, $slotId)) {
            return false;
        }
        $weekly = $this->isWeekly($slotId);
        if ($weekly && ($makesUp !== null || (new \DateTimeImmutable($date))->format('N') !== '1')) {
            return false;
        }
        if ($makesUp !== null && !$this->canBeMadeUp($makesUp, $slotId, $id)) {
            return false;
        }
        $this->pdo->prepare('INSERT OR IGNORE INTO sessions (id, slot_id, date, created_by, created_at) VALUES (?,?,?,?,?)')
            ->execute([$id, $slotId, $date, $user['id'], $now]);
        // Ignoré parce que la séance existe sous un autre identifiant : le dire, sinon ses présences se perdent.
        $st = $this->pdo->prepare('SELECT makes_up_session_id AS makesUp, cancelled_at AS cancelledAt FROM sessions WHERE id = ? AND slot_id = ? AND date = ?');
        $st->execute([$id, $slotId, $date]);
        $row = $st->fetch();
        if ($row === false) {
            return false;
        }
        if ($makesUp === null || $row['makesUp'] === $makesUp) {
            return true;
        }
        if ($row['makesUp'] !== null || $row['cancelledAt'] !== null) {
            return false;
        }
        // Un rattrapage lui-même annulé libère la séance qu'il désignait.
        $this->pdo->prepare('UPDATE sessions SET makes_up_session_id = NULL WHERE makes_up_session_id = ? AND cancelled_at IS NOT NULL')
            ->execute([$makesUp]);
        $this->pdo->prepare('UPDATE sessions SET makes_up_session_id = ? WHERE id = ?')->execute([$makesUp, $id]);
        return true;
    }

    /** La séance visée est annulée « à rattraper », sur le même créneau, sans autre rattrapage en cours. */
    private function canBeMadeUp(string $target, string $slotId, string $by): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM sessions x WHERE x.id = ? AND x.id <> ? AND x.slot_id = ? AND x.to_make_up = 1
            AND NOT EXISTS (SELECT 1 FROM sessions m WHERE m.makes_up_session_id = x.id AND m.cancelled_at IS NULL AND m.id <> ?)');
        $st->execute([$target, $by, $slotId, $by]);
        return (bool) $st->fetchColumn();
    }

    private function isWeekly(string $slotId): bool
    {
        $st = $this->pdo->prepare("SELECT 1 FROM slots s JOIN activities a ON a.id = s.activity_id WHERE s.id = ? AND a.recurrence = 'weekly'");
        $st->execute([$slotId]);
        return (bool) $st->fetchColumn();
    }

    private function isDate(mixed $date): bool
    {
        return is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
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
     * La séance n'a pas eu lieu : plus d'appel attendu, à rattraper ou non. Les présences déjà saisies sont conservées.
     * Rejouer l'annulation garde le premier auteur ; le dernier motif reçu l'emporte. Activités à jour fixe seulement :
     * sur une activité hebdomadaire, on annule les cours élève par élève.
     *
     * @param array{id:string} $user
     * @param array<string,mixed> $p
     */
    private function cancelSession(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $reason = $p['reason'] ?? '';
        $toMakeUp = $p['toMakeUp'] ?? false;
        if (!is_string($id) || !is_string($reason) || !is_bool($toMakeUp) || mb_strlen($reason) > self::REASON_MAX
            || !$this->canWriteSession($user, $id, fixedOnly: true)) {
            return false;
        }
        $this->pdo->prepare('UPDATE sessions SET cancelled_at = COALESCE(cancelled_at, ?), cancelled_by = COALESCE(cancelled_by, ?),
            cancel_reason = ?, to_make_up = ? WHERE id = ?')->execute([$now, $user['id'], trim($reason), (int) $toMakeUp, $id]);
        return true;
    }

    /** Réversible tant que la séance n'est pas rattrapée. @param array{id:string} $user @param array<string,mixed> $p */
    private function restoreSession(array $user, array $p): bool
    {
        $id = $p['id'] ?? null;
        if (!is_string($id) || !$this->canWriteSession($user, $id)) {
            return false;
        }
        $st = $this->pdo->prepare('SELECT 1 FROM sessions WHERE makes_up_session_id = ? AND cancelled_at IS NULL');
        $st->execute([$id]);
        if ($st->fetchColumn()) {
            return false;
        }
        $this->pdo->prepare('UPDATE sessions SET makes_up_session_id = NULL WHERE makes_up_session_id = ?')->execute([$id]);
        $this->pdo->prepare("UPDATE sessions SET cancelled_at = NULL, cancelled_by = NULL, cancel_reason = '', to_make_up = 0 WHERE id = ?")
            ->execute([$id]);
        return true;
    }

    /** @param array{id:string} $user */
    private function canWriteSession(array $user, string $sessionId, bool $fixedOnly = false): bool
    {
        $st = $this->pdo->prepare('SELECT slot_id FROM sessions WHERE id = ?');
        $st->execute([$sessionId]);
        $slotId = $st->fetchColumn();
        return $slotId !== false && $this->canWrite($user, $slotId) && !($fixedOnly && $this->isWeekly($slotId));
    }

    /**
     * `status` : présent, absent ou null (non renseigné) ; « pas de cours » et « cours annulé » sur les activités
     * hebdomadaires seulement. `madeUpOn` : date du rattrapage d'un cours annulé.
     *
     * `previous` : l'état que l'expéditeur avait sous les yeux, pour repérer les conflits.
     *
     * @param array{id:string} $user
     * @param array<string,mixed> $p
     * @param list<array{sessionId:string,enrollmentId:string,by:string}> $conflicts
     */
    private function upsertAttendance(array $user, array $p, string $now, array &$conflicts): bool
    {
        $id = $p['id'] ?? null;
        $sessionId = $p['sessionId'] ?? null;
        $enrollmentId = $p['enrollmentId'] ?? null;
        $status = $p['status'] ?? null;
        $madeUpOn = $p['madeUpOn'] ?? null;
        if (!is_string($id) || !is_string($sessionId) || !is_string($enrollmentId) || !array_key_exists('status', $p)
            || !($status === null || in_array($status, self::STATUSES, true))
            || !($madeUpOn === null || ($status === 'cancelled' && $this->isDate($madeUpOn)))) {
            return false;
        }
        // L'inscription doit appartenir au créneau de la session.
        $st = $this->pdo->prepare(
            'SELECT x.slot_id, x.validated_at FROM sessions x
             JOIN enrollments e ON e.slot_id = x.slot_id WHERE x.id = ? AND e.id = ? AND x.cancelled_at IS NULL'
        );
        $st->execute([$sessionId, $enrollmentId]);
        $row = $st->fetch();
        if ($row === false || !$this->canWrite($user, $row['slot_id'])
            || (in_array($status, ['no_class', 'cancelled'], true) && !$this->isWeekly($row['slot_id']))) {
            return false;
        }
        // Appel terminé : « non renseigné » (envoi tardif d'un appareil hors ligne) vaut absent.
        if ($status === null && $row['validated_at'] !== null) {
            $status = 'absent';
        }
        if (array_key_exists('previous', $p)) {
            $st = $this->pdo->prepare("SELECT t.status, p.first_name || ' ' || p.last_name AS name FROM attendances t
                JOIN people p ON p.id = t.updated_by WHERE t.session_id = ? AND t.enrollment_id = ? AND t.updated_by <> ?");
            $st->execute([$sessionId, $enrollmentId, $user['id']]);
            $other = $st->fetch();
            if ($other !== false && $other['status'] !== null && !in_array($other['status'], [$status, $p['previous']], true)) {
                $conflicts[] = ['sessionId' => $sessionId, 'enrollmentId' => $enrollmentId, 'by' => $other['name']];
            }
        }
        $this->pdo->prepare(
            'INSERT INTO attendances (id, session_id, enrollment_id, status, made_up_on, updated_at, updated_by) VALUES (?,?,?,?,?,?,?)
             ON CONFLICT (session_id, enrollment_id) DO UPDATE SET status = excluded.status, made_up_on = excluded.made_up_on,
               updated_at = excluded.updated_at, updated_by = excluded.updated_by'
        )->execute([$id, $sessionId, $enrollmentId, $status, $madeUpOn, $now, $user['id']]);
        return true;
    }

    /**
     * Personne présente mais non inscrite (cahier § 11) : nom et commentaire, sans coordonnées, hors du référentiel.
     * Un rejeu ne modifie rien.
     *
     * @param array{id:string} $user
     * @param array<string,mixed> $p
     */
    private function upsertGuest(array $user, array $p, string $now): bool
    {
        $id = $p['id'] ?? null;
        $sessionId = $p['sessionId'] ?? null;
        $first = $this->text($p['firstName'] ?? null, self::NAME_MAX);
        $last = $this->text($p['lastName'] ?? null, self::NAME_MAX);
        $comment = $this->text($p['comment'] ?? '', self::COMMENT_MAX);
        if (!is_string($id) || !is_string($sessionId) || !$first || !$last || $comment === null) {
            return false;
        }
        $st = $this->pdo->prepare('SELECT slot_id FROM sessions WHERE id = ? AND cancelled_at IS NULL');
        $st->execute([$sessionId]);
        $slotId = $st->fetchColumn();
        if ($slotId === false || !$this->canWrite($user, $slotId)) {
            return false;
        }
        $this->pdo->prepare('INSERT OR IGNORE INTO guest_attendances (id, session_id, first_name, last_name, comment, created_at)
            VALUES (?,?,?,?,?,?)')->execute([$id, $sessionId, $first, $last, $comment, $now]);
        // Un identifiant déjà pris par une autre séance n'est pas une réussite.
        $st = $this->pdo->prepare('SELECT 1 FROM guest_attendances WHERE id = ? AND session_id = ?');
        $st->execute([$id, $sessionId]);
        return (bool) $st->fetchColumn();
    }

    /** Retire une saisie faite par erreur. Déjà retirée : rien à faire. @param array{id:string} $user @param array<string,mixed> $p */
    private function deleteGuest(array $user, array $p): bool
    {
        $id = $p['id'] ?? null;
        if (!is_string($id)) {
            return false;
        }
        $st = $this->pdo->prepare('SELECT x.slot_id FROM guest_attendances g JOIN sessions x ON x.id = g.session_id WHERE g.id = ?');
        $st->execute([$id]);
        $slotId = $st->fetchColumn();
        if ($slotId === false) {
            return true;
        }
        if (!$this->canWrite($user, $slotId)) {
            return false;
        }
        $this->pdo->prepare('DELETE FROM guest_attendances WHERE id = ?')->execute([$id]);
        return true;
    }

    /** Texte sans espaces autour, ou null s'il n'est pas un texte ou dépasse la longueur admise. */
    private function text(mixed $value, int $max): ?string
    {
        return is_string($value) && mb_strlen(trim($value)) <= $max ? trim($value) : null;
    }

    /** @param list<mixed> $args @return list<array<string,mixed>> */
    private function all(string $sql, array $args): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }
}
