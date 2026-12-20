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
        $this->pdo->exec("INSERT INTO users (id,email,first_name,last_name,role,created_at) VALUES ('u1','anim@example.org','Ada','Lovelace','animateur','2026-01-01')");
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
        $this->assertSame('animateur', $profile['role']);
        $this->assertSame($profile, $s->authenticate($token));
        $s->revoke($token);
        $this->assertNull($s->authenticate($token));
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
