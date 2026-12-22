<?php
declare(strict_types=1);

// Crée une personne qui peut se connecter (les rôles sont par activité, décision 0011). Usage :
//   php bin/create-user.php email@exemple.fr Prénom Nom admin
//   php bin/create-user.php email@exemple.fr Prénom Nom animateur|referent|correspondant ID_ACTIVITE
// Si la personne existe déjà (même e-mail), seul le rôle est ajouté.
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Bootstrap, Seasons};

[$_, $email, $first, $last, $role, $activity] = $argv + [null, null, null, null, 'animateur', null];
$roles = ['admin', 'animateur', 'referent', 'correspondant'];
if (!$email || !$first || !$last || !in_array($role, $roles, true) || ($role !== 'admin' && !$activity)) {
    fwrite(STDERR, "Usage : php bin/create-user.php email Prénom Nom admin\n"
        . "        php bin/create-user.php email Prénom Nom animateur|referent|correspondant ID_ACTIVITE\n");
    exit(1);
}
$pdo = Bootstrap::database(dirname(__DIR__));
$email = strtolower($email);
$st = $pdo->prepare('SELECT id FROM people WHERE email = ?');
$st->execute([$email]);
$id = $st->fetchColumn() ?: bin2hex(random_bytes(8));
$pdo->beginTransaction();
$pdo->prepare('INSERT OR IGNORE INTO people (id,email,first_name,last_name,created_at) VALUES (?,?,?,?,?)')
    ->execute([$id, $email, $first, $last, gmdate('c')]);
if ($role === 'admin') {
    $pdo->prepare('UPDATE people SET is_admin = 1 WHERE id = ?')->execute([$id]);
} else {
    // Le rôle est donné pour la saison active.
    $pdo->prepare('INSERT OR IGNORE INTO activity_roles (season_id,activity_id,person_id,role) VALUES (?,?,?,?)')
        ->execute([Seasons::activeId($pdo), $activity, $id, $role]);
}
$pdo->commit();
echo "$email : $role" . ($activity ? " de $activity" : '') . ".\n";
