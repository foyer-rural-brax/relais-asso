<?php
declare(strict_types=1);

// Données FICTIVES pour le développement et la démonstration. Usage : php bin/seed-demo.php (relançable).
//
// demo@example.org (Camille) : animatrice du yoga, de la gym et de la robotique, référente du théâtre (où elle est
// aussi inscrite), et seulement correspondante de la randonnée : une activité suivie, en lecture seule.
// correspondant@example.org (Claude, du CA) : suit toutes les activités, en lecture seule.
// animateur@example.org (Dominique) : seulement animateur, du yoga et de la gym.
// unique@example.org (Alex) : une seule activité, la robotique.
//
// Les appels des 8 dernières semaines sont saisis et terminés, sauf le dernier yoga (en cours) et la dernière
// robotique du jeudi (manquant), pour montrer les trois états.
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\Bootstrap;
use RelaisAsso\Seasons;
use RelaisAsso\Calendar\SchoolCalendar;
use RelaisAsso\Sync\Ids;

$pdo = Bootstrap::database(dirname(__DIR__));
$now = gmdate('c');

$insert = static function (string $table, array $row) use ($pdo): void {
    $columns = implode(',', array_keys($row));
    $marks = implode(',', array_fill(0, count($row), '?'));
    $pdo->prepare("INSERT OR IGNORE INTO $table ($columns) VALUES ($marks)")->execute(array_values($row));
};
$person = static function (string $id, string $pepsupId, string $first, string $last, ?string $email = null) use ($insert, $now): void {
    $insert('people', ['id' => $id, 'external_id' => $pepsupId, 'first_name' => $first, 'last_name' => $last,
        'email' => $email, 'created_at' => $now]);
};

$pdo->beginTransaction();
$traced = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM attendance_history')->fetchColumn();
$season = Seasons::activeId($pdo);

$person('p-camille', 'demo-1', 'Camille', 'Demo', 'demo@example.org');
$person('p-claude', 'demo-2', 'Claude', 'Correspondant', 'correspondant@example.org');
$person('p-dominique', 'demo-animateur', 'Dominique', 'Animateur', 'animateur@example.org');
$person('p-alex', 'demo-unique', 'Alex', 'Unique', 'unique@example.org');
$person('p-lea', 'demo-3', 'Léa', 'Martin');
$person('p-tom', 'demo-4', 'Tom', 'Durand');
$person('p-ines', 'demo-5', 'Inès', 'Petit');
$person('p-noe', 'demo-6', 'Noé', 'Bernard');
$person('p-jade', 'demo-7', 'Jade', 'Moreau');

// Adhérents supplémentaires : p-a01 à p-a60.
$firstNames = ['Alice', 'Bastien', 'Chloé', 'Damien', 'Élise', 'Fabien', 'Gaëlle', 'Hugo', 'Iris', 'Julien',
    'Karine', 'Louis', 'Manon', 'Nathan', 'Océane', 'Pierre', 'Quitterie', 'Romain', 'Sarah', 'Théo'];
$lastNames = ['Arnaud', 'Blanc', 'Castel', 'Delmas', 'Escande', 'Fabre', 'Garcia', 'Hébrard', 'Izard', 'Jalabert',
    'Lacombe', 'Marty', 'Nogues', 'Olivier', 'Pujol', 'Rouquette', 'Soulié', 'Teyssier', 'Vidal'];
$members = [];
for ($i = 0; $i < 60; $i++) {
    $members[] = $id = sprintf('p-a%02d', $i + 1);
    $person($id, 'demo-' . (100 + $i), $firstNames[$i % count($firstNames)], $lastNames[$i % count($lastNames)]);
}

// Équipes plus fournies : plusieurs personnes par rôle.
foreach (['p-r1' => ['Marion', 'Cazes'], 'p-r2' => ['Olivier', 'Serres'], 'p-r3' => ['Nadia', 'Benali'], 'p-r4' => ['Paul', 'Ricard']]
    as $id => [$first, $last]) {
    $person($id, "demo-$id", $first, $last);
}

$activities = [
    'a-yoga' => ['Yoga du mardi', 'Sport', 'Yoga doux pour adultes, tous niveaux. Apporter un tapis et une tenue souple.'],
    'a-theatre' => ['Théâtre ados', 'Culture', 'Improvisation et mise en scène pour les 12-17 ans, avec un spectacle en juin.'],
    'a-gym' => ['Gym douce', 'Sport', 'Entretien musculaire et équilibre, sans impact. Ouvert aux seniors.'],
    'a-robotique' => ['Robotique', 'Sciences', 'Construire et programmer des robots, en deux groupes de niveau.'],
    'a-rando' => ['Randonnée', 'Sport', 'Sorties à la demi-journée autour de Brax.'],
];
foreach ($activities as $id => [$name, $category, $description]) {
    $insert('activities', ['id' => $id, 'name' => $name, 'category' => $category, 'description' => $description]);
}

