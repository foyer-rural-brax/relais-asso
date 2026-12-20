<?php
declare(strict_types=1);

namespace RelaisAsso\Pepsup;

/** Minimisation RGPD : on ne garde de chaque contact Peps'up que id, prénom, nom, e-mail. */
final class ContactMapper
{
    /**
     * @param array<string,mixed> $contact
     * @return array{pepsupId:string, firstName:string, lastName:string, email:string}|null
     */
    public static function map(array $contact): ?array
    {
        $id = $contact['membreId'] ?? null;
        if ($id === null || ($contact['lastname'] ?? '') === '') {
            return null;
        }
        return [
            'pepsupId' => (string) $id,
            'firstName' => (string) ($contact['firstname'] ?? ''),
            'lastName' => (string) $contact['lastname'],
            'email' => strtolower((string) ($contact['email'] ?? '')),
        ];
    }
}
