<?php
declare(strict_types=1);

// Données FICTIVES pour le développement. Usage : php bin/seed-demo.php
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\Bootstrap;

$pdo = Bootstrap::database(dirname(__DIR__));

$now = gmdate('c');
// Camille anime le yoga et est référente du théâtre (où elle est aussi inscrite) ; Claude, du CA, suit les deux.
$pdo->exec("INSERT OR IGNORE INTO people (id,pepsup_id,first_name,last_name,email,created_at) VALUES
  ('p-camille','demo-1','Camille','Demo','demo@example.org','$now'),
  ('p-claude','demo-2','Claude','Correspondant','correspondant@example.org','$now'),
  ('p-lea','demo-3','Léa','Martin',NULL,'$now'), ('p-tom','demo-4','Tom','Durand',NULL,'$now'),
  ('p-ines','demo-5','Inès','Petit',NULL,'$now'), ('p-noe','demo-6','Noé','Bernard',NULL,'$now'),
  ('p-jade','demo-7','Jade','Moreau',NULL,'$now')");
$pdo->exec("INSERT OR IGNORE INTO activities (id,name,category) VALUES
  ('a-yoga','Yoga du mardi','Sport'), ('a-theatre','Théâtre ados','Culture')");
$pdo->exec("INSERT OR IGNORE INTO slots (id,activity_id,weekday,start_time,end_time) VALUES
  ('s-yoga','a-yoga',2,'18:30','19:30'), ('s-theatre-mer','a-theatre',3,'17:00','18:30'), ('s-theatre-sam','a-theatre',6,'10:00','11:30')");
$pdo->exec("INSERT OR IGNORE INTO activity_roles (activity_id,person_id,role) VALUES
  ('a-yoga','p-camille','animateur'), ('a-theatre','p-camille','referent'),
  ('a-yoga','p-claude','correspondant'), ('a-theatre','p-claude','correspondant')");
$pdo->exec("INSERT OR IGNORE INTO enrollments (id,slot_id,person_id) VALUES
  ('e1','s-yoga','p-lea'), ('e2','s-yoga','p-tom'), ('e3','s-yoga','p-ines'),
  ('e4','s-theatre-mer','p-noe'), ('e5','s-theatre-mer','p-camille'), ('e6','s-theatre-sam','p-jade')");
echo "Données de démonstration créées (demo@example.org).\n";
