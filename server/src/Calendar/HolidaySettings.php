<?php
declare(strict_types=1);

namespace RelaisAsso\Calendar;

use PDO;

/**
 * Séances pendant les vacances scolaires et les jours fériés : réglage de l'activité, que chaque créneau peut forcer.
 * Modifiable par les animateurs et référents de l'activité (saison active) et par les administrateurs.
 */
final class HolidaySettings
{
    private const KEYS = ['runsSchoolHolidays', 'runsPublicHolidays'];

    public function __construct(private PDO $pdo) {}

    public function canEdit(string $personId, string $activityId): bool
    {
        $st = $this->pdo->prepare(
            "SELECT 1 FROM people p WHERE p.id = ? AND p.active = 1 AND (p.is_admin = 1 OR EXISTS (
                 SELECT 1 FROM activity_roles r JOIN seasons n ON n.id = r.season_id
                 WHERE r.person_id = p.id AND r.activity_id = ? AND n.status = 'active' AND r.role IN ('animateur','referent')))"
        );
        $st->execute([$personId, $activityId]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Enregistre l'activité et les créneaux donnés, en tout ou rien. Un créneau accepte null (« comme l'activité »).
     * Refuse (false) une valeur invalide ou un créneau qui n'est pas un créneau utilisable de l'activité.
     * Les droits se vérifient avant, avec canEdit().
     *
     * @param array<array-key,mixed> $input {activityId, runsSchoolHolidays, runsPublicHolidays, slots: [{id, ...}]}
     */
    public function save(array $input): bool
    {
        $activityId = $input['activityId'] ?? null;
        $slots = $input['slots'] ?? null;
        if (!is_string($activityId) || !is_array($slots) || !$this->valid($input, false)) {
            return false;
        }

        $this->pdo->beginTransaction();
        $st = $this->pdo->prepare('UPDATE activities SET runs_school_holidays = ?, runs_public_holidays = ? WHERE id = ?');
        $st->execute([...$this->values($input), $activityId]);
        $ok = $st->rowCount() === 1;

        $st = $this->pdo->prepare(
            "UPDATE slots SET runs_school_holidays = ?, runs_public_holidays = ? WHERE id = ? AND activity_id = ?
             AND status = 'approved' AND season_id = (SELECT id FROM seasons WHERE status = 'active')"
        );
        foreach ($slots as $slot) {
            if (!$ok || !is_array($slot) || !is_string($slot['id'] ?? null) || !$this->valid($slot, true)) {
                $ok = false;
                break;
            }
            $st->execute([...$this->values($slot), $slot['id'], $activityId]);
            $ok = $st->rowCount() === 1;
        }
        $ok ? $this->pdo->commit() : $this->pdo->rollBack();
        return $ok;
    }

    /** @param array<array-key,mixed> $row */
    private function valid(array $row, bool $nullable): bool
    {
        foreach (self::KEYS as $key) {
            if (!array_key_exists($key, $row) || !(is_bool($row[$key]) || ($nullable && $row[$key] === null))) {
                return false;
            }
        }
        return true;
    }

    /** @param array<array-key,mixed> $row @return list<?int> */
    private function values(array $row): array
    {
        return array_map(static fn(string $key): ?int => $row[$key] === null ? null : (int) $row[$key], self::KEYS);
    }
}
