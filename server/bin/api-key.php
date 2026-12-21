<?php
declare(strict_types=1);

// Gère les clés d'API des agents et scripts (décision 0013). Usage :
//   php bin/api-key.php create email@exemple.fr "Libellé" [read|write] [jours]   (défaut : read, 365 jours ; 0 = sans expiration)
//   php bin/api-key.php list
//   php bin/api-key.php revoke ID
// Une clé a au plus les droits de la personne. Le jeton n'est affiché qu'une fois, à la création.
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\Bootstrap;

$root = dirname(__DIR__);
$usage = static function (): never {
    fwrite(STDERR, "Usage : php bin/api-key.php create email \"Libellé\" [read|write] [jours] | list | revoke ID\n");
    exit(1);
};
$pdo = Bootstrap::database($root);
$auth = Bootstrap::authService($root, $pdo);
$cmd = $argv[1] ?? '';

switch ($cmd) {
    case 'create':
        [, , $email, $label] = $argv + [null, null, null, null];
        $scope = $argv[4] ?? 'read';
        $days = (int) ($argv[5] ?? 365);
        if (!$email || !$label || !in_array($scope, ['read', 'write'], true) || $days < 0) {
            $usage();
        }
        $st = $pdo->prepare('SELECT id FROM people WHERE email = ?');
        $st->execute([strtolower($email)]);
        $personId = $st->fetchColumn();
        if (!$personId) {
            fwrite(STDERR, "Personne inconnue : $email\n");
            exit(1);
        }
        try {
            [$id, $token] = $auth->createApiKey($personId, $label, $scope, $days === 0 ? null : $days);
        } catch (InvalidArgumentException $e) {
            fwrite(STDERR, $e->getMessage() . "\n");
            exit(1);
        }
        echo "Clé n°$id créée ($scope" . ($days === 0 ? ', sans expiration' : ", $days jours") . ").\n"
            . "Jeton (affiché une seule fois, à conserver dans un gestionnaire de secrets) :\n$token\n";
        break;

    case 'list':
        foreach ($auth->listApiKeys() as $k) {
            printf("%d\t%s…\t%s\t%s\t%s\texpire %s%s\n", $k['id'], $k['prefix'], $k['scope'], $k['email'], $k['label'],
                $k['expiresAt'] ?? 'jamais', $k['revokedAt'] ? "\tRÉVOQUÉE" : '');
        }
        break;

    case 'revoke':
        $id = (int) ($argv[2] ?? 0);
        echo $id > 0 && $auth->revokeApiKey($id) ? "Clé n°$id révoquée.\n" : "Aucune clé active n°$id.\n";
        break;

    default:
        $usage();
}
