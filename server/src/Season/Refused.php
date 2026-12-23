<?php
declare(strict_types=1);

namespace RelaisAsso\Season;

/** Demande refusée : le code est le statut HTTP, le message s'adresse à la personne. */
final class Refused extends \RuntimeException {}
