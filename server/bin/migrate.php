<?php
declare(strict_types=1);

// Applique les migrations en attente (une sauvegarde est faite avant). Usage :
//   php bin/migrate.php            applique
//   php bin/migrate.php --status   liste les migrations, appliquées ou en attente (ne modifie rien)
// L'API les applique aussi d'elle-même au premier démarrage (sauf AUTO_MIGRATE=0) ; cette commande sert
// à les lancer à la main au déploiement, ou quand AUTO_MIGRATE=0.
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Bootstrap, Config, MigrationException};

$root = dirname(__DIR__);
$config = Config::load($root);
try {
    $migrator = Bootstrap::migrator($root, $config, Bootstrap::database($root, migrate: false));
    if (in_array('--status', $argv, true)) {
        foreach ($migrator->status() as $m) {
            echo str_pad($m['name'], 40), $m['applied_at'] ?? 'EN ATTENTE', "\n";
        }
        exit(0);
    }
    $applied = $migrator->run();
    echo $applied ? 'Appliquées : ' . implode(', ', $applied) . "\n" : "Base à jour.\n";
} catch (MigrationException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
