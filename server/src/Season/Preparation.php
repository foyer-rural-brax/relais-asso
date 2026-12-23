<?php
declare(strict_types=1);

namespace RelaisAsso\Season;

use PDO;

/**
 * Créneaux de la saison en préparation (décision 0017). L'animateur, le référent et le correspondant d'une activité
 * les reconduisent, proposent, modifient ou suppriment ; le correspondant les accepte ou les refuse ; l'administrateur
 * peut tout faire et, seul, créer une activité. La saison active n'est jamais modifiée.
 */
final class Preparation
{
    private const ROLES = ['animateur', 'referent', 'correspondant'];
    private const MAX = ['name' => 80, 'category' => 40, 'description' => 500, 'label' => 50, 'comment' => 200];

    public function __construct(private PDO $pdo) {}

    /** La personne a-t-elle quelque chose à préparer ? @param array{id:string} $user */
    public function concerns(array $user): bool
    {
        $season = $this->seasonId('preparation');
        if ($season === null) {
            return false;
        }
        $st = $this->pdo->prepare('SELECT 1 FROM activity_roles WHERE season_id = ? AND person_id = ?');
        $st->execute([$season, $user['id']]);
        return (bool) $st->fetchColumn() || $this->isAdmin($user);
    }

    /**
     * Les activités que la personne prépare : leurs créneaux de la saison en cours et ceux de la suivante.
     *
     * @param array{id:string} $user
     * @return list<array<string,mixed>>
     */
    public function activities(array $user): array
    {
        $next = $this->requireSeason();
        $active = $this->seasonId('active');
        $admin = $this->isAdmin($user);
        $mine = [];
        foreach ($this->all('SELECT activity_id, role FROM activity_roles WHERE season_id = ? AND person_id = ?', [$next, $user['id']]) as $r) {
            $mine[$r['activity_id']][] = $r['role'];
        }
        $slots = [];
        foreach ($this->all("SELECT s.id, s.activity_id, s.season_id, s.weekday, s.start_time AS startTime, s.end_time AS endTime,
                s.label, s.status, s.review_comment AS comment, p.first_name || ' ' || p.last_name AS reviewedBy
                FROM slots s LEFT JOIN people p ON p.id = s.reviewed_by
                WHERE s.season_id = ? OR (s.season_id = ? AND s.status = 'approved')
                ORDER BY s.weekday, s.start_time, s.label", [$next, $active]) as $s) {
            $slots[$s['activity_id']][$s['season_id']][] = $s;
        }
        $result = [];
        foreach ($this->all('SELECT id, name, recurrence FROM activities', []) as $a) {
            $own = $slots[$a['id']] ?? [];
            $visible = isset($mine[$a['id']]) || ($admin && ($own !== [] || $this->hasRoles($a['id'], $next)));
            if (!$visible) {
                continue;
            }
            $proposed = $own[$next] ?? [];
            $ids = array_column($proposed, 'id');
            // Reconduit : sa copie existe, ou un créneau proposé à la main a les mêmes horaires et libellé.
            $times = static fn(array $s): string => "{$s['weekday']}|{$s['startTime']}|{$s['endTime']}|{$s['label']}";
            $proposedTimes = array_map($times, $proposed);
            $pick = static fn(array $s, array $keys): array => array_intersect_key($s, array_flip($keys));
            $result[] = [...$a,
                'canReview' => $admin || in_array('correspondant', $mine[$a['id']] ?? [], true),
                'current' => array_map(fn(array $s): array => [...$pick($s, ['id', 'weekday', 'startTime', 'endTime', 'label']),
                    'kept' => in_array(self::copyId($s['id'], $next), $ids, true)
                        || in_array($times($s), $proposedTimes, true)], $own[$active] ?? []),
                'next' => array_map(fn(array $s): array => $pick($s,
                    ['id', 'weekday', 'startTime', 'endTime', 'label', 'status', 'comment', 'reviewedBy']), $proposed),
            ];
        }
        usort($result, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        return $result;
    }

    /** Reconduit un créneau de la saison en cours : une copie « proposée ». La refaire ne change rien. */
    public function copy(array $user, mixed $slotId): void
    {
        $next = $this->requireSeason();
        $source = is_string($slotId) ? $this->slot($slotId, $this->seasonId('active')) : null;
        if ($source === null || $source['status'] !== 'approved') {
            throw new Refused('Créneau inconnu.', 404);
        }
        $this->requireTeam($user, $source['activity_id'], $next);
        $this->pdo->prepare('INSERT OR IGNORE INTO slots (id, activity_id, season_id, label, weekday, start_time, end_time,
                runs_school_holidays, runs_public_holidays) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([self::copyId($source['id'], $next), $source['activity_id'], $next, $source['label'], $source['weekday'],
                $source['start_time'], $source['end_time'], $source['runs_school_holidays'], $source['runs_public_holidays']]);
    }

    /**
     * Propose un créneau, ou modifie celui désigné par `id` : modifié, il redevient « proposé ».
     *
     * @param array{id:string} $user
     * @param array<array-key,mixed> $input {id?, activityId, weekday, startTime, endTime, label}
     */
    public function save(array $user, array $input): void
    {
        $next = $this->requireSeason();
        $id = $input['id'] ?? null;
        $old = is_string($id) ? $this->slot($id, $next) : null;
        if ($id !== null && $old === null) {
            throw new Refused('Créneau inconnu.', 404);
        }
        $activityId = $old['activity_id'] ?? (is_string($input['activityId'] ?? null) ? $input['activityId'] : '');
        $st = $this->pdo->prepare('SELECT recurrence FROM activities WHERE id = ?');
        $st->execute([$activityId]);
        $recurrence = $st->fetchColumn();
        if ($recurrence === false) {
            throw new Refused('Activité inconnue.', 404);
        }
        $this->requireTeam($user, $activityId, $next);
        $label = $this->text($input['label'] ?? '', 'label');
        [$weekday, $start, $end] = [null, null, null];
        if ($recurrence !== 'weekly') {
            [$weekday, $start, $end] = [$input['weekday'] ?? null, $input['startTime'] ?? null, $input['endTime'] ?? null];
            $time = static fn(mixed $t): bool => is_string($t) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) === 1;
            if (!is_int($weekday) || $weekday < 1 || $weekday > 7 || !$time($start) || !$time($end) || $end <= $start) {
                throw new Refused('Indiquez un jour, et une heure de fin après celle de début.', 400);
            }
        }
        if ($old === null) {
            $this->pdo->prepare('INSERT INTO slots (id, activity_id, season_id, label, weekday, start_time, end_time) VALUES (?,?,?,?,?,?,?)')
                ->execute([bin2hex(random_bytes(8)), $activityId, $next, $label, $weekday, $start, $end]);
        } elseif ([$old['weekday'], $old['start_time'], $old['end_time'], $old['label']] !== [$weekday, $start, $end, $label]) {
            $this->pdo->prepare("UPDATE slots SET label = ?, weekday = ?, start_time = ?, end_time = ?, status = 'proposed',
                    review_comment = '', reviewed_by = NULL, reviewed_at = NULL WHERE id = ?")
                ->execute([$label, $weekday, $start, $end, $old['id']]);
        }
    }

    public function delete(array $user, mixed $id): void
    {
        $next = $this->requireSeason();
        $slot = is_string($id) ? $this->slot($id, $next) : null;
        if ($slot === null) {
            throw new Refused('Créneau inconnu.', 404);
        }
        $this->requireTeam($user, $slot['activity_id'], $next);
        $this->pdo->prepare('DELETE FROM slots WHERE id = ?')->execute([$slot['id']]);
    }

    /**
     * Le correspondant (ou l'administrateur) accepte ou refuse ; un refus se motive.
     *
     * @param array{id:string} $user
     * @param array<array-key,mixed> $input {id, approved, comment?}
     */
    public function review(array $user, array $input): void
    {
        $next = $this->requireSeason();
        $slot = is_string($input['id'] ?? null) ? $this->slot($input['id'], $next) : null;
        $approved = $input['approved'] ?? null;
        if ($slot === null) {
            throw new Refused('Créneau inconnu.', 404);
        }
        if (!$this->isAdmin($user) && !$this->hasRole($user, $slot['activity_id'], $next, ['correspondant'])) {
            throw new Refused('La validation revient au correspondant.', 403);
        }
        $comment = $this->text($input['comment'] ?? '', 'comment');
        if (!is_bool($approved) || (!$approved && $comment === '')) {
            throw new Refused('Un refus demande un motif.', 400);
        }
        $this->pdo->prepare('UPDATE slots SET status = ?, review_comment = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?')
            ->execute([$approved ? 'approved' : 'rejected', $approved ? '' : $comment, $user['id'], gmdate('c'), $slot['id']]);
    }

    /**
     * Les personnes parmi lesquelles composer une équipe (administrateur).
     *
     * @return list<array<string,mixed>>
     */
    public function people(array $user): array
    {
        $this->requireAdmin($user);
        return array_map(static fn(array $p): array => [...$p, 'hasEmail' => (bool) $p['hasEmail']], $this->all(
            'SELECT id, first_name AS firstName, last_name AS lastName, email IS NOT NULL AS hasEmail
             FROM people WHERE active = 1 ORDER BY last_name, first_name', []));
    }

    /**
     * Nouvelle activité de la saison en préparation, avec au moins un animateur ou un référent et un correspondant.
     *
     * @param array{id:string} $user
     * @param array<array-key,mixed> $input {name, category?, description?, recurrence, team: [{personId, role}]}
     */
    public function createActivity(array $user, array $input): string
    {
        $this->requireAdmin($user);
        $next = $this->requireSeason();
        $name = $this->text($input['name'] ?? '', 'name');
        $category = $this->text($input['category'] ?? '', 'category');
        $description = $this->text($input['description'] ?? '', 'description');
        $recurrence = $input['recurrence'] ?? 'fixed';
        if ($name === '' || !in_array($recurrence, ['fixed', 'weekly'], true)) {
            throw new Refused('Indiquez le nom de l’activité.', 400);
        }
        foreach ($this->all('SELECT name FROM activities', []) as $a) {
            if (mb_strtolower($a['name']) === mb_strtolower($name)) {
                throw new Refused('Une activité porte déjà ce nom.', 409);
            }
        }
        $team = [];
        $exists = $this->pdo->prepare('SELECT 1 FROM people WHERE id = ? AND active = 1');
        foreach (is_array($input['team'] ?? null) ? $input['team'] : [] as $member) {
            $person = $member['personId'] ?? null;
            $role = $member['role'] ?? null;
            if (!is_string($person) || !in_array($role, self::ROLES, true) || !$exists->execute([$person]) || !$exists->fetchColumn()) {
                throw new Refused('Équipe invalide.', 400);
            }
            $team["$person|$role"] = [$person, $role];
        }
        $roles = array_column(array_values($team), 1);
        if (!array_intersect($roles, ['animateur', 'referent']) || !in_array('correspondant', $roles, true)) {
            throw new Refused('Il faut au moins un animateur ou un référent, et un correspondant.', 400);
        }
        $id = bin2hex(random_bytes(8));
        $this->pdo->beginTransaction();
        $this->pdo->prepare('INSERT INTO activities (id, name, category, description, recurrence) VALUES (?,?,?,?,?)')
            ->execute([$id, $name, $category, $description, $recurrence]);
        foreach ($team as [$person, $role]) {
            $this->pdo->prepare('INSERT INTO activity_roles (season_id, activity_id, person_id, role) VALUES (?,?,?,?)')
                ->execute([$next, $id, $person, $role]);
        }
        $this->pdo->commit();
        return $id;
    }

    /** Identifiant de la copie d'un créneau : il dit, sans autre colonne, qu'il est déjà reconduit. */
    private static function copyId(string $slotId, string $seasonId): string
    {
        return substr(hash('sha256', "copy|$slotId|$seasonId"), 0, 32);
    }

    private function text(mixed $value, string $field): string
    {
        $text = is_string($value) ? trim($value) : null;
        if ($text === null || mb_strlen($text) > self::MAX[$field]) {
            throw new Refused('Texte trop long ou invalide.', 400);
        }
        return $text;
    }

    private function seasonId(string $status): ?string
    {
        $st = $this->pdo->prepare('SELECT id FROM seasons WHERE status = ?');
        $st->execute([$status]);
        $id = $st->fetchColumn();
        return $id === false ? null : $id;
    }

    private function requireSeason(): string
    {
        return $this->seasonId('preparation') ?? throw new Refused('Aucune saison en préparation.', 409);
    }

    /** @return ?array<string,mixed> */
    private function slot(string $id, ?string $seasonId): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM slots WHERE id = ? AND season_id = ?');
        $st->execute([$id, $seasonId]);
        return $st->fetch() ?: null;
    }

    private function hasRoles(string $activityId, string $seasonId): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM activity_roles WHERE activity_id = ? AND season_id = ?');
        $st->execute([$activityId, $seasonId]);
        return (bool) $st->fetchColumn();
    }

    /** @param array{id:string} $user @param list<string> $roles */
    private function hasRole(array $user, string $activityId, string $seasonId, array $roles = self::ROLES): bool
    {
        $marks = implode(',', array_fill(0, count($roles), '?'));
        $st = $this->pdo->prepare("SELECT 1 FROM activity_roles WHERE person_id = ? AND activity_id = ? AND season_id = ? AND role IN ($marks)");
        $st->execute([$user['id'], $activityId, $seasonId, ...$roles]);
        return (bool) $st->fetchColumn();
    }

    /** @param array{id:string} $user */
    private function requireTeam(array $user, string $activityId, string $seasonId): void
    {
        if (!$this->isAdmin($user) && !$this->hasRole($user, $activityId, $seasonId)) {
            throw new Refused('Réservé à l’équipe de l’activité.', 403);
        }
    }

    /** @param array{id:string} $user */
    private function isAdmin(array $user): bool
    {
        $st = $this->pdo->prepare('SELECT 1 FROM people WHERE id = ? AND active = 1 AND is_admin = 1');
        $st->execute([$user['id']]);
        return (bool) $st->fetchColumn();
    }

    /** @param array{id:string} $user */
    private function requireAdmin(array $user): void
    {
        if (!$this->isAdmin($user)) {
            throw new Refused('Réservé aux administrateurs.', 403);
        }
    }

    /** @param list<mixed> $args @return list<array<string,mixed>> */
    private function all(string $sql, array $args): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->fetchAll();
    }
}
