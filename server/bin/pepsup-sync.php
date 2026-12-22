<?php
declare(strict_types=1);

// Synchronise depuis Peps'up (lecture seule). À lancer par cron, ex. toutes les nuits :
//   0 3 * * * php /chemin/server/bin/pepsup-sync.php
//
// État actuel (socle) : rapproche les personnes existantes (animateurs, référents, correspondants) de leur
// contact Peps'up par e-mail (et par nom si l'adresse est partagée) et rafraîchit leur nom. La synchro des activités et des inscrits
// dépend de ce que renvoie `groups` dans /contacts : à implémenter après test avec la clé d'API
// (voir docs/technique/pepsup.md).
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\{Bootstrap, Config};
use RelaisAsso\Pepsup\{ContactMapper, PepsupClient, PersonMatcher};

$root = dirname(__DIR__);
$config = Config::load($root);
if ($config->get('PEPSUP_API_KEY') === '') {
    fwrite(STDERR, "PEPSUP_API_KEY non configurée.\n");
    exit(1);
}
$pdo = Bootstrap::database($root);

$client = new PepsupClient($config->get('PEPSUP_API_KEY'), $config->get('PEPSUP_API_SECRET'));
$contacts = array_values(array_filter(array_map(ContactMapper::map(...), $client->contacts())));
$update = $pdo->prepare('UPDATE people SET external_id = ?, first_name = ?, last_name = ? WHERE id = ?');
$n = $unmatched = 0;
foreach ($pdo->query('SELECT id, email, first_name, last_name FROM people WHERE email IS NOT NULL')->fetchAll() as $p) {
    $c = PersonMatcher::match($contacts, $p['email'], $p['first_name'], $p['last_name']);
    if ($c === null) {
        $unmatched++;
        continue;
    }
    $update->execute([$c['pepsupId'], $c['firstName'], $c['lastName'], $p['id']]);
    $n++;
}
echo "$n personne(s) rapprochée(s) de Peps'up, $unmatched sans correspondance sûre.\n";
