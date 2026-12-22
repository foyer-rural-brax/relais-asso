<?php
declare(strict_types=1);

namespace RelaisAsso\Calendar;

use PDO;

/** Vacances scolaires de la zone réglée pour l'association (réglage `school_zone`, zone C par défaut). */
final class SchoolCalendar
{
    public const ZONES = ['A', 'B', 'C'];

    public function __construct(private PDO $pdo) {}

    public function zone(): string
    {
        $zone = $this->pdo->query("SELECT value FROM settings WHERE key = 'school_zone'")->fetchColumn();
        return in_array($zone, self::ZONES, true) ? $zone : 'C';
    }

    public function setZone(string $zone): void
    {
        $zone = strtoupper($zone);
        if (!in_array($zone, self::ZONES, true)) {
            throw new \InvalidArgumentException('Zone attendue : ' . implode(', ', self::ZONES));
        }
        $this->pdo->prepare("INSERT INTO settings (key, value) VALUES ('school_zone', ?) ON CONFLICT (key) DO UPDATE SET value = excluded.value")
            ->execute([$zone]);
    }

    /** @return array{zone:string, holidays:list<array{name:string,start:string,end:string}>} */
    public function current(): array
    {
        $file = dirname(__DIR__, 2) . '/data/school-holidays.json';
        $all = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $zone = $this->zone();
        return ['zone' => $zone, 'holidays' => $all[$zone]];
    }
}
