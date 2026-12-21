<?php
declare(strict_types=1);

namespace RelaisAsso;

/** Configuration lue depuis l'environnement, avec repli sur le fichier .env (jamais committé). */
final class Config
{
    /** @param array<string,string> $values */
    public function __construct(private array $values) {}

    public static function load(string $root): self
    {
        $values = [];
        $file = $root . '/.env';
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                if ($line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $values[trim($k)] = trim($v);
            }
        }
        foreach ($values as $k => $_) {
            $env = getenv($k);
            if ($env !== false) {
                $values[$k] = $env;
            }
        }
        return new self($values);
    }

    public function get(string $key, string $default = ''): string
    {
        return $this->values[$key] ?? (getenv($key) !== false ? (string) getenv($key) : $default);
    }

    /** Chemin configuré : absolu tel quel, relatif à la racine du serveur sinon. */
    public function path(string $root, string $key, string $default): string
    {
        $p = $this->get($key, $default);
        return preg_match('#^(/|[A-Za-z]:[\\\\/])#', $p) === 1 ? $p : $root . '/' . $p;
    }

    public function int(string $key, int $default): int
    {
        $v = $this->get($key);
        return $v === '' ? $default : (int) $v;
    }
}
