<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\{Backup, Db, MigrationException, Migrator};

final class MigratorTest extends TestCase
{
    use TempDir;

    private function migrations(array $files): string
    {
        $dir = $this->tempDir() . '/migrations';
        is_dir($dir) || mkdir($dir);
        foreach ($files as $name => $sql) {
            file_put_contents("$dir/$name", $sql);
        }
        return $dir;
    }

    private function db(): PDO
    {
        return Db::connect($this->tempDir() . '/test.sqlite');
    }

    private function migrator(PDO $pdo, string $dir, bool $backup = false): Migrator
    {
        return new Migrator(
            $pdo,
            $dir,
            $backup ? new Backup($pdo, $this->tempDir() . '/backups') : null,
            $this->tempDir() . '/test.sqlite.lock',
        );
    }

    private function tables(PDO $pdo): array
    {
        return $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testAppliesInOrderOnceAndRecordsChecksums(): void
    {
        $dir = $this->migrations(['001_a.sql' => 'CREATE TABLE a (x);', '002_b.sql' => 'CREATE TABLE b (y);']);
        $pdo = $this->db();
        $this->assertSame(['001_a.sql', '002_b.sql'], $this->migrator($pdo, $dir)->run());
        $this->assertSame([], $this->migrator($pdo, $dir)->run());
        $this->assertSame(['a', 'b', 'schema_migrations'], $this->tables($pdo));
        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(checksum) FROM schema_migrations')->fetchColumn());
    }

    public function testRefusesAMigrationModifiedAfterItWasApplied(): void
    {
        $dir = $this->migrations(['001_a.sql' => 'CREATE TABLE a (x);']);
        $pdo = $this->db();
        $this->migrator($pdo, $dir)->run();
        file_put_contents("$dir/001_a.sql", 'CREATE TABLE a (x, y);');
        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('modifiée');
        $this->migrator($pdo, $dir)->run();
    }

    public function testChecksumIgnoresLineEndings(): void
    {
        $dir = $this->migrations(['001_a.sql' => "CREATE TABLE a (x);\nCREATE TABLE b (y);\n"]);
        $pdo = $this->db();
        $this->migrator($pdo, $dir)->run();
        file_put_contents("$dir/001_a.sql", "CREATE TABLE a (x);\r\nCREATE TABLE b (y);\r\n"); // dépôt récupéré sous Windows
        $this->assertSame([], $this->migrator($pdo, $dir)->run());
    }

    public function testRefusesToRunOnADatabaseNewerThanTheCode(): void
    {
        $dir = $this->migrations(['001_a.sql' => 'CREATE TABLE a (x);', '002_b.sql' => 'CREATE TABLE b (y);']);
        $pdo = $this->db();
        $this->migrator($pdo, $dir)->run();
        unlink("$dir/002_b.sql"); // code plus ancien déployé sur une base déjà migrée
        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('plus récente que l\'application');
        $this->migrator($pdo, $dir)->run();
    }

    public function testRefusesAMigrationInsertedBeforeAnAppliedOne(): void
    {
        $dir = $this->migrations(['001_a.sql' => 'CREATE TABLE a (x);', '003_c.sql' => 'CREATE TABLE c (z);']);
        $pdo = $this->db();
        $this->migrator($pdo, $dir)->run();
        $this->migrations(['002_b.sql' => 'CREATE TABLE b (y);']);
        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage("s'intercale");
        $this->migrator($pdo, $dir)->run();
    }

    public function testRejectsInvalidFileNames(): void
    {
        $dir = $this->migrations(['migration-sans-numero.sql' => 'SELECT 1;']);
        $this->expectException(MigrationException::class);
        $this->migrator($this->db(), $dir)->run();
    }

    public function testFailedMigrationIsRolledBackEntirely(): void
    {
        $dir = $this->migrations([
            '001_a.sql' => 'CREATE TABLE a (x);',
            '002_boom.sql' => 'CREATE TABLE b (y); INSERT INTO a VALUES (1); INSERT INTO table_inexistante VALUES (1);',
        ]);
        $pdo = $this->db();
        try {
            $this->migrator($pdo, $dir)->run();
            $this->fail('La migration 002 aurait dû échouer.');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('002_boom.sql', $e->getMessage());
        }
        $this->assertSame(['a', 'schema_migrations'], $this->tables($pdo), 'aucune trace partielle de 002');
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM a')->fetchColumn());
        $this->assertSame(['001_a.sql'], $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame(1, (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn(), 'clés étrangères réactivées après un échec');
    }

    public function testForeignKeyViolationAfterAMigrationIsRolledBack(): void
    {
        $dir = $this->migrations([
            '001_a.sql' => 'CREATE TABLE parent (id INTEGER PRIMARY KEY); CREATE TABLE child (p INTEGER REFERENCES parent(id));',
            '002_orphan.sql' => 'INSERT INTO child VALUES (42);',
        ]);
        $pdo = $this->db();
        try {
            $this->migrator($pdo, $dir)->run();
            $this->fail('La violation de clé étrangère aurait dû annuler la migration.');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('clé étrangère', $e->getMessage());
        }
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM child')->fetchColumn());
    }

    public function testTablesCanBeRebuiltWhileForeignKeysAreSuspended(): void
    {
        $dir = $this->migrations([
            '001_a.sql' => 'CREATE TABLE parent (id INTEGER PRIMARY KEY, n); CREATE TABLE child (p INTEGER REFERENCES parent(id) ON DELETE CASCADE);'
                . ' INSERT INTO parent VALUES (1, "x"); INSERT INTO child VALUES (1);',
            // Recette SQLite de reconstruction : sans suspension des clés, DROP TABLE parent supprimerait child en cascade.
            '002_rebuild.sql' => 'CREATE TABLE parent_new (id INTEGER PRIMARY KEY, n, m DEFAULT 0); INSERT INTO parent_new (id, n) SELECT id, n FROM parent;'
                . ' DROP TABLE parent; ALTER TABLE parent_new RENAME TO parent;',
        ]);
        $pdo = $this->db();
        $this->migrator($pdo, $dir)->run();
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM child')->fetchColumn());
    }

    public function testBacksUpAnExistingDatabaseBeforeMigratingButNotAFreshOne(): void
    {
        $dir = $this->migrations(['001_a.sql' => 'CREATE TABLE a (x); INSERT INTO a VALUES (1);']);
        $pdo = $this->db();
        $this->migrator($pdo, $dir, backup: true)->run();
        $this->assertSame([], glob($this->tempDir() . '/backups/*') ?: [], 'base neuve : rien à sauvegarder');

        $this->migrations(['002_b.sql' => 'DROP TABLE a;']);
        $this->migrator($pdo, $dir, backup: true)->run();
        $backups = glob($this->tempDir() . '/backups/*.sqlite') ?: [];
        $this->assertCount(1, $backups);
        $this->assertStringContainsString('avant-002_b', $backups[0]);
        $this->assertSame(['001_a.sql'], Backup::check($backups[0]), 'la sauvegarde est l\'état avant 002');
        $copy = new PDO('sqlite:' . $backups[0]);
        $this->assertSame(1, (int) $copy->query('SELECT COUNT(*) FROM a')->fetchColumn());
    }

    public function testExplainsHowToRecoverFromADatabaseOfAnEarlierPrototype(): void
    {
        $pdo = $this->db();
        $pdo->exec('CREATE TABLE schema_migrations (name TEXT PRIMARY KEY, applied_at TEXT NOT NULL)'); // format d'avant la 1re version
        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('base de développement');
        $this->migrator($pdo, $this->migrations(['001_a.sql' => 'CREATE TABLE a (x);']))->run();
    }

    public function testStatusListsAppliedAndPending(): void
    {
        $dir = $this->migrations(['001_a.sql' => 'CREATE TABLE a (x);']);
        $pdo = $this->db();
        $this->migrator($pdo, $dir)->run();
        $this->migrations(['002_b.sql' => 'CREATE TABLE b (y);']);
        $status = $this->migrator($pdo, $dir)->status();
        $this->assertSame(['001_a.sql', '002_b.sql'], array_column($status, 'name'));
        $this->assertNotNull($status[0]['applied_at']);
        $this->assertNull($status[1]['applied_at']);
    }
}
