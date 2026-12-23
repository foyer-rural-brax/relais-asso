<?php
declare(strict_types=1);

namespace RelaisAsso\Export;

use PDO;

/**
 * Liste des adhérents d'une activité en CSV (cahier § 3), fabriquée à la demande : rien n'est gardé.
 * Réservée aux animateurs et référents de l'activité, pour la saison active.
 */
final class MemberExport
{
    private const HEADER = ['Nom', 'Prénom', 'E-mail', 'Téléphone', 'Personne à contacter', 'Créneaux'];
    private const DAYS = [1 => 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

    public function __construct(private PDO $pdo) {}

    public function canExport(string $personId, string $activityId): bool
    {
        $st = $this->pdo->prepare(
            "SELECT 1 FROM activity_roles r JOIN seasons n ON n.id = r.season_id JOIN people p ON p.id = r.person_id
             WHERE r.person_id = ? AND r.activity_id = ? AND p.active = 1 AND n.status = 'active'
             AND r.role IN ('animateur','referent')"
        );
        $st->execute([$personId, $activityId]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Une ligne par inscrit actuel. Un inscrit sans coordonnées, joint par un proche (décision 0015), reçoit celles
     * du proche, nommé dans « Personne à contacter ». Séparateur « ; » et marque UTF-8 pour Excel en français.
     */
    public function csv(string $activityId): string
    {
        $st = $this->pdo->prepare(
            "SELECT p.id, p.last_name, p.first_name, p.email, p.phone, c.first_name AS c_first, c.last_name AS c_last,
                    c.email AS c_email, c.phone AS c_phone, s.weekday, s.start_time, s.label
             FROM enrollments e JOIN slots s ON s.id = e.slot_id JOIN seasons n ON n.id = s.season_id
             JOIN people p ON p.id = e.person_id LEFT JOIN people c ON c.id = p.contact_id
             WHERE s.activity_id = ? AND s.status = 'approved' AND n.status = 'active' AND e.left_at IS NULL
             ORDER BY p.last_name, p.first_name, p.id, s.weekday, s.start_time"
        );
        $st->execute([$activityId]);
        $people = [];
        foreach ($st->fetchAll() as $r) {
            $relative = $r['email'] === null && $r['phone'] === null && $r['c_first'] !== null;
            $people[$r['id']] ??= ['row' => [$r['last_name'], $r['first_name'],
                $relative ? $r['c_email'] : $r['email'], $relative ? $r['c_phone'] : $r['phone'],
                $relative ? "{$r['c_first']} {$r['c_last']}" : ''], 'slots' => []];
            $when = $r['weekday'] === null ? '' : self::DAYS[$r['weekday']] . " {$r['start_time']}";
            $people[$r['id']]['slots'][] = trim("$when {$r['label']}");
        }
        $lines = [self::line(self::HEADER)];
        foreach ($people as $person) {
            $lines[] = self::line([...$person['row'], implode(', ', array_filter($person['slots']))]);
        }
        return "\u{FEFF}" . implode('', $lines);
    }

    /** @param list<?string> $values */
    private static function line(array $values): string
    {
        return implode(';', array_map(static function (?string $value): string {
            $value ??= '';
            // Un tableur exécuterait un texte commençant par = + - @ ; un numéro international reste tel quel.
            if (preg_match('/^[=+\-@\t\r]/', $value) && !preg_match('/^\+[\d .()-]+$/', $value)) {
                $value = "'" . $value;
            }
            return '"' . str_replace('"', '""', $value) . '"';
        }, $values)) . "\r\n";
    }
}
