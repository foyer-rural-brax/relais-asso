<?php
declare(strict_types=1);

namespace RelaisAsso\Season;

use PDO;

/**
 * Saisons (décision 0017) : la suivante se prépare pendant que la saison active se déroule, puis l'administrateur
 * l'active. Une activité est permanente ; ses créneaux et ses rôles sont propres à une saison.
 */
final class SeasonService
{
    private const LABEL_MAX = 20;

    public function __construct(private PDO $pdo) {}

    /**
     * La saison active et celle en préparation. L'administrateur reçoit aussi le nombre de créneaux de celle-ci.
     *
     * @param array{id:string} $user
     * @return array{active:?array<string,mixed>, preparation:?array<string,mixed>}
     */
    public function overview(array $user): array
    {
        $preparation = $this->season('preparation');
        if ($preparation !== null && $this->isAdmin($user)) {
            $st = $this->pdo->prepare('SELECT status, COUNT(*) FROM slots WHERE season_id = ? GROUP BY status');
            $st->execute([$preparation['id']]);
            $preparation['slots'] = $st->fetchAll(PDO::FETCH_KEY_PAIR) + ['proposed' => 0, 'approved' => 0, 'rejected' => 0];
        }
        return ['active' => $this->season('active'), 'preparation' => $preparation];
    }

    /**
     * Ouvre la saison suivante en préparation et y recopie les rôles de la saison active.
     *
     * @param array{id:string} $user
     * @param array<array-key,mixed> $input {label, startsOn, endsOn}
     */
    public function open(array $user, array $input): void
    {
        $this->requireAdmin($user);
        $label = is_string($input['label'] ?? null) ? trim($input['label']) : '';
        $startsOn = $input['startsOn'] ?? null;
        $endsOn = $input['endsOn'] ?? null;
        if ($label === '' || mb_strlen($label) > self::LABEL_MAX || !$this->isDate($startsOn) || !$this->isDate($endsOn)
            || $endsOn <= $startsOn) {
            throw new Refused('Indiquez un libellé et des dates dans l’ordre.', 400);
        }
        $this->transaction(function () use ($label, $startsOn, $endsOn): void {
            if ($this->season('preparation') !== null) {
                throw new Refused('Une saison est déjà en préparation.', 409);
            }
            $active = $this->season('active');
            if ($active !== null && $startsOn <= $active['startsOn']) {
                throw new Refused('La nouvelle saison doit commencer après la saison en cours.', 400);
            }
            $st = $this->pdo->prepare('SELECT 1 FROM seasons WHERE label = ? OR id = ?');
            $st->execute([$label, $label]);
            if ($st->fetchColumn()) {
                throw new Refused('Ce libellé est déjà utilisé.', 409);
            }
            $this->pdo->prepare("INSERT INTO seasons (id, label, starts_on, ends_on, status) VALUES (?,?,?,?,'preparation')")
                ->execute([$label, $label, $startsOn, $endsOn]);
            if ($active !== null) {
                $this->pdo->prepare('INSERT INTO activity_roles (season_id, activity_id, person_id, role)
                    SELECT ?, activity_id, person_id, role FROM activity_roles WHERE season_id = ?')->execute([$label, $active['id']]);
            }
        });
    }

    /**
     * La saison en préparation devient la saison active ; la précédente est close, son historique reste en base.
     * Seuls les créneaux validés serviront : il en faut au moins un.
     *
     * @param array{id:string} $user
     */
    public function activate(array $user): void
    {
        $this->requireAdmin($user);
        $this->transaction(function (): void {
            $next = $this->season('preparation');
            if ($next === null) {
                throw new Refused('Aucune saison en préparation.', 409);
            }
            $st = $this->pdo->prepare("SELECT 1 FROM slots WHERE season_id = ? AND status = 'approved'");
            $st->execute([$next['id']]);
            if (!$st->fetchColumn()) {
                throw new Refused('Aucun créneau validé : la saison ne peut pas être activée.', 409);
            }
            $this->pdo->exec("UPDATE seasons SET status = 'closed' WHERE status = 'active'");
            $this->pdo->prepare("UPDATE seasons SET status = 'active' WHERE id = ?")->execute([$next['id']]);
        });
    }

    /** @return ?array<string,mixed> */
    private function season(string $status): ?array
    {
        $st = $this->pdo->prepare('SELECT id, label, starts_on AS startsOn, ends_on AS endsOn FROM seasons WHERE status = ?');
        $st->execute([$status]);
        return $st->fetch() ?: null;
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

    private function isDate(mixed $date): bool
    {
        return is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function transaction(\Closure $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
