<?php
declare(strict_types=1);

namespace RelaisAsso\Http;

final class Request
{
    /** @param array<string,mixed> $json @param array<string,string> $cookies */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $json = [],
        public readonly array $cookies = [],
        public readonly string $ip = '0.0.0.0',
        public readonly string $userAgent = '',
        public readonly string $authorization = '',
    ) {}

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $body = file_get_contents('php://input') ?: '';
        $json = $body !== '' ? json_decode($body, true) : [];
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $path,
            is_array($json) ? $json : [],
            $_COOKIE,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            $_SERVER['HTTP_USER_AGENT'] ?? '',
            $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '',
        );
    }

    /** Jeton d'un en-tête `Authorization: Bearer ...`, ou chaîne vide. */
    public function bearer(): string
    {
        return preg_match('/^Bearer\s+(\S+)$/i', trim($this->authorization), $m) ? $m[1] : '';
    }

    public function str(string $key): string
    {
        $v = $this->json[$key] ?? '';
        return is_string($v) ? trim($v) : '';
    }
}
