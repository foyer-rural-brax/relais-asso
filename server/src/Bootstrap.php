<?php
declare(strict_types=1);

namespace RelaisAsso;

use PDO;
use RelaisAsso\Auth\AuthService;
use RelaisAsso\Auth\MailTransport;
use RelaisAsso\Sync\SyncService;

/** Assemble les services à partir de la configuration (utilisé par l'API, la CLI et l'admin). */
final class Bootstrap
{
    /**
     * Ouvre la base et, sauf AUTO_MIGRATE=0, applique les migrations en attente (avec sauvegarde préalable).
     * Point d'entrée commun de l'API et des commandes bin/.
     */
    public static function database(string $root, bool $migrate = true): PDO
    {
        $config = Config::load($root);
        $pdo = Db::connect(self::dbPath($root, $config));
        if ($migrate && $config->get('AUTO_MIGRATE', '1') !== '0') {
            self::migrator($root, $config, $pdo)->run();
        }
        return $pdo;
    }

    public static function dbPath(string $root, Config $config): string
    {
        return $config->path($root, 'DB_PATH', 'var/relais.sqlite');
    }

    public static function backupDir(string $root, Config $config): string
    {
        return $config->path($root, 'BACKUP_DIR', 'var/backups');
    }

    public static function backup(string $root, Config $config, PDO $pdo): Backup
    {
        return new Backup($pdo, self::backupDir($root, $config), $config->int('BACKUP_KEEP', 14));
    }

    public static function migrator(string $root, Config $config, PDO $pdo): Migrator
    {
        $path = self::dbPath($root, $config);
        $inMemory = $path === ':memory:';
        return new Migrator(
            $pdo,
            $root . '/migrations',
            $inMemory ? null : self::backup($root, $config, $pdo),
            $inMemory ? null : $path . '.lock',
        );
    }

    /** Service d'authentification (utilisé par l'API et par bin/api-key.php). */
    public static function authService(string $root, ?PDO $pdo = null): AuthService
    {
        $config = Config::load($root);
        $pdo ??= self::database($root);

        $secret = $config->get('APP_SECRET');
        if ($secret === '' || $secret === 'change-me') {
            if ($config->get('APP_ENV', 'prod') === 'prod') {
                throw new \RuntimeException('APP_SECRET doit être défini en production');
            }
            $secret = 'dev-only-secret';
        }
        $mailer = new MailTransport($config->get('MAIL_TRANSPORT', 'mail'), $config->get('MAIL_FROM', 'relais@localhost'), $root . '/var/mail.log');
        // Sans DEMO_ACCOUNTS=1, DEMO_CODE est ignoré.
        $demoCode = $config->get('DEMO_ACCOUNTS', '0') === '1' ? $config->get('DEMO_CODE') : '';
        if ($demoCode !== '' && preg_match('/^\d{6}$/', $demoCode) !== 1) {
            throw new \RuntimeException('DEMO_CODE doit comporter 6 chiffres');
        }
        return new AuthService($pdo, $mailer, $secret, $config->int('DEVICE_TTL_DAYS', 90), demoCode: $demoCode);
    }

    public static function kernel(string $root): Kernel
    {
        $config = Config::load($root);
        $pdo = self::database($root);

        return new Kernel(
            self::authService($root, $pdo),
            new SyncService($pdo),
            $pdo,
            secureCookie: $config->get('APP_ENV', 'prod') === 'prod',
            deviceTtlDays: $config->int('DEVICE_TTL_DAYS', 90),
            demoAccounts: $config->get('DEMO_ACCOUNTS', '0') === '1',
        );
    }
}
