<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

use PHPUnit\Framework\TestCase;
use RelaisAsso\Pepsup\{ContactMapper, PepsupClient, PersonMatcher};

final class PepsupTest extends TestCase
{
    public function testMapperKeepsOnlyMinimalFields(): void
    {
        $c = ContactMapper::map([
            'membreId' => 42, 'firstname' => 'Léa', 'lastname' => 'Martin', 'email' => 'Lea@X.org',
            'dateOfBirth' => '2015-01-01', 'allergy' => 'arachides', 'address' => '1 rue X',
        ]);
        $this->assertSame(['pepsupId' => '42', 'firstName' => 'Léa', 'lastName' => 'Martin', 'email' => 'lea@x.org'], $c);
    }

    public function testSharedEmailNeedsMatchingName(): void
    {
        $c = static fn(string $id, string $first, string $email): array =>
            ['pepsupId' => $id, 'firstName' => $first, 'lastName' => 'Martin', 'email' => $email];
        $all = [$c('1', 'Marie', 'famille@x.org'), $c('2', 'Léa', 'famille@x.org'), $c('3', 'Paul', 'paul@x.org')];

        $this->assertSame('1', PersonMatcher::match($all, 'Famille@x.org', 'marie', 'MARTIN')['pepsupId']);
        $this->assertNull(PersonMatcher::match($all, 'famille@x.org', 'Camille', 'Martin'));
        // Adresse personnelle : le nom suit Peps'up.
        $this->assertSame('3', PersonMatcher::match($all, 'paul@x.org', 'Popaul', 'M.')['pepsupId']);
        $this->assertNull(PersonMatcher::match($all, 'inconnu@x.org', 'Marie', 'Martin'));
    }

    public function testClientSendsKeyHeaders(): void
    {
        $seen = [];
        $client = new PepsupClient('K', 'S', 'https://api.test', function (string $url, array $h) use (&$seen): string {
            $seen = [$url, $h];
            return '[{"membreId":1,"lastname":"A"}]';
        });
        $this->assertCount(1, $client->contacts());
        $this->assertSame('https://api.test/api/v1/contacts', $seen[0]);
        $this->assertContains('X-API-KEY: K', $seen[1]);
        $this->assertContains('X-API-SECRET: S', $seen[1]);
    }
}
