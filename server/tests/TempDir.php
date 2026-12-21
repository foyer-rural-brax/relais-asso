<?php
declare(strict_types=1);

namespace RelaisAsso\Tests;

/** Dossier temporaire unique par test, supprimé à la fin (bases SQLite sur disque, migrations de test). */
trait TempDir
{
    private string $tempDir = '';

    protected function tempDir(): string
    {
        if ($this->tempDir === '') {
            $this->tempDir = sys_get_temp_dir() . '/relais-test-' . bin2hex(random_bytes(6));
            mkdir($this->tempDir, 0700, true);
        }
        return $this->tempDir;
    }

    protected function removeTempDir(): void
    {
        if ($this->tempDir === '') {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->tempDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->tempDir);
        $this->tempDir = '';
    }

    protected function tearDown(): void
    {
        $this->removeTempDir();
    }
}
