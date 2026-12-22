<?php
declare(strict_types=1);

// Met à jour data/school-holidays.json depuis le calendrier officiel (Licence Ouverte, data.education.gouv.fr).
// Usage : php bin/update-school-holidays.php   (à relancer quand une nouvelle année scolaire est publiée)
//
// Le jeu de données donne la « fin des cours » et la « reprise ». Les vacances retenues vont du lendemain de la fin
// des cours à la veille de la reprise. Un pont (début = reprise) compte pour ce seul jour.

const SOURCE = 'https://data.education.gouv.fr/api/explore/v2.1/catalog/datasets/fr-en-calendrier-scolaire/records';
// Une académie représente sa zone.
const ACADEMIES = ['A' => 'Lyon', 'B' => 'Lille', 'C' => 'Toulouse'];

$paris = new DateTimeZone('Europe/Paris');
$date = static fn(string $iso): DateTimeImmutable => (new DateTimeImmutable($iso))->setTimezone($paris)->setTime(12, 0);
$zones = [];
foreach (ACADEMIES as $zone => $academy) {
    $url = SOURCE . '?' . http_build_query([
        'where' => "location=\"$academy\" and annee_scolaire in (\"2025-2026\",\"2026-2027\",\"2027-2028\")",
        'limit' => 60,
        'order_by' => 'start_date',
    ]);
    $body = file_get_contents($url);
    if ($body === false) {
        fwrite(STDERR, "Téléchargement impossible pour la zone $zone.\n");
        exit(1);
    }
    $holidays = [];
    foreach (json_decode($body, true, flags: JSON_THROW_ON_ERROR)['results'] as $r) {
        if ($r['population'] === 'Enseignants') {
            continue;
        }
        $first = $date($r['start_date']);
        $back = $date($r['end_date']);
        if (str_starts_with($r['description'], 'Début des Vacances')) {
            // Rentrée pas encore publiée : on va jusqu'au 31 août.
            [$start, $end] = [$first->modify('+1 day'), $first->setDate((int) $first->format('Y'), 8, 31)];
        } elseif (str_starts_with($r['description'], 'Pont')) {
            [$start, $end] = [$first, $back > $first ? $back->modify('-1 day') : $first];
        } else {
            [$start, $end] = [$first->modify('+1 day'), $back->modify('-1 day')];
        }
        $holidays["{$start->format('Y-m-d')}"] = ['name' => $r['description'], 'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d')];
    }
    if ($holidays === []) {
        fwrite(STDERR, "Aucune donnée pour la zone $zone.\n");
        exit(1);
    }
    ksort($holidays);
    $zones[$zone] = array_values($holidays);
}
$json = json_encode($zones, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
file_put_contents(dirname(__DIR__) . '/data/school-holidays.json', $json . "\n");
echo "Calendrier scolaire mis à jour.\n";
