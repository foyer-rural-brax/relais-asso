<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\Sync\SyncService;
use RelaisAsso\{Db, Migrator};

final class SyncServiceTest extends TestCase
{
    private PDO $pdo;
    private SyncService $sync;

    protected function setUp(): void
    {
        $this->pdo = Db::connect(':memory:');
        (new Migrator($this->pdo, __DIR__ . '/../migrations'))->run();
        // act1 (Yoga) : 2 créneaux ; act2 (Théâtre) : 1 créneau.
        // u1 animateur d'act1, ur référent d'act1, uc correspondant d'act1, u2 animateur d'act2, ua administrateur, ux sans rôle.
        $this->pdo->exec("
          INSERT INTO people (id,email,first_name,last_name,is_admin,created_at) VALUES
            ('u1','a@x.org','A','A',0,'2026-01-01'), ('u2','b@x.org','B','B',0,'2026-01-01'),
            ('ur','r@x.org','R','R',0,'2026-01-01'), ('uc','c@x.org','C','C',0,'2026-01-01'),
            ('ua','adm@x.org','Z','Z',1,'2026-01-01'), ('ux','x@x.org','X','X',0,'2026-01-01'),
            ('pl','l@x.org','Léa','Martin',0,'2026-01-01'), ('pt','t@x.org','Tom','Durand',0,'2026-01-01');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga'), ('act2','Théâtre');
          INSERT INTO slots (id,activity_id,weekday,start_time,end_time) VALUES
            ('sl1','act1',2,'18:30','19:30'), ('sl1b','act1',4,'10:00','11:00'), ('sl2','act2',3,'17:00','18:00');
          INSERT INTO activity_roles VALUES
            ('act1','u1','animateur'), ('act1','ur','referent'), ('act1','uc','correspondant'), ('act2','u2','animateur');
          INSERT INTO enrollments (id,slot_id,person_id,left_at) VALUES
            ('m1','sl1','pl',NULL), ('m1b','sl1b','pl',NULL), ('mold','sl1','pt','2026-11-01'), ('m2','sl2','pt',NULL);
        ");
        $this->sync = new SyncService($this->pdo);
    }

    private function item(string $type, array $payload): array
    {
        return ['id' => bin2hex(random_bytes(4)), 'type' => $type, 'payload' => $payload];
    }

    private function user(string $id): array
    {
        return ['id' => $id];
    }

    private function rows(string $table): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    public function testPullReturnsOnlyOwnActivities(): void
    {
        $data = $this->sync->pull($this->user('u1'));
        $this->assertSame(['Yoga'], array_column($data['activities'], 'name'));
        $slot = array_column($data['slots'], null, 'id')['sl1'];
        $this->assertSame(['startTime' => '18:30', 'endTime' => '19:30', 'weekday' => 2], ['startTime' => $slot['startTime'], 'endTime' => $slot['endTime'], 'weekday' => $slot['weekday']]);
        $this->assertEqualsCanonicalizing(['sl1', 'sl1b'], array_column($data['slots'], 'id'));
        $this->assertNotContains('m2', array_column($data['enrollments'], 'id'));
    }

    public function testPullKeepsFormerEnrolmentsWithLeftAt(): void
    {
        $members = array_column($this->sync->pull($this->user('u1'))['enrollments'], null, 'id');
        $this->assertArrayHasKey('mold', $members, 'une inscription terminée reste visible pour les anciennes sessions');
        $this->assertSame('2026-11-01', $members['mold']['leftAt']);
        $this->assertNull($members['m1']['leftAt']);
        $this->assertSame('sl1', $members['m1']['slotId']);
    }

    public function testAdminSeesEverythingAndPersonWithoutRoleSeesNothing(): void
    {
        $this->assertCount(2, $this->sync->pull($this->user('ua'))['activities']);
        $none = $this->sync->pull($this->user('ux'));
        $this->assertSame([], $none['activities']);
        $this->assertSame([], $none['enrollments']);
    }

    public function testPushIsIdempotentAndUpdatesAttendance(): void
    {
        $u = $this->user('u1');
        $batch = [
            $this->item('session.upsert', ['id' => 's1', 'slotId' => 'sl1', 'date' => '2026-12-17']),
            $this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'enrollmentId' => 'm1', 'present' => true]),
        ];
        $this->assertSame(2, $this->sync->push($u, $batch)['applied']);
        $this->sync->push($u, $batch); // rejeu après coupure réseau
        $this->assertSame(1, $this->rows('attendances'));

        $this->sync->push($u, [$this->item('attendance.upsert', ['id' => 'a2', 'sessionId' => 's1', 'enrollmentId' => 'm1', 'present' => false])]);
        $this->assertSame(0, (int) $this->pdo->query('SELECT present FROM attendances')->fetchColumn());
    }

    public function testPushRejectsOtherActivities(): void
    {
        $res = $this->sync->push($this->user('u1'), [
            $this->item('session.upsert', ['id' => 's9', 'slotId' => 'sl2', 'date' => '2026-12-17']),
        ]);
        $this->assertSame(0, $res['applied']);
        $this->assertCount(1, $res['rejected']);
    }

    public function testReferentWritesButCorrespondentIsReadOnly(): void
    {
        $session = $this->item('session.upsert', ['id' => 's1', 'slotId' => 'sl1', 'date' => '2026-12-17']);
        $this->assertSame(0, $this->sync->push($this->user('uc'), [$session])['applied'], 'le correspondant ne crée pas de session');

        $this->assertSame(1, $this->sync->push($this->user('ur'), [$session])['applied'], 'le référent crée la session');
        $attendance = $this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'enrollmentId' => 'm1', 'present' => true]);
        $this->assertSame(0, $this->sync->push($this->user('uc'), [$attendance])['applied'], 'le correspondant ne pointe pas');
        $this->assertSame(1, $this->sync->push($this->user('ur'), [$attendance])['applied']);

        $read = $this->sync->pull($this->user('uc'));
        $this->assertCount(1, $read['attendances'], 'le correspondant lit les présences de son activité');
    }

    public function testSessionNeedsAnExistingSlotAndAValidDate(): void
    {
        $u = $this->user('u1');
        foreach ([
            ['id' => 's1', 'activityId' => 'act1', 'date' => '2026-12-17'],   // le créneau est obligatoire
            ['id' => 's2', 'slotId' => 'inconnu', 'date' => '2026-12-17'],
            ['id' => 's3', 'slotId' => 'sl1', 'date' => '17/12/2026'],
        ] as $payload) {
            $this->assertSame(0, $this->sync->push($u, [$this->item('session.upsert', $payload)])['applied']);
        }
        $this->assertSame(0, $this->rows('sessions'));
    }

    public function testAttendanceMustUseAnEnrolmentOfTheSessionSlot(): void
    {
        $u = $this->user('u1');
        $this->sync->push($u, [$this->item('session.upsert', ['id' => 's1', 'slotId' => 'sl1', 'date' => '2026-12-17'])]);
        // m1b est inscrite au créneau sl1b de la même activité, pas à sl1.
        $res = $this->sync->push($u, [$this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'enrollmentId' => 'm1b', 'present' => true])]);
        $this->assertSame(0, $res['applied']);
        $this->assertSame(0, $this->rows('attendances'));
    }
}
