<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\Season\{Refused, SeasonService};
use RelaisAsso\Sync\SyncService;
use RelaisAsso\{Db, Migrator};

final class SeasonServiceTest extends TestCase
{
    private const NEXT = ['label' => '2027-2028', 'startsOn' => '2027-07-01', 'endsOn' => '2028-06-30'];
    private PDO $pdo;
    private SeasonService $seasons;

    protected function setUp(): void
    {
        $this->pdo = Db::connect(':memory:');
        (new Migrator($this->pdo, __DIR__ . '/../migrations'))->run();
        $this->pdo->exec("
          INSERT INTO people (id,first_name,last_name,is_admin,created_at) VALUES ('ad','A','D',1,'2026-01-01'), ('u1','A','N',0,'2026-01-01');
          INSERT INTO seasons VALUES ('n1','2026-2027','2026-07-01','2027-06-30','active');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga');
          INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sl1','act1','n1','approved',2,'18:30','19:30');
          INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES ('act1','u1','animateur','n1');
        ");
        $this->seasons = new SeasonService($this->pdo);
    }

    private function refused(\Closure $action): int
    {
        try {
            $action();
        } catch (Refused $e) {
            return $e->getCode();
        }
        return 0;
    }

    private function one(string $sql): mixed
    {
        return $this->pdo->query($sql)->fetchColumn();
    }

    public function testOpeningCopiesRolesAndLeavesTheCurrentSeasonAlone(): void
    {
        $this->seasons->open(['id' => 'ad'], self::NEXT);
        $this->assertSame(2, (int) $this->one('SELECT COUNT(*) FROM activity_roles'));
        $this->assertSame(1, (int) $this->one('SELECT COUNT(*) FROM slots'), 'les créneaux ne sont pas recopiés');
        $overview = $this->seasons->overview(['id' => 'ad']);
        $this->assertSame('2026-2027', $overview['active']['label']);
        $this->assertSame(['proposed' => 0, 'approved' => 0, 'rejected' => 0], $overview['preparation']['slots']);
        $this->assertArrayNotHasKey('slots', $this->seasons->overview(['id' => 'u1'])['preparation']);
        $this->assertSame(409, $this->refused(fn() => $this->seasons->open(['id' => 'ad'], ['label' => 'autre'] + self::NEXT)));
    }

    public function testOnlyAnAdministratorOpensOrActivates(): void
    {
        $this->assertSame(403, $this->refused(fn() => $this->seasons->open(['id' => 'u1'], self::NEXT)));
        $this->assertSame(403, $this->refused(fn() => $this->seasons->activate(['id' => 'u1'])));
    }

    public function testRejectsBadDates(): void
    {
        foreach ([['endsOn' => '2027-01-01'], ['startsOn' => '2027-02-30'], ['startsOn' => '2026-01-01'], ['label' => ' ']] as $bad) {
            $this->assertSame(400, $this->refused(fn() => $this->seasons->open(['id' => 'ad'], $bad + self::NEXT)), json_encode($bad));
        }
    }

    public function testActivationNeedsAnApprovedSlotThenClosesThePreviousSeason(): void
    {
        $this->seasons->open(['id' => 'ad'], self::NEXT);
        $this->assertSame(409, $this->refused(fn() => $this->seasons->activate(['id' => 'ad'])));
        $this->pdo->exec("INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES
            ('new','act1','2027-2028','approved',3,'18:00','19:00'), ('wait','act1','2027-2028','proposed',4,'18:00','19:00')");
        $this->seasons->activate(['id' => 'ad']);
        $this->assertSame('closed', $this->one("SELECT status FROM seasons WHERE id = 'n1'"));
        $this->assertSame('active', $this->one("SELECT status FROM seasons WHERE id = '2027-2028'"));
        $slots = (new SyncService($this->pdo))->pull(['id' => 'u1'])['slots'];
        $this->assertSame(['new'], array_column($slots, 'id'), 'seuls les créneaux validés de la saison active');
        $this->assertSame(1, (int) $this->one("SELECT COUNT(*) FROM slots WHERE id = 'sl1'"), 'l’ancienne saison reste en base');
    }
}
