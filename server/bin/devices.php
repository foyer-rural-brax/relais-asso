<?php
declare(strict_types=1);

// Liste et révoque les appareils connectés, pour un administrateur (en attendant l'écran d'administration). Usage :
//   php bin/devices.php list email@exemple.fr
//   php bin/devices.php revoke ID
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\Bootstrap;

$root = dirname(__DIR__);
$pdo = Bootstrap::database($root);
$auth = Bootstrap::authService($root, $pdo);
[, $cmd, $arg] = $argv + [null, '', ''];

if ($cmd === 'list' && $arg !== '') {
    $st = $pdo->prepare('SELECT id FROM people WHERE email = ?');
    $st->execute([strtolower($arg)]);
    $personId = $st->fetchColumn();
    if (!$personId) {
        fwrite(STDERR, "Personne inconnue : $arg\n");
        exit(1);
    }
    foreach ($auth->devices($personId) as $d) {
        printf("%d\tvu le %s\tconnecté le %s\t%s\n", $d['id'], $d['lastSeenAt'], $d['createdAt'], $d['label']);
    }
} elseif ($cmd === 'revoke' && (int) $arg > 0) {
    echo $auth->revokeDevice((int) $arg) ? "Appareil n°$arg révoqué.\n" : "Aucun appareil actif n°$arg.\n";
} else {
    fwrite(STDERR, "Usage : php bin/devices.php list email | revoke ID\n");
    exit(1);
}
