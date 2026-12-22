<?php
declare(strict_types=1);

// Données FICTIVES pour le développement et la démonstration. Usage : php bin/seed-demo.php (relançable).
//
// demo@example.org (Camille) : animatrice du yoga, de la gym et de la robotique, référente du théâtre (où elle est
// aussi inscrite). La randonnée n'est pas à elle : elle ne doit pas apparaître dans sa liste.
// correspondant@example.org (Claude, du CA) : suit toutes les activités, en lecture seule.
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\Bootstrap;

$pdo = Bootstrap::database(dirname(__DIR__));
$now = gmdate('c');

$insert = static function (string $table, array $row) use ($pdo): void {
    $columns = implode(',', array_keys($row));
    $marks = implode(',', array_fill(0, count($row), '?'));
    $pdo->prepare("INSERT OR IGNORE INTO $table ($columns) VALUES ($marks)")->execute(array_values($row));
};
$person = static function (string $id, string $pepsupId, string $first, string $last, ?string $email = null) use ($insert, $now): void {
    $insert('people', ['id' => $id, 'pepsup_id' => $pepsupId, 'first_name' => $first, 'last_name' => $last,
        'email' => $email, 'created_at' => $now]);
};

$pdo->beginTransaction();

$person('p-camille', 'demo-1', 'Camille', 'Demo', 'demo@example.org');
$person('p-claude', 'demo-2', 'Claude', 'Correspondant', 'correspondant@example.org');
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
    $insert('slots', ['id' => $slotId, 'activity_id' => $activity, 'label' => $label, 'weekday' => $weekday,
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
    ['a-rando', 'p-a60', 'referent'],
];
foreach (array_keys($activities) as $activity) {
    $roles[] = [$activity, 'p-claude', 'correspondant'];
}
foreach ($roles as [$activity, $who, $role]) {
    $insert('activity_roles', ['activity_id' => $activity, 'person_id' => $who, 'role' => $role]);
}

// La gym continue pendant les vacances, la randonnée les jours fériés ; le théâtre du samedi est forcé à part.
$pdo->exec("UPDATE activities SET runs_school_holidays = 1 WHERE id = 'a-gym'");
$pdo->exec("UPDATE activities SET runs_public_holidays = 1 WHERE id = 'a-rando'");
$pdo->exec("UPDATE slots SET runs_school_holidays = 1 WHERE id = 's-theatre-sam'");

$pdo->commit();
echo "Données de démonstration créées (demo@example.org).\n";
