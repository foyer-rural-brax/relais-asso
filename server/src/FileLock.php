<?php
declare(strict_types=1);

namespace RelaisAsso;

/**
 * Verrou exclusif sur un fichier (flock), pour qu'une seule requête ou commande à la fois migre ou restaure
 * la base. Les autres attendent (jusqu'au délai), puis réévaluent l'état de la base.
 */
final class FileLock
{
    /** @param resource $handle */
    private function __construct(private $handle) {}

    public static function acquire(string $path, int $timeoutSeconds = 30): self
    {
        $handle = fopen($path, 'c');
        if ($handle === false) {
            throw new MigrationException("Impossible de créer le verrou $path (droits d'écriture sur le dossier ?).");
        }
        $deadline = microtime(true) + $timeoutSeconds;
        while (!flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) > $deadline) {
                fclose($handle);
                throw new MigrationException("Une migration ou une restauration est déjà en cours (verrou $path).");
            }
            usleep(100_000);
        }
        return new self($handle);
    }

    public function release(): void
    {
        flock($this->handle, LOCK_UN);
        fclose($this->handle);
    }
}
