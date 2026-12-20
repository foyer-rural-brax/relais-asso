<?php
declare(strict_types=1);

// Données FICTIVES pour le développement. Usage : php bin/seed-demo.php
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Config, Db, Migrator};

$root = dirname(__DIR__);
$config = Config::load($root);
$pdo = Db::connect($root . '/' . $config->get('DB_PATH', 'var/relais.sqlite'));
(new Migrator($pdo, $root . '/migrations'))->run();

$now = gmdate('c');
$pdo->exec("INSERT OR IGNORE INTO users (id,email,first_name,last_name,role,created_at) VALUES
  ('u-demo','demo@example.org','Camille','Demo','animateur','$now')");
$pdo->exec("INSERT OR IGNORE INTO activities (id,name,category) VALUES
  ('a-yoga','Yoga du mardi','Sport'), ('a-theatre','Théâtre ados','Culture')");
$pdo->exec("INSERT OR IGNORE INTO activity_users VALUES ('a-yoga','u-demo'), ('a-theatre','u-demo')");
$pdo->exec("INSERT OR IGNORE INTO members (id,activity_id,first_name,last_name) VALUES
  ('m1','a-yoga','Léa','Martin'), ('m2','a-yoga','Tom','Durand'), ('m3','a-yoga','Inès','Petit'),
  ('m4','a-theatre','Noé','Bernard'), ('m5','a-theatre','Jade','Moreau')");
echo "Données de démonstration créées (demo@example.org).\n";
