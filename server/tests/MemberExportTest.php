<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\Export\MemberExport;
use RelaisAsso\{Db, Migrator};

final class MemberExportTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = Db::connect(':memory:');
        (new Migrator($this->pdo, __DIR__ . '/../migrations'))->run();
        $this->pdo->exec("
          INSERT INTO people (id,email,phone,first_name,last_name,created_at) VALUES
            ('an','a@x.org',NULL,'A','A','2026-01-01'), ('co','c@x.org',NULL,'C','C','2026-01-01'),
            ('par','m@x.org','06 39 98 00 01','Marie','Martin','2026-01-01'),
            ('tom','=cmd@x.org','+33 6 39 98 00 02','Tom','Durand','2026-01-01'),
            ('old',NULL,NULL,'Ancien','Parti','2026-01-01');
          INSERT INTO people (id,first_name,last_name,contact_id,created_at) VALUES ('lea','Léa','Martin','par','2026-01-01');
          INSERT INTO seasons VALUES ('n1','2026-2027','2026-07-01','2027-06-30','active');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga');
          INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time,label) VALUES
            ('sl1','act1','n1','approved',2,'18:30','19:30',''), ('sl1b','act1','n1','approved',4,'10:00','11:00','Confirmés');
          INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES
            ('act1','an','referent','n1'), ('act1','co','correspondant','n1');
          INSERT INTO enrollments (id,slot_id,person_id,left_at) VALUES
            ('e1','sl1','lea',NULL), ('e2','sl1b','lea',NULL), ('e3','sl1','tom',NULL), ('e4','sl1','old','2026-10-01');
        ");
    }

    public function testListsCurrentMembersOnceWithTheirContact(): void
    {
        $this->assertSame(
            "\u{FEFF}\"Nom\";\"Prénom\";\"E-mail\";\"Téléphone\";\"Personne à contacter\";\"Créneaux\"\r\n"
            . "\"Durand\";\"Tom\";\"'=cmd@x.org\";\"+33 6 39 98 00 02\";\"\";\"Mardi 18:30\"\r\n"
            . "\"Martin\";\"Léa\";\"m@x.org\";\"06 39 98 00 01\";\"Marie Martin\";\"Mardi 18:30, Jeudi 10:00 Confirmés\"\r\n",
            (new MemberExport($this->pdo))->csv('act1'),
        );
    }

    public function testOnlyTheTeamThatTakesTheCallMayExport(): void
    {
        $export = new MemberExport($this->pdo);
        $this->assertTrue($export->canExport('an', 'act1'));
        $this->assertFalse($export->canExport('co', 'act1'), 'correspondant');
        $this->assertFalse($export->canExport('tom', 'act1'), 'simple inscrit');
        $this->assertFalse($export->canExport('an', 'autre'));
    }
}