// id => activité, libellé, jour (1 = lundi), début, fin, nombre d'adhérents supplémentaires.
$slots = [
    's-yoga' => ['a-yoga', '', 2, '18:30', '19:30', 11],
    's-theatre-mer' => ['a-theatre', '', 3, '17:00', '18:30', 8],
    's-theatre-sam' => ['a-theatre', '', 6, '10:00', '11:30', 7],
    's-gym' => ['a-gym', '', 4, '10:00', '11:00', 22],
    's-robot-lun' => ['a-robotique', 'Débutants', 1, '17:30', '19:00', 8],
    's-robot-jeu' => ['a-robotique', 'Confirmés', 4, '17:30', '19:00', 9],
    's-rando' => ['a-rando', '', 7, '09:00', '12:00', 14],
];
// Inscriptions nommées (identifiants stables).
$enrolment = [];
foreach (['e1' => ['s-yoga', 'p-lea'], 'e2' => ['s-yoga', 'p-tom'], 'e3' => ['s-yoga', 'p-ines'],
    'e4' => ['s-theatre-mer', 'p-noe'], 'e5' => ['s-theatre-mer', 'p-camille'], 'e6' => ['s-theatre-sam', 'p-jade']] as $id => [$slot, $who]) {
    $enrolment[$id] = [$slot, $who];
}
$next = 0;
foreach ($slots as $slotId => [$activity, $label, $weekday, $start, $end, $count]) {
    $insert('slots', ['id' => $slotId, 'activity_id' => $activity, 'season_id' => $season, 'status' => 'approved', 'label' => $label, 'weekday' => $weekday,
        'start_time' => $start, 'end_time' => $end]);
    for ($i = 0; $i < $count; $i++) {
        $who = $members[$next++ % count($members)];
        $enrolment["e-$slotId-$who"] = [$slotId, $who];
    }
}
foreach ($enrolment as $id => [$slot, $who]) {
    $insert('enrollments', ['id' => $id, 'slot_id' => $slot, 'person_id' => $who]);
}

$roles = [
    ['a-yoga', 'p-camille', 'animateur'], ['a-theatre', 'p-camille', 'referent'],
    ['a-gym', 'p-camille', 'animateur'], ['a-robotique', 'p-camille', 'animateur'],
    ['a-rando', 'p-a60', 'referent'], ['a-rando', 'p-camille', 'correspondant'],
    ['a-yoga', 'p-dominique', 'animateur'], ['a-gym', 'p-dominique', 'animateur'], ['a-robotique', 'p-alex', 'animateur'],
];
array_push($roles,
    ['a-yoga', 'p-r1', 'animateur'], ['a-yoga', 'p-r2', 'referent'], ['a-yoga', 'p-r3', 'referent'], ['a-yoga', 'p-r4', 'correspondant'],
    ['a-theatre', 'p-r3', 'animateur'], ['a-theatre', 'p-r4', 'animateur'], ['a-theatre', 'p-r1', 'referent'],
    ['a-theatre', 'p-r2', 'correspondant'],
    ['a-gym', 'p-r2', 'animateur'], ['a-gym', 'p-r1', 'referent'],
);
foreach (array_keys($activities) as $activity) {
    $roles[] = [$activity, 'p-claude', 'correspondant'];
}
foreach ($roles as [$activity, $who, $role]) {
    $insert('activity_roles', ['season_id' => $season, 'activity_id' => $activity, 'person_id' => $who, 'role' => $role]);
}

// La gym continue pendant les vacances, la randonnée les jours fériés ; le théâtre du samedi est forcé à part.
$pdo->exec("UPDATE activities SET runs_school_holidays = 1 WHERE id = 'a-gym'");
$pdo->exec("UPDATE activities SET runs_public_holidays = 1 WHERE id = 'a-rando'");
$pdo->exec("UPDATE slots SET runs_school_holidays = 1 WHERE id = 's-theatre-sam'");

// Jours fériés de l'année (mêmes règles que app/src/calendar.ts).
$publicHolidays = static function (int $year): array {
    $a = $year % 19;
    $b = intdiv($year, 100);
    $c = $year % 100;
    $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
    $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - ($c % 4)) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $n = $h + $l - 7 * $m + 114;
    $easter = new DateTimeImmutable(sprintf('%d-%02d-%02d', $year, intdiv($n, 31), $n % 31 + 1));
    $days = array_map(static fn(string $d): string => "$year-$d",
        ['01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25']);
    foreach ([1, 39, 50] as $offset) {
        $days[] = $easter->modify("+$offset days")->format('Y-m-d');
    }
    return $days;
};

