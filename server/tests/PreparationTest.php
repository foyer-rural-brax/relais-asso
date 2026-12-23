<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\Season\{Preparation, Refused, SeasonService};
use RelaisAsso\{Db, Migrator};

final class PreparationTest extends TestCase
{
    private PDO $pdo;
    private Preparation $prep;

    protected function setUp(): void
    {
        $this->pdo = Db::connect(':memory:');
        (new Migrator($this->pdo, __DIR__ . '/../migrations'))->run();
        // an : animateur, co : correspondant du yoga ; autre : animateur du théâtre ; ad : administrateur.
        $this->pdo->exec("
          INSERT INTO people (id,email,first_name,last_name,is_admin,created_at) VALUES
            ('an','a@x.org','A','N',0,'2026-01-01'), ('co','c@x.org','C','O',0,'2026-01-01'),
            ('autre','t@x.org','T','H',0,'2026-01-01'), ('ad',NULL,'A','D',1,'2026-01-01');
          INSERT INTO seasons VALUES ('n1','2026-2027','2026-07-01','2027-06-30','active');
          INSERT INTO activities (id,name) VALUES ('yoga','Yoga'), ('th','Théâtre');
          INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time,external_offer) VALUES
            ('sl1','yoga','n1','approved',2,'18:30','19:30','Offre');
          INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES
            ('yoga','an','animateur','n1'), ('yoga','co','correspondant','n1'), ('th','autre','animateur','n1');
        ");
        (new SeasonService($this->pdo))->open(['id' => 'ad'], ['label' => '2027-2028', 'startsOn' => '2027-07-01', 'endsOn' => '2028-06-30']);
        $this->prep = new Preparation($this->pdo);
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

    /** @return array<string,mixed> */
    private function yoga(string $who = 'an'): array
    {
        return array_column($this->prep->activities(['id' => $who]), null, 'id')['yoga'];
    }

    private function current(): string
    {
        return json_encode($this->pdo->query("SELECT * FROM slots WHERE season_id = 'n1'")->fetchAll()) ?: '';
    }

    private const SLOT = ['activityId' => 'yoga', 'weekday' => 3, 'startTime' => '18:00', 'endTime' => '19:00', 'label' => ''];

    public function testCopyIsAProposalMadeOnceAndKeepsTheCurrentSeason(): void
    {
        $before = $this->current();
        $this->prep->copy(['id' => 'an'], 'sl1');
        $this->prep->copy(['id' => 'co'], 'sl1');
        $yoga = $this->yoga();
        $this->assertTrue($yoga['current'][0]['kept']);
        $this->assertSame(['proposed'], array_column($yoga['next'], 'status'));
        $this->prep->save(['id' => 'an'], ['id' => $yoga['next'][0]['id']] + self::SLOT);
        $this->assertTrue($this->yoga()['current'][0]['kept'], 'modifié, il reste la copie');
        $this->assertSame($before, $this->current());
    }

    public function testAnIdenticalProposalCountsAsKept(): void
    {
        $this->prep->save(['id' => 'an'], ['weekday' => 2, 'startTime' => '18:30', 'endTime' => '19:30'] + self::SLOT);
        $this->assertTrue($this->yoga()['current'][0]['kept']);
    }

    public function testCorrespondentDecidesAndAChangeAsksAgain(): void
    {
        $this->prep->save(['id' => 'an'], self::SLOT);
        $id = $this->yoga()['next'][0]['id'];
        $this->assertSame(403, $this->refused(fn() => $this->prep->review(['id' => 'an'], ['id' => $id, 'approved' => true])));
        $this->assertSame(400, $this->refused(fn() => $this->prep->review(['id' => 'co'], ['id' => $id, 'approved' => false])));
        $this->prep->review(['id' => 'co'], ['id' => $id, 'approved' => false, 'comment' => 'Salle prise']);
        $this->assertSame(['rejected', 'Salle prise', 'C O'], array_values(array_intersect_key($this->yoga()['next'][0],
            array_flip(['status', 'comment', 'reviewedBy']))));
        $this->prep->review(['id' => 'co'], ['id' => $id, 'approved' => true]);
        $this->prep->save(['id' => 'an'], ['id' => $id] + self::SLOT);
        $this->assertSame('approved', $this->yoga()['next'][0]['status'], 'sans changement, la validation tient');
        $this->prep->save(['id' => 'an'], ['id' => $id, 'endTime' => '19:30'] + self::SLOT);
        $this->assertSame(['proposed', ''], [$this->yoga()['next'][0]['status'], $this->yoga()['next'][0]['comment']]);
        $this->prep->delete(['id' => 'an'], $id);
        $this->assertSame([], $this->yoga()['next']);
    }

    public function testEachTeamOnlyTouchesItsActivities(): void
    {
        $this->assertSame(['yoga'], array_column($this->prep->activities(['id' => 'an']), 'id'));
        $this->assertSame(['th', 'yoga'], array_column($this->prep->activities(['id' => 'ad']), 'id'));
        $this->assertSame(403, $this->refused(fn() => $this->prep->copy(['id' => 'autre'], 'sl1')));
        $this->assertSame(403, $this->refused(fn() => $this->prep->save(['id' => 'autre'], self::SLOT)));
        $this->assertSame(404, $this->refused(fn() => $this->prep->delete(['id' => 'an'], 'sl1')), 'la saison en cours ne se touche pas');
        $this->assertSame(400, $this->refused(fn() => $this->prep->save(['id' => 'an'], ['endTime' => '17:00'] + self::SLOT)));
    }

    public function testOnlyAnAdministratorCreatesAnActivityWithItsTeam(): void
    {
        $new = ['name' => 'Chorale', 'recurrence' => 'fixed',
            'team' => [['personId' => 'autre', 'role' => 'animateur'], ['personId' => 'co', 'role' => 'correspondant']]];
        $this->assertSame(403, $this->refused(fn() => $this->prep->createActivity(['id' => 'an'], $new)));
        $this->assertSame(403, $this->refused(fn() => $this->prep->people(['id' => 'an'])));
        $this->assertSame(400, $this->refused(fn() => $this->prep->createActivity(['id' => 'ad'], ['team' => [$new['team'][0]]] + $new)));
        $this->assertSame(409, $this->refused(fn() => $this->prep->createActivity(['id' => 'ad'], ['name' => 'yoga'] + $new)));
        $id = $this->prep->createActivity(['id' => 'ad'], $new);
        $this->assertContains($id, array_column($this->prep->activities(['id' => 'autre']), 'id'));
        $this->prep->save(['id' => 'autre'], ['activityId' => $id] + self::SLOT);
    }
}
