<?php
declare(strict_types=1);

namespace RelaisAsso;

use PDO;
use RelaisAsso\Auth\AuthService;
use RelaisAsso\Http\Request;
use RelaisAsso\Http\Response;
use RelaisAsso\Sync\SyncService;

/** Routage de l'API (préfixe /api). Volontairement simple : une table de routes, pas de framework. */
final class Kernel
{
    public const COOKIE = 'ra_device';

    public function __construct(
        private AuthService $auth,
        private SyncService $sync,
        private PDO $pdo,
        private bool $secureCookie = true,
        private int $deviceTtlDays = 90,
    ) {}

    public function handle(Request $r): Response
    {
        $path = preg_replace('#^/api#', '', $r->path) ?: '/';
        $token = $r->cookies[self::COOKIE] ?? '';

        try {
            switch ($r->method . ' ' . $path) {
                case 'GET /health':
                    return Response::json(['ok' => true]);

                case 'POST /auth/request':
                    $this->auth->requestCode($r->str('email'), $r->ip);
                    return new Response(204);

                case 'POST /auth/verify':
                    $res = $this->auth->verifyCode($r->str('email'), $r->str('code'), $r->userAgent);
                    if ($res === null) {
                        return Response::error(401, 'Code invalide ou expiré');
                    }
                    return Response::json($res[0])->withCookie($this->cookieLine($res[1], $this->deviceTtlDays * 86400));

                case 'POST /auth/logout':
                    $this->auth->revoke($token);
                    return (new Response(204))->withCookie($this->cookieLine('', 0));
            }

            $user = $this->auth->authenticate($token);
            if ($user === null) {
                return Response::error(401, 'Non authentifié');
            }
            return match ($r->method . ' ' . $path) {
                'GET /me' => Response::json($user),
                'GET /sync/pull' => Response::json($this->sync->pull($user)),
                'POST /sync/push' => Response::json($this->sync->push($user, is_array($r->json['items'] ?? null) ? $r->json['items'] : [])),
                default => Response::error(404, 'Route inconnue'),
            };
        } catch (\Throwable $e) {
            error_log($e::class . ': ' . $e->getMessage());
            return Response::error(500, 'Erreur interne');
        }
    }

    private function cookieLine(string $value, int $maxAge): string
    {
        return self::COOKIE . '=' . $value . '; Path=/; Max-Age=' . $maxAge . '; HttpOnly; SameSite=Strict'
            . ($this->secureCookie ? '; Secure' : '');
    }
}
