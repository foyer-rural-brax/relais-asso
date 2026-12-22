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

    private function apiKernel(): array
    {
        $pdo = Db::connect(':memory:');
        (new Migrator($pdo, __DIR__ . '/../migrations'))->run();
        $pdo->exec("
          INSERT INTO people (id,email,first_name,last_name,is_admin,created_at) VALUES ('u1','a@example.org','Ada','L',0,'2026-01-01');
          INSERT INTO seasons VALUES ('n1','2026-2027','2026-07-01','2027-06-30','active');
          INSERT INTO activities (id,name) VALUES ('act1','Yoga');
          INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sl1','act1','n1','approved',2,'18:30','19:30');
          INSERT INTO activity_roles (activity_id,person_id,role,season_id) VALUES ('act1','u1','animateur','n1');
        ");
        $mailer = new class implements Mailer { public function send(string $to, string $subject, string $body): void {} };
        $auth = new AuthService($pdo, $mailer, 's');
        return [new Kernel($auth, new SyncService($pdo), $pdo), $auth];
    }

    private function bearer(string $method, string $path, string $token, array $json = []): Request
    {
        return new Request($method, $path, $json, authorization: 'Bearer ' . $token);
    }

    public function testApiKeyAuthenticatesAsItsPerson(): void
    {
        [$kernel, $auth] = $this->apiKernel();
        [, $token] = $auth->createApiKey('u1', 'agent', 'write', 30);

        $me = $kernel->handle($this->bearer('GET', '/api/me', $token));
        $this->assertSame(200, $me->status);
        $this->assertSame('u1', $me->body['id']);
        $push = $kernel->handle($this->bearer('POST', '/api/sync/push', $token, ['items' => [
            ['id' => 'i1', 'type' => 'session.upsert', 'payload' => ['id' => 's1', 'slotId' => 'sl1', 'date' => '2026-12-21']],
        ]]));
        $this->assertSame(1, $push->body['applied']);
    }

    public function testReadOnlyKeyCannotWrite(): void
    {
        [$kernel, $auth] = $this->apiKernel();
        [, $token] = $auth->createApiKey('u1', 'lecture', 'read', null);

        $this->assertSame(200, $kernel->handle($this->bearer('GET', '/api/sync/pull', $token))->status);
        $this->assertSame(403, $kernel->handle($this->bearer('POST', '/api/sync/push', $token, ['items' => []]))->status);
    }

    public function testInvalidRevokedOrExpiredKeysAreRefused(): void
    {
        [$kernel, $auth] = $this->apiKernel();
        [$id, $token] = $auth->createApiKey('u1', 'agent', 'write', 30);
        [, $expired] = $auth->createApiKey('u1', 'périmée', 'write', 0);

        $this->assertSame(401, $kernel->handle($this->bearer('GET', '/api/me', 'ra_' . str_repeat('0', 64)))->status);
        $this->assertSame(401, $kernel->handle($this->bearer('GET', '/api/me', $expired))->status);
        $this->assertTrue($auth->revokeApiKey($id));
        $this->assertSame(401, $kernel->handle($this->bearer('GET', '/api/me', $token))->status);
    }

    public function testApiKeyStopsWorkingWhenPersonLosesAccess(): void
    {
        [$kernel, $auth] = $this->apiKernel();
        [, $token] = $auth->createApiKey('u1', 'agent', 'write', null);
        $pdo = (new \ReflectionProperty($kernel, 'pdo'))->getValue($kernel);
        $pdo->exec('DELETE FROM activity_roles');

        $this->assertSame(401, $kernel->handle($this->bearer('GET', '/api/me', $token))->status);
    }

    public function testApiKeyIsStoredHashed(): void
    {
        [$kernel, $auth] = $this->apiKernel();
        [, $token] = $auth->createApiKey('u1', 'agent', 'read', null);
        $pdo = (new \ReflectionProperty($kernel, 'pdo'))->getValue($kernel);

        $this->assertStringNotContainsString($token, json_encode($pdo->query('SELECT * FROM api_keys')->fetchAll()));
    }

    public function testOpenApiDescribesEveryRoute(): void
    {
        [$kernel] = $this->apiKernel();
        $res = $kernel->handle(new Request('GET', '/api/openapi.json'));
        $spec = $res->body;

        $this->assertSame(200, $res->status);
        $this->assertSame('3.1.0', $spec['openapi']);
        foreach ($kernel->routes() as $route) {
            $op = $spec['paths'][$route->path][strtolower($route->method)] ?? null;
            $this->assertNotNull($op, "{$route->method} {$route->path} absente de la spec");
            $this->assertSame($route->public, ($op['security'] ?? null) === []);
        }
        // Tout $ref pointe vers un composant existant.
        preg_match_all('/"\$ref":"#\/components\/(\w+)\/(\w+)"/', json_encode($spec, JSON_UNESCAPED_SLASHES), $m, PREG_SET_ORDER);
        $this->assertNotEmpty($m);
        foreach ($m as [, $kind, $name]) {
            $this->assertArrayHasKey($name, $spec['components'][$kind]);
        }
        $this->assertSame(200, $kernel->handle(new Request('GET', '/api/docs'))->status);
    }
}
