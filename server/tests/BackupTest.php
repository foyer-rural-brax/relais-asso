<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\{Backup, Db, MigrationException, Migrator};

final class BackupTest extends TestCase
{
    use TempDir;

    private function db(): PDO
    {
        $pdo = Db::connect($this->tempDir() . '/relais.sqlite');
        $pdo->exec('CREATE TABLE note (v TEXT); INSERT INTO note VALUES (\'v1\')');
        return $pdo;
    }

    private function value(string $path): string
    {
        return (string) (new PDO('sqlite:' . $path))->query('SELECT v FROM note')->fetchColumn();
    }

    public function testCreatesAConsistentPrivateCopyWhileTheDatabaseIsInWalMode(): void
    {
        $pdo = $this->db();
        $path = (new Backup($pdo, $this->tempDir() . '/backups'))->create('Avant déploiement !');
        $this->assertStringContainsString('avant-d-ploiement', $path);
        $this->assertSame('v1', $this->value($path));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
    }

    public function testKeepsOnlyTheMostRecentBackups(): void
    {
        $backup = new Backup($this->db(), $this->tempDir() . '/backups', keep: 2);
        $first = $backup->create('a');
        $backup->create('b');
        $third = $backup->create('c');
        $this->assertCount(2, $backup->list());
        $this->assertFileDoesNotExist($first);
        $this->assertSame($third, $backup->list()[0]['path'], 'du plus récent au plus ancien');
    }

    public function testRestoreReplacesTheDatabaseAndKeepsASafetyCopy(): void
    {
        $pdo = $this->db();
        $dir = $this->tempDir() . '/backups';
        $saved = (new Backup($pdo, $dir))->create('nuit');
        $pdo->exec("UPDATE note SET v = 'v2'"); // écriture après la sauvegarde, journal WAL non vide
        $pdo = null;

        $safety = Backup::restore($saved, $this->tempDir() . '/relais.sqlite', $dir);

        $this->assertSame('v1', $this->value($this->tempDir() . '/relais.sqlite'));
        $this->assertSame('v2', $this->value($safety), 'la base remplacée est conservée');
        $this->assertStringContainsString('avant-restauration', $safety);
        $this->assertFileDoesNotExist($this->tempDir() . '/relais.sqlite-wal', "le journal de l'ancienne base ne doit pas être rejoué");
    }

    public function testRestoredOlderDatabaseIsMigratedAgain(): void
    {
        $migrations = $this->tempDir() . '/migrations';
        mkdir($migrations);
        file_put_contents("$migrations/001_a.sql", 'CREATE TABLE a (x); INSERT INTO a VALUES (1);');
        $dbPath = $this->tempDir() . '/relais.sqlite';
        $dir = $this->tempDir() . '/backups';
        $pdo = Db::connect($dbPath);
        (new Migrator($pdo, $migrations))->run();
        $before001 = (new Backup($pdo, $dir))->create('v1');

        file_put_contents("$migrations/002_b.sql", 'CREATE TABLE b (y);');
        (new Migrator($pdo, $migrations))->run();
        $pdo = null;

        // Retour arrière : on restaure l'état d'avant 002 ; le code (avec 002) la remigre au démarrage.
        Backup::restore($before001, $dbPath, $dir);
        $pdo = Db::connect($dbPath);
        $this->assertSame(['001_a.sql'], Backup::check($dbPath));
        $this->assertSame(['002_b.sql'], (new Migrator($pdo, $migrations))->run());
    }

    public function testRestoreRefusesAFileThatIsNotAHealthyDatabase(): void
    {
        $bad = $this->tempDir() . '/relais-faux.sqlite';
        file_put_contents($bad, str_repeat('pas une base sqlite ', 200));
        $dbPath = $this->tempDir() . '/relais.sqlite';
        $pdo = $this->db();
        $pdo = null;
        try {
            Backup::restore($bad, $dbPath, $this->tempDir() . '/backups');
            $this->fail('Un fichier corrompu ne doit pas remplacer la base.');
        } catch (MigrationException $e) {
            $this->assertStringContainsString("n'est pas une base SQLite saine", $e->getMessage());
        }
        $this->assertSame('v1', $this->value($dbPath), 'la base en place est intacte');
    }

    public function testRestoreRefusesAMissingFile(): void
    {
        $this->expectException(MigrationException::class);
        Backup::restore($this->tempDir() . '/absent.sqlite', $this->tempDir() . '/relais.sqlite', $this->tempDir() . '/backups');
    }
}
