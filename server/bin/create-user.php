<?php
declare(strict_types=1);

// Usage : php bin/create-user.php email@exemple.fr Prénom Nom admin|correspondant|animateur
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Config, Db, Migrator};

[$_, $email, $first, $last, $role] = $argv + [null, null, null, null, 'animateur'];
if (!$email || !$first || !$last) {
    fwrite(STDERR, "Usage : php bin/create-user.php email Prénom Nom [role]\n");
    exit(1);
}
$root = dirname(__DIR__);
$config = Config::load($root);
$pdo = Db::connect($root . '/' . $config->get('DB_PATH', 'var/relais.sqlite'));
(new Migrator($pdo, $root . '/migrations'))->run();
$id = bin2hex(random_bytes(8));
$pdo->prepare('INSERT INTO users (id,email,first_name,last_name,role,created_at) VALUES (?,?,?,?,?,?)')
    ->execute([$id, strtolower($email), $first, $last, $role, gmdate('c')]);
echo "Utilisateur $email créé ($role).\n";
