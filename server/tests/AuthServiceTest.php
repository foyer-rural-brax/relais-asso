<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use RelaisAsso\Auth\{AuthService, Mailer};
use RelaisAsso\{Db, Migrator};

final class AuthServiceTest extends TestCase
{
    private PDO $pdo;
    private object $mail;
    private int $t = 1_800_000_000;

    protected function setUp(): void
    {
        $this->pdo = Db::connect(':memory:');
        (new Migrator($this->pdo, __DIR__ . '/../migrations'))->run();
        $this->pdo->exec("
          INSERT INTO people (id,email,first_name,last_name,is_admin,created_at) VALUES
            ('u1','anim@example.org','Ada','Lovelace',0,'2026-01-01'),
            ('uin','inscrit@example.org','Léa','Martin',0,'2026-01-01'),
            ('uad','admin@example.org','Root','Admin',1,'2026-01-01');
          INSERT INTO seasons VALUES ('n1','2026-2027','2026-07-01','2027-06-30','active');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga');
          INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sl1','act1','n1','approved',2,'18:30','19:30');
          INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES ('act1','u1','animateur','n1');
          INSERT INTO enrollments (id,slot_id,person_id) VALUES ('e1','sl1','uin');
        ");
        $this->mail = new class implements Mailer {
            /** @var list<string> */
            public array $sent = [];
            public function send(string $to, string $subject, string $body): void { $this->sent[] = $body; }
        };
    }

    private function service(): AuthService
    {
        return new AuthService($this->pdo, $this->mail, 'secret', 90, fn(): int => $this->t);
    }

    private function lastCode(): string
    {
        preg_match('/: (\d{6})/', end($this->mail->sent), $m);
        return $m[1];
    }

    public function testFullLoginFlow(): void
    {
        $s = $this->service();
        $s->requestCode('Anim@Example.org', '1.1.1.1');
        [$profile, $token] = $s->verifyCode('anim@example.org', $this->lastCode(), 'UA');
        $this->assertSame(['id' => 'u1', 'name' => 'Ada Lovelace', 'firstName' => 'Ada', 'isAdmin' => false, 'roles' => [['activityId' => 'act1', 'role' => 'animateur']]], $profile);
        $this->assertSame($profile, $s->authenticate($token));
        $s->revoke($token);
        $this->assertNull($s->authenticate($token));
    }

    public function testEnrolledPersonWithoutRoleCannotLogIn(): void
    {
        $this->service()->requestCode('inscrit@example.org', '1.1.1.1');
        $this->assertCount(0, $this->mail->sent, "un simple inscrit n'a pas de compte");
    }

    public function testAdminCanLogInWithoutAnyActivityRole(): void
    {
        $s = $this->service();
        $s->requestCode('admin@example.org', '1.1.1.1');
        [$profile] = $s->verifyCode('admin@example.org', $this->lastCode(), 'UA');
        $this->assertTrue($profile['isAdmin']);
        $this->assertSame([], $profile['roles']);
    }

    public function testProfileListsRolesPerActivity(): void
    {
        $this->pdo->exec("INSERT INTO activities (id,name) VALUES ('act2','Théâtre'); INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES ('act2','u1','correspondant','n1'), ('act1','u1','referent','n1')");
        $s = $this->service();
        $profile = $s->authenticate($this->deviceTokenFor('anim@example.org', $s));
        $this->assertFalse($profile['isAdmin']);
        $this->assertSame(
            [['activityId' => 'act1', 'role' => 'animateur'], ['activityId' => 'act1', 'role' => 'referent'], ['activityId' => 'act2', 'role' => 'correspondant']],
            $profile['roles'],
        );
    }

    public function testLosingAllRolesCutsAccessOfExistingDevices(): void
    {
        $s = $this->service();
        $token = $this->deviceTokenFor('anim@example.org', $s);
        $this->assertNotNull($s->authenticate($token));
        $this->pdo->exec('DELETE FROM activity_roles');
        $this->assertNull($s->authenticate($token));
    }

    private function deviceTokenFor(string $email, AuthService $s): string
    {
        $s->requestCode($email, '9.9.9.' . random_int(1, 250));
        return $s->verifyCode($email, $this->lastCode(), 'UA')[1];
    }

    public function testUnknownEmailSendsNothing(): void
    {
        $this->service()->requestCode('inconnu@example.org', '1.1.1.1');
        $this->assertCount(0, $this->mail->sent);
    }

    public function testWrongCodeIsRejectedAndLocksAfterFiveAttempts(): void
    {
        $s = $this->service();
        $s->requestCode('anim@example.org', '1.1.1.1');
        $good = $this->lastCode();
        for ($i = 0; $i < 5; $i++) {
            $this->assertNull($s->verifyCode('anim@example.org', '000000' === $good ? '111111' : '000000', 'UA'));
        }
        $this->assertNull($s->verifyCode('anim@example.org', $good, 'UA'), 'le bon code est refusé après 5 échecs');
    }

    public function testCodeExpiresAndIsSingleUse(): void
    {
        $s = $this->service();
        $s->requestCode('anim@example.org', '1.1.1.1');
        $code = $this->lastCode();
        $this->t += AuthService::CODE_TTL_SECONDS + 1;
        $this->assertNull($s->verifyCode('anim@example.org', $code, 'UA'));

        $s->requestCode('anim@example.org', '1.1.1.1');
        $code = $this->lastCode();
        $this->assertNotNull($s->verifyCode('anim@example.org', $code, 'UA'));
        $this->assertNull($s->verifyCode('anim@example.org', $code, 'UA'));
    }

    public function testRequestsAreThrottledPerEmail(): void
    {
        $s = $this->service();
        for ($i = 0; $i < 10; $i++) {
            $s->requestCode('anim@example.org', '1.1.1.' . $i);
        }
        $this->assertCount(AuthService::MAX_REQUESTS_PER_HOUR_EMAIL, $this->mail->sent);
    }

    public function testDeviceExpires(): void
    {
        $s = $this->service();
        $s->requestCode('anim@example.org', '1.1.1.1');
        [, $token] = $s->verifyCode('anim@example.org', $this->lastCode(), 'UA');
        $this->t += 91 * 86400;
        $this->assertNull($s->authenticate($token));
    }
}
