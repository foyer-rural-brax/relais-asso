<?php
declare(strict_types=1);

namespace RelaisAsso\Sync;

/**
 * Identifiants déterministes (UUID v5) : deux appareils hors ligne qui saisissent la même séance ou la même
 * présence produisent le même identifiant. Doit rester identique à app/src/sync/ids.ts.
 */
final class Ids
{
    private const NAMESPACE = '6f1c2a9e-3b4d-5e8f-9a0b-1c2d3e4f5a6b';

    public static function session(string $slotId, string $date): string
    {
        return self::uuid5("session|$slotId|$date");
    }

    public static function attendance(string $sessionId, string $enrollmentId): string
    {
        return self::uuid5("attendance|$sessionId|$enrollmentId");
    }

    private static function uuid5(string $name): string
    {
        $bytes = substr(sha1((string) hex2bin(str_replace('-', '', self::NAMESPACE)) . $name, true), 0, 16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x50);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
