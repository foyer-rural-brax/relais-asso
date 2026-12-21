<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\{Db, Migrator};

/** Règles d'intégrité portées par le schéma lui-même (décision 0011). */
final class SchemaTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = Db::connect(':memory:');
        (new Migrator($this->pdo, __DIR__ . '/../migrations'))->run();
        $this->pdo->exec("
          INSERT INTO people (id,pepsup_id,first_name,last_name,email,created_at) VALUES
            ('p1','P1','Ada','L','ada@x.org','t'), ('p2','P2','Léa','M',NULL,'t');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga');
          INSERT INTO slots (id,activity_id,weekday,start_time,end_time) VALUES ('sl1','act1',2,'18:30','19:30');
          INSERT INTO enrollments (id,slot_id,person_id) VALUES ('e1','sl1','p2');
          INSERT INTO sessions (id,slot_id,date,created_at) VALUES ('s1','sl1','2026-12-17','t');
          INSERT INTO attendances VALUES ('a1','s1','e1',1,'t',NULL);
        ");
    }

    /** @return iterable<string,array{string}> */
    public static function invalidStatements(): iterable
    {
        yield 'une session par créneau et par date' => ["INSERT INTO sessions (id,slot_id,date,created_at) VALUES ('sx','sl1','2026-12-17','t')"];
        yield 'format de date' => ["INSERT INTO sessions (id,slot_id,date,created_at) VALUES ('sx','sl1','17/12/2026','t')"];
        yield 'présence 0 ou 1' => ["INSERT INTO attendances VALUES ('ax','s1','e1',2,'t',NULL)"];
        yield 'une présence par inscription et session' => ["INSERT INTO attendances VALUES ('ax','s1','e1',0,'t',NULL)"];
        yield 'rôle connu' => ["INSERT INTO activity_roles VALUES ('act1','p1','chef')"];
        yield 'pepsup_id unique' => ["INSERT INTO people (id,pepsup_id,first_name,last_name,created_at) VALUES ('px','P1','a','b','t')"];
        yield 'e-mail unique sans tenir compte de la casse' => ["INSERT INTO people (id,first_name,last_name,email,created_at) VALUES ('px','a','b','ADA@x.org','t')"];
        yield 'jour de la semaine' => ["INSERT INTO slots (id,activity_id,weekday,start_time,end_time) VALUES ('sx','act1',8,'18:30','19:30')"];
        yield 'format de l\'heure de début' => ["INSERT INTO slots (id,activity_id,weekday,start_time,end_time) VALUES ('sx','act1',2,'6h30','19:30')"];
        yield 'format de l\'heure de fin' => ["INSERT INTO slots (id,activity_id,weekday,start_time,end_time) VALUES ('sx','act1',2,'18:30','19h30')"];
        yield 'fin après le début' => ["INSERT INTO slots (id,activity_id,weekday,start_time,end_time) VALUES ('sx','act1',2,'18:30','18:30')"];
        yield 'fin avant le début' => ["INSERT INTO slots (id,activity_id,weekday,start_time,end_time) VALUES ('sx','act1',2,'19:10','18:00')"];
        yield 'heure de fin obligatoire' => ["INSERT INTO slots (id,activity_id,weekday,start_time) VALUES ('sx','act1',2,'18:30')"];
        yield 'une inscription par créneau et personne' => ["INSERT INTO enrollments (id,slot_id,person_id) VALUES ('ex','sl1','p2')"];
        yield 'créneau existant' => ["INSERT INTO enrollments (id,slot_id,person_id) VALUES ('ex','inconnu','p1')"];
        yield 'groupe Peps\'up unique' => ["UPDATE slots SET pepsup_group_id = 'G'; INSERT INTO slots (id,activity_id,weekday,start_time,end_time,pepsup_group_id) VALUES ('sx','act1',3,'10:00','11:00','G')"];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidStatements')]
    public function testRefusesInvalidData(string $sql): void
    {
        $this->expectException(\PDOException::class);
        $this->pdo->exec($sql);
    }

    /** @return iterable<string,array{string}> */
    public static function historyDeletions(): iterable
    {
        yield 'une inscription avec des présences' => ["DELETE FROM enrollments WHERE id = 'e1'"];
        yield 'une session avec des présences' => ["DELETE FROM sessions WHERE id = 's1'"];
        yield 'un créneau avec des sessions' => ["DELETE FROM slots WHERE id = 'sl1'"];
        yield 'une activité avec des créneaux' => ["DELETE FROM activities WHERE id = 'act1'"];
        yield 'une personne inscrite' => ["DELETE FROM people WHERE id = 'p2'"];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('historyDeletions')]
    public function testHistoryCannotBeDeleted(string $sql): void
    {
        $this->expectException(\PDOException::class);
        $this->pdo->exec($sql);
    }

    public function testRolesAndLoginDataFollowThePerson(): void
    {
        $this->pdo->exec("INSERT INTO activity_roles VALUES ('act1','p1','animateur')");
        $this->pdo->exec("INSERT INTO devices (person_id,token_hash,created_at,last_seen_at,expires_at) VALUES ('p1','h','a','b','c')");
        $this->pdo->exec("DELETE FROM people WHERE id = 'p1'");
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM activity_roles')->fetchColumn());
        $this->assertSame(0, (int) $this->pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn());
    }

    public function testSeveralPeopleMayHaveNoPepsupIdOrEmail(): void
    {
        $this->pdo->exec("INSERT INTO people (id,first_name,last_name,created_at) VALUES ('n1','a','b','t'), ('n2','c','d','t')");
        $this->assertSame(4, (int) $this->pdo->query('SELECT COUNT(*) FROM people')->fetchColumn());
    }
}
