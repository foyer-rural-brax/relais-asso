<?php
declare(strict_types=1);

namespace RelaisAsso\Http;

final class Response
{
    /** @param list<string> $cookies lignes Set-Cookie complètes */
    public function __construct(
        public readonly int $status = 200,
        public readonly mixed $body = null,
        public readonly array $cookies = [],
    ) {}

    public static function json(mixed $body, int $status = 200): self
    {
        return new self($status, $body);
    }

    public static function error(int $status, string $message): self
    {
        return new self($status, ['error' => $message]);
    }

    public function withCookie(string $line): self
    {
        return new self($this->status, $this->body, [...$this->cookies, $line]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        foreach ($this->cookies as $c) {
            header('Set-Cookie: ' . $c, false);
        }
        if ($this->body !== null) {
            echo json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }
}
