<?php
declare(strict_types=1);

// Synchronise depuis Peps'up (lecture seule). À lancer par cron, ex. toutes les nuits :
//   0 3 * * * php /chemin/server/bin/pepsup-sync.php
//
// État actuel (socle) : rapproche les personnes existantes (animateurs, référents, correspondants) de leur
// contact Peps'up par e-mail et rafraîchit leur nom. La synchro des activités et des inscrits
// dépend de ce que renvoie `groups` dans /contacts : à implémenter après test avec la clé d'API
// (voir docs/pepsup.md).
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Bootstrap, Config};
use RelaisAsso\Pepsup\{ContactMapper, PepsupClient};

$root = dirname(__DIR__);
$config = Config::load($root);
if ($config->get('PEPSUP_API_KEY') === '') {
    fwrite(STDERR, "PEPSUP_API_KEY non configurée.\n");
    exit(1);
}
$pdo = Bootstrap::database($root);

$client = new PepsupClient($config->get('PEPSUP_API_KEY'), $config->get('PEPSUP_API_SECRET'));
$update = $pdo->prepare('UPDATE people SET pepsup_id = ?, first_name = ?, last_name = ? WHERE email = ?');
$n = 0;
foreach ($client->contacts() as $contact) {
    $c = ContactMapper::map($contact);
    if ($c === null || $c['email'] === '') {
        continue;
    }
    $update->execute([$c['pepsupId'], $c['firstName'], $c['lastName'], $c['email']]);
    $n += $update->rowCount();
}
echo "$n personne(s) rapprochée(s) de Peps'up.\n";
