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
          INSERT INTO people (id,external_id,first_name,last_name,email,created_at) VALUES
            ('p1','P1','Ada','L','ada@x.org','t'), ('p2','P2','Léa','M',NULL,'t');
          INSERT INTO seasons VALUES ('n1','2026-2027','2026-07-01','2027-06-30','active');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga');
          INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sl1','act1','n1','approved',2,'18:30','19:30');
          INSERT INTO enrollments (id,slot_id,person_id) VALUES ('e1','sl1','p2');
          INSERT INTO sessions (id,slot_id,date,created_at) VALUES ('s1','sl1','2026-12-17','t');
          INSERT INTO attendances VALUES ('a1','s1','e1','present',NULL,'t',NULL);
        ");
    }

    /** @return iterable<string,array{string}> */
    public static function invalidStatements(): iterable
    {
        yield 'une session par créneau et par date' => ["INSERT INTO sessions (id,slot_id,date,created_at) VALUES ('sx','sl1','2026-12-17','t')"];
        yield 'format de date' => ["INSERT INTO sessions (id,slot_id,date,created_at) VALUES ('sx','sl1','17/12/2026','t')"];
        yield 'état de présence connu' => ["UPDATE attendances SET status = 'peut-être'"];
        yield 'rattrapage sans cours annulé' => ["UPDATE attendances SET made_up_on = '2027-01-05'"];
        yield 'rattrapage sur un cours non renseigné' => ["UPDATE attendances SET status = NULL, made_up_on = '2027-01-05'"];
        yield 'activité à jour fixe qui devient hebdomadaire' => ["UPDATE activities SET recurrence = 'weekly'"];
        yield 'créneau sans jour sur une activité à jour fixe' => ["INSERT INTO slots (id,activity_id,season_id) VALUES ('sx','act1','n1')"];
        yield 'créneau avec un jour sur une activité hebdomadaire' => ["INSERT INTO activities (id,name,recurrence) VALUES ('g','G','weekly'); INSERT INTO slots (id,activity_id,season_id,weekday,start_time,end_time) VALUES ('sx','g','n1',2,'10:00','11:00')"];
        yield 'créneau fixe sans jour' => ["UPDATE slots SET weekday = NULL"];
        yield 'à rattraper sans annulation' => ["UPDATE sessions SET to_make_up = 1"];
        yield 'motif sans annulation' => ["UPDATE sessions SET cancel_reason = 'x'"];
        yield 'séance qui se rattrape elle-même' => ["UPDATE sessions SET makes_up_session_id = 's1'"];
        yield 'une seule saison active' => ["INSERT INTO seasons VALUES ('n2','2027-2028','2027-07-01','2028-06-30','active')"];
        yield 'une présence par inscription et session' => ["INSERT INTO attendances VALUES ('ax','s1','e1','absent',NULL,'t',NULL)"];
        yield 'rôle connu' => ["INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES ('act1','p1','chef','n1')"];
        yield 'external_id unique' => ["INSERT INTO people (id,external_id,first_name,last_name,created_at) VALUES ('px','P1','a','b','t')"];
        yield 'e-mail unique sans tenir compte de la casse' => ["INSERT INTO people (id,first_name,last_name,email,created_at) VALUES ('px','a','b','ADA@x.org','t')"];
        yield 'jour de la semaine' => ["INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sx','act1','n1','approved',8,'18:30','19:30')"];
        yield 'format de l\'heure de début' => ["INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sx','act1','n1','approved',2,'6h30','19:30')"];
        yield 'format de l\'heure de fin' => ["INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sx','act1','n1','approved',2,'18:30','19h30')"];
        yield 'fin après le début' => ["INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sx','act1','n1','approved',2,'18:30','18:30')"];
        yield 'fin avant le début' => ["INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sx','act1','n1','approved',2,'19:10','18:00')"];
        yield 'heure de fin obligatoire' => ["INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time) VALUES ('sx','act1','n1','approved',2,'18:30')"];
        yield 'une inscription par créneau et personne' => ["INSERT INTO enrollments (id,slot_id,person_id) VALUES ('ex','sl1','p2')"];
        yield 'créneau existant' => ["INSERT INTO enrollments (id,slot_id,person_id) VALUES ('ex','inconnu','p1')"];
        yield 'offre unique par saison' => ["UPDATE slots SET external_offer = 'G'; INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time,external_offer) VALUES ('sx','act1','n1','approved',3,'10:00','11:00','G')"];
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

    public function testWeeklySlotHasNoScheduleAndOfferIsReusableNextSeason(): void
    {
        $this->pdo->exec("INSERT INTO seasons VALUES ('n2','2027-2028','2027-07-01','2028-06-30','preparation')");
        $this->pdo->exec("INSERT INTO activities (id,name,recurrence) VALUES ('g','Guitare','weekly')");
        $this->pdo->exec("INSERT INTO slots (id,activity_id,season_id,external_offer) VALUES
            ('w1','g','n1','Guitare'), ('w2','g','n2','Guitare')");
        $this->pdo->exec("UPDATE attendances SET status = 'cancelled', made_up_on = '2027-01-05'");
        $this->assertSame(3, (int) $this->pdo->query('SELECT COUNT(*) FROM slots')->fetchColumn());
    }

    public function testRolesAndLoginDataFollowThePerson(): void
    {
        $this->pdo->exec("INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES ('act1','p1','animateur','n1')");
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
