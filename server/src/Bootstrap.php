<?php
declare(strict_types=1);

namespace RelaisAsso;

use RelaisAsso\Auth\AuthService;
use RelaisAsso\Auth\MailTransport;
use RelaisAsso\Sync\SyncService;

/** Assemble les services à partir de la configuration (utilisé par l'API, la CLI et l'admin). */
final class Bootstrap
{
    public static function kernel(string $root): Kernel
    {
        $config = Config::load($root);
        $pdo = Db::connect($root . '/' . $config->get('DB_PATH', 'var/relais.sqlite'));
        (new Migrator($pdo, $root . '/migrations'))->run();

        $secret = $config->get('APP_SECRET');
        if ($secret === '' || $secret === 'change-me') {
            if ($config->get('APP_ENV', 'prod') === 'prod') {
                throw new \RuntimeException('APP_SECRET doit être défini en production');
            }
            $secret = 'dev-only-secret';
        }
        $ttl = $config->int('DEVICE_TTL_DAYS', 90);
        $mailer = new MailTransport($config->get('MAIL_TRANSPORT', 'mail'), $config->get('MAIL_FROM', 'relais@localhost'), $root . '/var/mail.log');

        return new Kernel(
            new AuthService($pdo, $mailer, $secret, $ttl),
            new SyncService($pdo),
            $pdo,
            secureCookie: $config->get('APP_ENV', 'prod') === 'prod',
            deviceTtlDays: $ttl,
        );
    }
}
