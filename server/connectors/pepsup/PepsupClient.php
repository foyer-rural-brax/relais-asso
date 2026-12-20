<?php
declare(strict_types=1);

namespace RelaisAsso\Pepsup;

/**
 * Client minimal de l'API Peps'up (lecture seule, https://api.pepsup.com, v1).
 * Authentification : en-têtes X-API-KEY / X-API-SECRET. Limite : 10 appels par minute.
 * Données très sensibles (mineurs) : ne conserver que l'identifiant, le nom et le prénom (voir ContactMapper).
 */
final class PepsupClient
{
    private float $lastCall = 0.0;

    public function __construct(
        private string $key,
        private string $secret,
        private string $baseUrl = 'https://api.pepsup.com',
        private ?\Closure $transport = null,
    ) {}

    /** @return list<array<string,mixed>> */
    public function contacts(): array
    {
        return $this->get('/api/v1/contacts');
    }

    /** @return list<array<string,mixed>> */
    private function get(string $path): array
    {
        $this->throttle();
        $headers = ['X-API-KEY: ' . $this->key, 'X-API-SECRET: ' . $this->secret, 'Accept: application/json'];
        $body = ($this->transport ?? $this->curl(...))($this->baseUrl . $path, $headers);
        $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        return is_array($data) ? $data : [];
    }

    /** 10 appels/min => un appel toutes les 6 s au maximum. */
    private function throttle(): void
    {
        $wait = 6.0 - (microtime(true) - $this->lastCall);
        if ($this->lastCall > 0 && $wait > 0 && $this->transport === null) {
            usleep((int) ($wait * 1_000_000));
        }
        $this->lastCall = microtime(true);
    }

    /** @param list<string> $headers */
    private function curl(string $url, array $headers): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($body === false || $status !== 200) {
            throw new \RuntimeException("Peps'up : HTTP $status pour $url");
        }
        return (string) $body;
    }
}
