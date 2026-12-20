<?php
declare(strict_types=1);

namespace RelaisAsso;

use PDO;

/** Applique dans l'ordre les fichiers migrations/NNN_*.sql pas encore appliqués. */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir) {}

    /** @return list<string> migrations appliquées pendant cet appel */
    public function run(): array
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name TEXT PRIMARY KEY, applied_at TEXT NOT NULL)');
        $done = $this->pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files);
        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            $this->pdo->beginTransaction();
            $this->pdo->exec((string) file_get_contents($file));
            $this->pdo->prepare('INSERT INTO schema_migrations (name, applied_at) VALUES (?, ?)')
                ->execute([$name, gmdate('c')]);
            $this->pdo->commit();
            $applied[] = $name;
        }
        return $applied;
    }
}
