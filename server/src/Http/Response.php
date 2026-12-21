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
        public readonly string $contentType = 'application/json; charset=utf-8',
    ) {}

    public static function json(mixed $body, int $status = 200): self
    {
        return new self($status, $body);
    }

    public static function error(int $status, string $message): self
    {
        return new self($status, ['error' => $message]);
    }

    public static function html(string $body): self
    {
        return new self(200, $body, [], 'text/html; charset=utf-8');
    }

    public function withCookie(string $line): self
    {
        return new self($this->status, $this->body, [...$this->cookies, $line], $this->contentType);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: ' . $this->contentType);
        header('Cache-Control: no-store');
        foreach ($this->cookies as $c) {
            header('Set-Cookie: ' . $c, false);
        }
        if (is_string($this->body) && !str_starts_with($this->contentType, 'application/json')) {
            echo $this->body;
        } elseif ($this->body !== null) {
            echo json_encode($this->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }
}
