<?php
declare(strict_types=1);

// Sauvegarde cohérente de la base (à chaud, vérifiée, avec rotation BACKUP_KEEP). À lancer par cron, ex. :
//   15 2 * * * php /chemin/server/bin/db-backup.php
// Usage : php bin/db-backup.php [étiquette]
// Copier ensuite le dossier de sauvegarde HORS du serveur (une sauvegarde sur le même disque ne protège pas du disque).
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Bootstrap, Config, MigrationException};

$root = dirname(__DIR__);
$config = Config::load($root);
try {
    $pdo = Bootstrap::database($root, migrate: false);
    echo Bootstrap::backup($root, $config, $pdo)->create($argv[1] ?? 'manuelle'), "\n";
} catch (MigrationException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
