<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Config, Db, Migrator};

$root = dirname(__DIR__);
$config = Config::load($root);
$pdo = Db::connect($root . '/' . $config->get('DB_PATH', 'var/relais.sqlite'));
$applied = (new Migrator($pdo, $root . '/migrations'))->run();
echo $applied ? 'Appliquées : ' . implode(', ', $applied) . "\n" : "Base à jour.\n";
