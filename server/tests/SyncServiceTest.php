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
        $this->pdo->exec("
          INSERT INTO users (id,email,first_name,last_name,role,created_at) VALUES
            ('u1','a@x.org','A','A','animateur','2026-01-01'), ('u2','b@x.org','B','B','animateur','2026-01-01');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga'), ('act2','Théâtre');
          INSERT INTO activity_users VALUES ('act1','u1'), ('act2','u2');
          INSERT INTO members (id,activity_id,first_name,last_name) VALUES ('m1','act1','Léa','Martin'), ('m2','act2','Tom','Durand');
        ");
        $this->sync = new SyncService($this->pdo);
    }

    private function item(string $type, array $payload): array
    {
        return ['id' => bin2hex(random_bytes(4)), 'type' => $type, 'payload' => $payload];
    }

    public function testPullReturnsOnlyOwnActivities(): void
    {
        $data = $this->sync->pull(['id' => 'u1', 'role' => 'animateur']);
        $this->assertSame(['Yoga'], array_column($data['activities'], 'name'));
        $this->assertSame(['m1'], array_column($data['members'], 'id'));
    }

    public function testPushIsIdempotentAndUpdatesAttendance(): void
    {
        $u = ['id' => 'u1', 'role' => 'animateur'];
        $batch = [
            $this->item('session.upsert', ['id' => 's1', 'activityId' => 'act1', 'date' => '2026-12-17']),
            $this->item('attendance.upsert', ['id' => 'a1', 'sessionId' => 's1', 'memberId' => 'm1', 'present' => true]),
        ];
        $this->assertSame(2, $this->sync->push($u, $batch)['applied']);
        $this->sync->push($u, $batch); // rejeu après coupure réseau
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM attendances')->fetchColumn());

        $this->sync->push($u, [$this->item('attendance.upsert', ['id' => 'a2', 'sessionId' => 's1', 'memberId' => 'm1', 'present' => false])]);
        $this->assertSame(0, (int) $this->pdo->query('SELECT present FROM attendances')->fetchColumn());
    }

    public function testPushRejectsOtherActivities(): void
    {
        $res = $this->sync->push(['id' => 'u1', 'role' => 'animateur'], [
            $this->item('session.upsert', ['id' => 's9', 'activityId' => 'act2', 'date' => '2026-12-17']),
        ]);
        $this->assertSame(0, $res['applied']);
        $this->assertCount(1, $res['rejected']);
    }
}
