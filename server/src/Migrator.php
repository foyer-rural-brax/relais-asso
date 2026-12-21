<?php
declare(strict_types=1);

namespace RelaisAsso;

use PDO;

/**
 * Applique dans l'ordre les fichiers migrations/NNN_nom.sql pas encore appliqués.
 *
 * Garde-fous :
 *  - empreinte (SHA-256) de chaque migration enregistrée ; une migration déjà appliquée ne doit plus changer ;
 *  - refus de démarrer si la base contient une migration inconnue du code (code plus ancien que la base) ;
 *  - refus d'une migration qui s'intercalerait avant la dernière appliquée ;
 *  - verrou de fichier : une seule exécution à la fois (plusieurs requêtes web au premier démarrage) ;
 *  - sauvegarde cohérente de la base avant d'appliquer quoi que ce soit (base déjà en service) ;
 *  - chaque migration dans une transaction, clés étrangères suspendues puis vérifiées (foreign_key_check) :
 *    en cas d'erreur, tout est annulé et la base reste dans son état précédent.
 *
 * Une migration ne contient ni BEGIN/COMMIT ni PRAGMA : le migrateur s'en charge. Pas de migration « descendante » :
 * revenir en arrière = restaurer la sauvegarde et redéployer le code précédent (voir docs/deploiement.md).
 */
final class Migrator
{
    public function __construct(
        private PDO $pdo,
        private string $dir,
        private ?Backup $backup = null,
        private ?string $lockFile = null,
    ) {}

    /** @return list<string> migrations appliquées pendant cet appel */
    public function run(): array
    {
        if ($this->pending() === []) {
            return [];
        }
        $lock = $this->lockFile === null ? null : FileLock::acquire($this->lockFile);
        try {
            $pending = $this->pending(); // une autre requête a pu migrer entre-temps
            if ($pending === []) {
                return [];
            }
            if ($this->backup !== null && $this->hasApplied()) {
                $this->backup->create('avant-' . preg_replace('/\.sql$/', '', $pending[0]));
            }
            foreach ($pending as $name) {
                $this->apply($name);
            }
            return $pending;
        } finally {
            $lock?->release();
        }
    }

    /**
     * Migrations en attente, après contrôle de cohérence entre la base et les fichiers.
     *
     * @return list<string>
     */
    public function pending(): array
    {
        $this->ensureTable();
        $files = $this->files();
        $applied = [];
        foreach ($this->pdo->query('SELECT name, checksum FROM schema_migrations ORDER BY name')->fetchAll() as $row) {
            $name = $row['name'];
            if (!isset($files[$name])) {
                throw new MigrationException(
                    "La base contient la migration $name, inconnue de ce code : la base est plus récente que l'application. "
                    . 'Déployer la version correspondante du code, ou restaurer une sauvegarde antérieure (php bin/db-restore.php --list).'
                );
            }
            if ($row['checksum'] !== self::checksum($files[$name])) {
                throw new MigrationException(
                    "La migration $name a été modifiée après avoir été appliquée. Les migrations sont en ajout seul : "
                    . 'rétablir le fichier d\'origine et écrire une nouvelle migration.'
                );
            }
            $applied[] = $name;
        }
        $pending = array_values(array_diff(array_keys($files), $applied));
        if ($applied !== [] && $pending !== [] && $pending[0] < end($applied)) {
            throw new MigrationException("La migration {$pending[0]} s'intercale avant {$applied[count($applied) - 1]}, déjà appliquée : renuméroter à la suite.");
        }
        return $pending;
    }

    /** @return list<array{name:string, applied_at:?string}> toutes les migrations connues, appliquées ou non */
    public function status(): array
    {
        $this->pending();
        $at = $this->pdo->query('SELECT name, applied_at FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
        return array_map(
            static fn(string $name): array => ['name' => $name, 'applied_at' => $at[$name] ?? null],
            array_keys($this->files()),
        );
    }

    private function hasApplied(): bool
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn() > 0;
    }

    private function ensureTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name TEXT PRIMARY KEY, applied_at TEXT NOT NULL, checksum TEXT NOT NULL)');
        $columns = $this->pdo->query("SELECT name FROM pragma_table_info('schema_migrations')")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('checksum', $columns, true)) {
            throw new MigrationException(
                'Cette base a été créée avant la première version du schéma (base de développement) : '
                . 'la supprimer (fichier var/relais.sqlite et ses -wal / -shm) pour la recréer.'
            );
        }
    }

    /** @return array<string,string> nom => chemin, trié */
    private function files(): array
    {
        $files = [];
        foreach (glob($this->dir . '/*.sql') ?: [] as $path) {
            $name = basename($path);
            if (!preg_match('/^\d{3,}_[a-z0-9_]+\.sql$/', $name)) {
                throw new MigrationException("Nom de migration invalide : $name (attendu : NNN_nom_en_minuscules.sql).");
            }
            $files[$name] = $path;
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    /** Empreinte indépendante des fins de ligne (dépôt récupéré sous Windows). */
    private static function checksum(string $path): string
    {
        return hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($path)));
    }

    private function apply(string $name): void
    {
        $path = $this->dir . '/' . $name;
        // PRAGMA foreign_keys est sans effet dans une transaction : on le suspend avant (reconstruction de tables).
        $this->pdo->exec('PRAGMA foreign_keys = OFF');
        try {
            $this->pdo->beginTransaction();
            $this->pdo->exec((string) file_get_contents($path));
            $violations = $this->pdo->query('PRAGMA foreign_key_check')->fetchAll();
            if ($violations !== []) {
                $tables = implode(', ', array_unique(array_column($violations, 'table')));
                throw new MigrationException(count($violations) . " ligne(s) violent une clé étrangère (tables : $tables).");
            }
            $this->pdo->prepare('INSERT INTO schema_migrations (name, applied_at, checksum) VALUES (?, ?, ?)')
                ->execute([$name, gmdate('c'), self::checksum($path)]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new MigrationException(
                "Échec de la migration $name, annulée : " . $e->getMessage()
                . ' La base est inchangée ; une sauvegarde a été faite avant la migration (php bin/db-restore.php --list).',
                0,
                $e,
            );
        } finally {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
        }
    }
}
