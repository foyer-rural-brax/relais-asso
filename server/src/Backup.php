<?php
declare(strict_types=1);

namespace RelaisAsso;

use PDO;

/**
 * Sauvegardes de la base SQLite : copie cohérente à chaud (VACUUM INTO, sûr même en mode WAL et pendant des
 * écritures), vérifiée, avec rotation. Les copies contiennent des données personnelles : droits 0600, dossier
 * hors de la racine web.
 */
final class Backup
{
    public function __construct(private PDO $pdo, private string $dir, private int $keep = 14) {}

    /** Crée une sauvegarde vérifiée et retourne son chemin. */
    public function create(string $label = 'manuelle'): string
    {
        if (!is_dir($this->dir) && !mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new MigrationException("Impossible de créer le dossier de sauvegarde {$this->dir}.");
        }
        $label = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower($label)), '-') ?: 'manuelle';
        $base = $this->dir . '/relais-' . gmdate('Ymd\THis\Z') . '-' . $label;
        $path = $base . '.sqlite';
        for ($i = 2; file_exists($path); $i++) {
            $path = $base . '_' . $i . '.sqlite';
        }
        try {
            $this->pdo->exec('VACUUM INTO ' . $this->pdo->quote($path));
            chmod($path, 0600);
            self::check($path);
        } catch (\Throwable $e) {
            if (is_file($path)) {
                unlink($path);
            }
            throw new MigrationException('Sauvegarde impossible : ' . $e->getMessage(), 0, $e);
        }
        $this->prune();
        return $path;
    }

    /** @return list<array{path:string,name:string,size:int,mtime:int}> du plus récent au plus ancien */
    public function list(): array
    {
        $out = [];
        foreach (glob($this->dir . '/relais-*.sqlite') ?: [] as $path) {
            $out[] = ['path' => $path, 'name' => basename($path), 'size' => (int) filesize($path), 'mtime' => (int) filemtime($path)];
        }
        usort($out, static fn(array $a, array $b): int => [$b['mtime'], $b['name']] <=> [$a['mtime'], $a['name']]);
        return $out;
    }

    /**
     * Vérifie qu'un fichier est une base SQLite saine de Relais Asso et retourne ses migrations appliquées.
     *
     * @return list<string>
     */
    public static function check(string $path): array
    {
        if (!is_file($path)) {
            throw new MigrationException("Fichier introuvable : $path");
        }
        try {
            $pdo = new PDO('sqlite:' . $path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
                throw new MigrationException('integrity_check en échec');
            }
            $has = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'schema_migrations'")->fetchColumn();
            return $has ? $pdo->query('SELECT name FROM schema_migrations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN) : [];
        } catch (\PDOException | MigrationException $e) {
            throw new MigrationException("Le fichier $path n'est pas une base SQLite saine : " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Remplace la base par une sauvegarde. La base actuelle est d'abord sauvegardée (« avant-restauration »).
     * À lancer application arrêtée ou hors trafic ; le verrou de migration est pris pendant l'opération.
     * Une sauvegarde plus ancienne que le code est migrée au prochain démarrage.
     *
     * @return string chemin de la copie de sécurité de la base remplacée ('' si elle n'existait pas)
     */
    public static function restore(string $source, string $dbPath, string $backupDir, int $keep = 14): string
    {
        self::check($source);
        $lock = FileLock::acquire($dbPath . '.lock');
        try {
            $safety = '';
            if (is_file($dbPath)) {
                $current = Db::connect($dbPath);
                $safety = (new self($current, $backupDir, $keep))->create('avant-restauration');
                $current = null; // ferme la connexion avant de remplacer le fichier
            }
            $tmp = $dbPath . '.restore';
            if (!copy($source, $tmp)) {
                throw new MigrationException("Copie de $source impossible.");
            }
            foreach (['-wal', '-shm'] as $suffix) { // journal de l'ancienne base : ne doit pas être rejoué sur la nouvelle
                if (is_file($dbPath . $suffix)) {
                    unlink($dbPath . $suffix);
                }
            }
            if (!rename($tmp, $dbPath)) {
                throw new MigrationException("Remplacement de $dbPath impossible.");
            }
            self::check($dbPath);
            return $safety;
        } finally {
            $lock->release();
        }
    }

    private function prune(): void
    {
        if ($this->keep <= 0) {
            return;
        }
        foreach (array_slice($this->list(), $this->keep) as $old) {
            unlink($old['path']);
        }
    }
}
