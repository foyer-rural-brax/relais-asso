<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PHPUnit\Framework\TestCase;
use RelaisAsso\Auth\{AuthService, Mailer};
use RelaisAsso\Http\Request;
use RelaisAsso\Sync\SyncService;
use RelaisAsso\{Db, Kernel, Migrator};

final class KernelTest extends TestCase
{
    public function testSyncRequiresAuthentication(): void
    {
        $pdo = Db::connect(':memory:');
        (new Migrator($pdo, __DIR__ . '/../migrations'))->run();
        $mailer = new class implements Mailer { public function send(string $to, string $subject, string $body): void {} };
        $kernel = new Kernel(new AuthService($pdo, $mailer, 's'), new SyncService($pdo), $pdo);

        $this->assertSame(401, $kernel->handle(new Request('GET', '/api/sync/pull'))->status);
        $this->assertSame(200, $kernel->handle(new Request('GET', '/api/health'))->status);
        $this->assertSame(204, $kernel->handle(new Request('POST', '/api/auth/request', ['email' => 'x@y.z']))->status);
    }
}
