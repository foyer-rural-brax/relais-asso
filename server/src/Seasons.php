<?php
declare(strict_types=1);

namespace RelaisAsso;

use PDO;

/** Saisons (décision 0017). */
final class Seasons
{
    /**
     * Saison active ; créée si la base n'en a pas encore (scripts d'installation et de démonstration), du 1er juillet
     * au 30 juin. L'ouverture et l'activation d'une saison depuis l'administration restent à faire.
     */
    public static function activeId(PDO $pdo, ?\DateTimeImmutable $today = null): string
    {
        $id = $pdo->query("SELECT id FROM seasons WHERE status = 'active'")->fetchColumn();
        if (is_string($id)) {
            return $id;
        }
        $today ??= new \DateTimeImmutable('today');
        $year = (int) $today->format('Y') - ((int) $today->format('n') < 7 ? 1 : 0);
        $label = sprintf('%d-%d', $year, $year + 1);
        $pdo->prepare("INSERT INTO seasons (id, label, starts_on, ends_on, status) VALUES (?,?,?,?,'active')")
            ->execute([$label, $label, "$year-07-01", ($year + 1) . '-06-30']);
        return $label;
    }
}
