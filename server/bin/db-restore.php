<?php
declare(strict_types=1);

// Restaure la base depuis une sauvegarde. Usage :
//   php bin/db-restore.php --list                  liste les sauvegardes
//   php bin/db-restore.php <fichier|latest>        affiche ce qui serait fait
//   php bin/db-restore.php <fichier|latest> --yes  restaure (la base actuelle est d'abord sauvegardée « avant-restauration »)
// À lancer application arrêtée ou hors trafic. Une sauvegarde plus ancienne que le code est migrée au prochain démarrage.
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Backup, Bootstrap, Config, MigrationException, Migrator};

$root = dirname(__DIR__);
$config = Config::load($root);
$dir = Bootstrap::backupDir($root, $config);
$dbPath = Bootstrap::dbPath($root, $config);
$keep = $config->int('BACKUP_KEEP', 14);

try {
    // Les sauvegardes se listent sans ouvrir la base : la restauration doit marcher même si elle est abîmée.
    $backups = (new Backup(new PDO('sqlite::memory:'), $dir, $keep))->list();
    $args = array_values(array_filter(array_slice($argv, 1), static fn(string $a): bool => !str_starts_with($a, '--')));

    if (in_array('--list', $argv, true) || $args === []) {
        foreach ($backups as $b) {
            printf("%s  %8d Ko  %s\n", gmdate('Y-m-d H:i', $b['mtime']), intdiv($b['size'], 1024), $b['name']);
        }
        echo $backups ? '' : "Aucune sauvegarde dans $dir\n";
        exit(0);
    }

    $source = $args[0] === 'latest' ? ($backups[0]['path'] ?? null) : (is_file($args[0]) ? $args[0] : $dir . '/' . basename($args[0]));
    if ($source === null || !is_file($source)) {
        throw new MigrationException('Sauvegarde introuvable : ' . $args[0]);
    }

    // La sauvegarde doit être connue du code : une base plus récente que l'application ne démarrerait pas.
    $inBackup = Backup::check($source);
    $known = array_map('basename', glob($root . '/migrations/*.sql') ?: []);
    $unknown = array_diff($inBackup, $known);
    if ($unknown !== []) {
        throw new MigrationException('Cette sauvegarde contient des migrations inconnues de ce code (' . implode(', ', $unknown) . ') : déployer la version correspondante du code.');
    }
    $later = array_diff($known, $inBackup);
    echo "Sauvegarde : $source\n";
    echo $later ? 'Migrations appliquées au prochain démarrage : ' . implode(', ', $later) . "\n" : "Schéma à jour.\n";

    if (!in_array('--yes', $argv, true)) {
        echo "Rien n'a été modifié. Relancer avec --yes pour restaurer.\n";
        exit(0);
    }
    $safety = Backup::restore($source, $dbPath, $dir, $keep);
    echo "Base restaurée.\n", $safety !== '' ? "Ancienne base conservée : $safety\n" : '';
} catch (MigrationException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