$schoolHolidays = (new SchoolCalendar($pdo))->current()['holidays'];
$settings = $pdo->query('SELECT s.id, s.weekday, s.end_time,
        COALESCE(s.runs_school_holidays, a.runs_school_holidays) AS school,
        COALESCE(s.runs_public_holidays, a.runs_public_holidays) AS public
    FROM slots s JOIN activities a ON a.id = s.activity_id')->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
$today = new DateTimeImmutable('today', new DateTimeZone('Europe/Paris'));

foreach ($slots as $slotId => [$activity, , $weekday, , $end]) {
    $dates = [];
    for ($back = 1; $back <= 56; $back++) {
        $day = $today->modify("-$back days");
        $date = $day->format('Y-m-d');
        $inHolidays = array_filter($schoolHolidays, static fn(array $h): bool => $date >= $h['start'] && $date <= $h['end']);
        if ((int) $day->format('N') !== $weekday
            || (!$settings[$slotId]['school'] && $inHolidays)
            || (!$settings[$slotId]['public'] && in_array($date, $publicHolidays((int) $day->format('Y')), true))) {
            continue;
        }
        $dates[] = $date; // de la plus récente à la plus ancienne
    }
    $author = $activity === 'a-rando' ? 'p-a60' : 'p-camille';
    foreach ($dates as $rank => $date) {
        if ($rank === 0 && $slotId === 's-robot-jeu') {
            continue; // appel manquant
        }
        $started = $rank === 0 && $slotId === 's-yoga';
        $session = Ids::session($slotId, $date);
        $exists = $pdo->prepare('SELECT 1 FROM sessions WHERE slot_id = ? AND date = ?');
        $exists->execute([$slotId, $date]);
        if ($exists->fetchColumn()) {
            continue; // ne pas toucher à un appel déjà saisi
        }
        $at = "{$date}T$end:00+01:00";
        $insert('sessions', ['id' => $session, 'slot_id' => $slotId, 'date' => $date, 'created_by' => $author,
            'created_at' => $at, 'validated_by' => $started ? null : $author, 'validated_at' => $started ? null : $at]);
        $position = 0;
        foreach ($enrolment as $enrollmentId => [$slot]) {
            if ($slot !== $slotId) {
                continue;
            }
            if ($started && $position++ >= 6) {
                break;
            }
            // Environ 85 % de présents, identiques d'un lancement à l'autre.
            $insert('attendances', ['id' => Ids::attendance($session, $enrollmentId), 'session_id' => $session,
                'enrollment_id' => $enrollmentId, 'status' => crc32("$date|$enrollmentId") % 100 < 85 ? 'present' : 'absent',
                'updated_at' => $at, 'updated_by' => $author]);
        }
    }
}

// Coordonnées fictives : adresses example.org et numéros réservés à la fiction (06 39 98). Quelques manques voulus.
$people = $pdo->query("SELECT id, first_name, last_name, email FROM people WHERE external_id LIKE 'demo-%' ORDER BY id")->fetchAll();
$contact = $pdo->prepare('UPDATE people SET email = ?, phone = ? WHERE id = ?');
$ascii = static fn(string $s): string => strtolower(strtr($s, ['é' => 'e', 'É' => 'e', 'è' => 'e', 'ë' => 'e', 'ï' => 'i', 'î' => 'i']));
foreach ($people as $n => $p) {
    $email = $p['email'] ?? ($n % 11 === 10 ? null : $ascii("{$p['first_name']}.{$p['last_name']}") . ".$n@example.org");
    $contact->execute([$email, $n % 7 === 6 ? null : sprintf('06 39 98 %02d %02d', intdiv($n, 100), $n % 100), $p['id']]);
}

// Une famille : Léa et Tom sont inscrits par un parent, qu'on joint à leur place (décision 0015).
$person('p-parent', 'demo-parent', 'Marie', 'Martin', 'marie.martin@example.org');
$contact->execute(['marie.martin@example.org', '06 39 98 99 01', 'p-parent']);
$pdo->exec("UPDATE people SET email = NULL, phone = NULL, contact_id = 'p-parent' WHERE id IN ('p-lea', 'p-tom')");

// Cours d'instrument à horaire individuel : une feuille par semaine (décision 0016).
$insert('activities', ['id' => 'a-guitare', 'name' => 'Guitare', 'category' => 'Musique', 'description' => 'Cours individuels de 30 minutes, à l’horaire de chacun.', 'recurrence' => 'weekly']);
$insert('slots', ['id' => 's-guitare', 'activity_id' => 'a-guitare', 'season_id' => $season, 'status' => 'approved']);
foreach (['p-camille' => 'animateur', 'p-claude' => 'correspondant'] as $who => $role) {
    $insert('activity_roles', ['season_id' => $season, 'activity_id' => 'a-guitare', 'person_id' => $who, 'role' => $role]);
}
$students = array_slice($members, 0, 6);
foreach ($students as $who) {
    $insert('enrollments', ['id' => "e-guitare-$who", 'slot_id' => 's-guitare', 'person_id' => $who]);
}
$weeks = [];
for ($back = 1; $back <= 8; $back++) { // la fenêtre des appels manquants
    $monday = $today->modify('monday this week')->modify("-$back weeks");
    $date = $monday->format('Y-m-d');
    $friday = $monday->modify('+4 days')->format('Y-m-d');
    if (!array_filter($schoolHolidays, static fn(array $h): bool => $date >= $h['start'] && $friday <= $h['end'])) {
        $weeks[] = $date;
    }
}
foreach ($weeks as $rank => $date) {
    $session = Ids::session('s-guitare', $date);
    $at = "{$date}T18:00:00+01:00";
    $insert('sessions', ['id' => $session, 'slot_id' => 's-guitare', 'date' => $date, 'created_by' => 'p-camille',
        'created_at' => $at, 'validated_by' => 'p-camille', 'validated_at' => $at]);
    foreach ($students as $n => $who) {
        // Un cours annulé à rattraper et un « pas de cours » sur la dernière semaine.
        $status = $rank === 0 && $n === 1 ? 'cancelled' : ($rank === 0 && $n === 2 ? 'no_class' : 'present');
        $insert('attendances', ['id' => Ids::attendance($session, "e-guitare-$who"), 'session_id' => $session,
            'enrollment_id' => "e-guitare-$who", 'status' => $status, 'updated_at' => $at, 'updated_by' => 'p-camille']);
    }
}

// Une personne venue essayer le dernier cours de gym (cahier § 11).
$pdo->exec("INSERT OR IGNORE INTO guest_attendances (id, session_id, first_name, last_name, comment, created_at)
    SELECT 'demo-guest', id, 'Zoé', 'Lambert', 'Vient tester', created_at FROM sessions
    WHERE slot_id = 's-gym' ORDER BY date DESC LIMIT 1");

// Un administrateur de démonstration, pour l'ouverture de saison et les nouvelles activités.
$person('p-admin', 'demo-admin', 'Sam', 'Admin', 'admin@example.org');
$pdo->exec("UPDATE people SET is_admin = 1 WHERE id = 'p-admin'");

// La saison suivante en préparation (décision 0017) : un créneau validé, un en attente, un refusé.
if (!$pdo->query("SELECT 1 FROM seasons WHERE status = 'preparation' OR id = '2027-2028'")->fetchColumn()) {
    $insert('seasons', ['id' => '2027-2028', 'label' => '2027-2028', 'starts_on' => '2027-07-01', 'ends_on' => '2028-06-30', 'status' => 'preparation']);
    $pdo->prepare('INSERT OR IGNORE INTO activity_roles (season_id, activity_id, person_id, role)
        SELECT ?, activity_id, person_id, role FROM activity_roles WHERE season_id = ?')->execute(['2027-2028', $season]);
    foreach ([
        // Identifiant d'une reconduction de « s-yoga » (Season\Preparation).
        [substr(hash('sha256', 'copy|s-yoga|2027-2028'), 0, 32), 'a-yoga', 2, '18:30', '19:30', 'approved', ''],
        ['next-gym', 'a-gym', 4, '10:00', '11:00', 'proposed', ''],
        ['next-theatre', 'a-theatre', 3, '18:00', '19:30', 'rejected', 'La salle est prise jusqu’à 18 h 30.'],
    ] as [$id, $activity, $weekday, $start, $end, $status, $comment]) {
        $insert('slots', ['id' => $id, 'activity_id' => $activity, 'season_id' => '2027-2028', 'weekday' => $weekday,
            'start_time' => $start, 'end_time' => $end, 'status' => $status, 'review_comment' => $comment,
            'reviewed_by' => $status === 'proposed' ? null : 'p-claude', 'reviewed_at' => $status === 'proposed' ? null : $now]);
    }
}

// Les appels passés sont créés déjà validés : leurs présences ne sont pas des corrections.
$pdo->exec("DELETE FROM attendance_history WHERE id > $traced");
$pdo->commit();
echo "Données de démonstration créées (demo@example.org).\n";
