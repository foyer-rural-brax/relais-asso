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

    public function testEachPersonSeesAndRevokesOnlyTheirDevices(): void
    {
        [$kernel] = $this->apiKernel();
        $pdo = (new \ReflectionProperty($kernel, 'pdo'))->getValue($kernel);
        $later = gmdate('c', time() + 3600);
        $hash = static fn(string $t): string => hash_hmac('sha256', $t, 's');
        $pdo->exec("INSERT INTO people (id,email,first_name,last_name,is_admin,created_at) VALUES ('ad','z@x.org','Z','Z',1,'2026-01-01')");
        $add = $pdo->prepare("INSERT INTO devices (id,person_id,token_hash,label,created_at,last_seen_at,expires_at) VALUES (?,?,?,'UA','2026-01-01','2026-01-01',?)");
        foreach ([[1, 'u1', 'phone'], [2, 'u1', 'tablet'], [3, 'ad', 'admin'], [4, 'ad', 'admin2']] as [$id, $who, $token]) {
            $add->execute([$id, $who, $hash($token), $later]);
        }
        $call = static fn(string $method, string $path, string $token, array $json = []) =>
            $kernel->handle(new Request($method, $path, $json, ['ra_device' => $token]));

        $mine = $call('GET', '/api/devices', 'phone')->body;
        $this->assertSame([1 => true, 2 => false], array_column($mine, 'current', 'id'));
        $this->assertSame(404, $call('POST', '/api/devices/revoke', 'phone', ['id' => 3])->status);
        $this->assertSame(204, $call('POST', '/api/devices/revoke', 'phone', ['id' => 2])->status);
        $this->assertSame(401, $call('GET', '/api/me', 'tablet')->status);
        $this->assertSame(204, $call('POST', '/api/devices/revoke', 'admin', ['id' => 1])->status);
        $this->assertSame(401, $call('GET', '/api/me', 'phone')->status);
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

    private function holidays(bool|null|string $slotValue = true, string $slotId = 'sl1'): array
    {
        return ['activityId' => 'act1', 'runsSchoolHolidays' => true, 'runsPublicHolidays' => false,
            'slots' => [['id' => $slotId, 'runsSchoolHolidays' => null, 'runsPublicHolidays' => $slotValue]]];
    }

    /** @return list<mixed> activité (vacances, fériés) puis créneau (vacances, fériés) */
    private function stored(\PDO $pdo): array
    {
        return $pdo->query("SELECT a.runs_school_holidays, a.runs_public_holidays, s.runs_school_holidays, s.runs_public_holidays
            FROM activities a JOIN slots s ON s.activity_id = a.id WHERE s.id = 'sl1'")->fetch(\PDO::FETCH_NUM);
    }

    public function testHolidaySettingsAreReservedToAnimatorsReferentsAndAdmins(): void
    {
        foreach (['animateur' => 204, 'referent' => 204, 'correspondant' => 403, 'admin' => 204] as $role => $status) {
            [$kernel, $auth] = $this->apiKernel();
            $pdo = (new \ReflectionProperty($kernel, 'pdo'))->getValue($kernel);
            if ($role === 'admin') {
                $pdo->exec("DELETE FROM activity_roles; UPDATE people SET is_admin = 1");
            } else {
                $pdo->exec("UPDATE activity_roles SET role = '$role'");
            }
            [, $token] = $auth->createApiKey('u1', 'agent', 'write', null);

            $res = $kernel->handle($this->bearer('POST', '/api/activities/holidays', $token, $this->holidays()));
            $this->assertSame($status, $res->status, $role);
            $this->assertSame($status === 204 ? [1, 0, null, 1] : [0, 0, null, null], $this->stored($pdo), $role);
        }
    }

    public function testInvalidHolidaySettingsChangeNothing(): void
    {
        [$kernel, $auth] = $this->apiKernel();
        $pdo = (new \ReflectionProperty($kernel, 'pdo'))->getValue($kernel);
        $pdo->exec("INSERT INTO activities (id,name) VALUES ('act2','Théâtre');
            INSERT INTO slots (id,activity_id,season_id,status,weekday,start_time,end_time) VALUES ('sl2','act2','n1','approved',3,'17:00','18:00')");
        [, $token] = $auth->createApiKey('u1', 'agent', 'write', null);
        $post = fn(array $body): int => $kernel->handle($this->bearer('POST', '/api/activities/holidays', $token, $body))->status;

        $this->assertSame(400, $post($this->holidays(slotId: 'sl2')));
        $this->assertSame(400, $post($this->holidays('oui')));
        $this->assertSame(400, $post(['runsPublicHolidays' => null] + $this->holidays()));
        $this->assertSame(403, $post(['activityId' => 'act2'] + $this->holidays()));
        $this->assertSame([0, 0, null, null], $this->stored($pdo));
    }

    public function testDemoAccountsAreListedOnlyOnADemoInstance(): void
    {
        [, $auth] = $this->apiKernel();
        $pdo = Db::connect(':memory:');
        (new Migrator($pdo, __DIR__ . '/../migrations'))->run();
        // Une vraie personne à la même adresse qu'un compte fictif n'est jamais listée.
        $pdo->exec("INSERT INTO people (id,external_id,first_name,last_name,email,created_at) VALUES
            ('a','demo-1','A','A','demo@example.org','2026-01-01'),
            ('b','42','B','B','unique@example.org','2026-01-01')");
        $emails = fn(bool $demo): array => array_column((new Kernel($auth, new SyncService($pdo), $pdo, demoAccounts: $demo))
            ->handle(new Request('GET', '/api/demo-accounts'))->body, 'email');

        $this->assertSame([], $emails(false));
        $this->assertSame(['demo@example.org'], $emails(true));
    }

    public function testDemoCodeOpensDemoAccountsOnly(): void
    {
        $pdo = Db::connect(':memory:');
        (new Migrator($pdo, __DIR__ . '/../migrations'))->run();
        $pdo->exec("INSERT INTO people (id,external_id,first_name,last_name,email,is_admin,created_at) VALUES
            ('a','demo-1','A','A','demo@example.org',1,'2026-01-01'),
            ('b','42','B','B','b@example.org',1,'2026-01-01')");
        $mailer = new class implements Mailer {
            public function send(string $to, string $subject, string $body): void {}
        };
        $auth = new AuthService($pdo, $mailer, 's', demoCode: '000042');
        $auth->requestCode('demo@example.org', '1.1.1.1');
        $auth->requestCode('b@example.org', '1.1.1.1');

        $this->assertNull($auth->verifyCode('b@example.org', '000042', 'UA'));
        $this->assertNotNull($auth->verifyCode('demo@example.org', '000042', 'UA'));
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
