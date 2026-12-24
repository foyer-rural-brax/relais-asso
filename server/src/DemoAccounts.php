<?php
declare(strict_types=1);

namespace RelaisAsso;

use PDO;

/**
 * Comptes fictifs de bin/seed-demo.php, listés sur la page de connexion d'une instance de démonstration
 * (DEMO_ACCOUNTS=1). Ne sort que ceux de cette liste dont la fiche est bien fictive (external_id « demo-… »).
 */
final class DemoAccounts
{
    private const DESCRIPTIONS = [
        'demo@example.org' => 'Animateur et référent de plusieurs activités, correspondant d’une seule',
        'animateur@example.org' => 'Seulement animateur, de deux activités',
        'unique@example.org' => 'Animateur d’une seule activité',
        'correspondant@example.org' => 'Seulement correspondant : suit les activités en lecture seule',
        'admin@example.org' => 'Administrateur : saisons et nouvelles activités',
    ];

    public static function has(PDO $pdo, string $email): bool
    {
        return in_array($email, array_column(self::present($pdo), 'email'), true);
    }

    /** @return list<array{email:string,description:string}> */
    public static function present(PDO $pdo): array
    {
        $known = $pdo->query("SELECT email FROM people WHERE external_id LIKE 'demo-%' AND email IS NOT NULL")
            ->fetchAll(PDO::FETCH_COLUMN);
        $accounts = [];
        foreach (self::DESCRIPTIONS as $email => $description) {
            if (in_array($email, $known, true)) {
                $accounts[] = ['email' => $email, 'description' => $description];
            }
        }
        return $accounts;
    }
}
