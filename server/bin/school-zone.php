<?php
declare(strict_types=1);

// Zone des vacances scolaires. Usage : php bin/school-zone.php        (affiche)
//                                      php bin/school-zone.php A|B|C  (change)
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\Bootstrap;
use RelaisAsso\Calendar\SchoolCalendar;

$calendar = new SchoolCalendar(Bootstrap::database(dirname(__DIR__)));
if (isset($argv[1])) {
    try {
        $calendar->setZone($argv[1]);
    } catch (InvalidArgumentException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
}
echo "Zone des vacances scolaires : {$calendar->zone()}\n";
