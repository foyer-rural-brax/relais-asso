<?php
declare(strict_types=1);

namespace RelaisAsso\Pepsup;

/**
 * Retrouve le contact Peps'up d'une personne ayant un rôle. Une famille partage souvent une adresse : l'e-mail ne
 * suffit alors pas, le nom doit concorder. Dans le doute, aucun contact (décision 0015).
 */
final class PersonMatcher
{
    /**
     * @param list<array{pepsupId:string, firstName:string, lastName:string, email:string}> $contacts
     * @return array{pepsupId:string, firstName:string, lastName:string, email:string}|null
     */
    public static function match(array $contacts, string $email, string $firstName, string $lastName): ?array
    {
        $same = static fn(string $a, string $b): bool => mb_strtolower(trim($a)) === mb_strtolower(trim($b));
        $found = array_values(array_filter($contacts, static fn(array $c): bool => $same($c['email'], $email)));
        if (count($found) > 1) {
            $found = array_values(array_filter($found,
                static fn(array $c): bool => $same($c['firstName'], $firstName) && $same($c['lastName'], $lastName)));
        }
        return count($found) === 1 ? $found[0] : null;
    }
}
