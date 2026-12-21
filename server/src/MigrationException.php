<?php
declare(strict_types=1);

namespace RelaisAsso;

/** Échec ou incohérence d'une migration, ou d'une sauvegarde. Le message dit quoi faire ensuite. */
final class MigrationException extends \RuntimeException {}
