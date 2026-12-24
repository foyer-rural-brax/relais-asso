<?php
declare(strict_types=1);

namespace RelaisAsso\Auth;

use PDO;
use RelaisAsso\DemoAccounts;

/**
 * Connexion sans mot de passe : code à 6 chiffres envoyé par e-mail, puis jeton d'appareil
 * longue durée (cookie HttpOnly) pour que l'appli reste utilisable hors-ligne.
 * Voir docs/authentification.md.
 */
final class AuthService
{
    public const CODE_TTL_SECONDS = 600;
    public const MAX_ATTEMPTS = 5;
    public const MAX_REQUESTS_PER_HOUR_EMAIL = 5;
    public const MAX_REQUESTS_PER_HOUR_IP = 20;

    /**
     * Qui peut se connecter : une personne active qui est administrateur ou tient un rôle sur au moins une activité,
     * pour la saison active ou en préparation.
     * Un simple inscrit n'a pas de compte (décision 0011). Évalué aussi à chaque requête : retirer ses rôles
     * à une personne coupe l'accès de ses appareils.
     */
    private const CAN_LOGIN = 'p.active = 1 AND (p.is_admin = 1 OR EXISTS (SELECT 1 FROM activity_roles r '
        . 'JOIN seasons n ON n.id = r.season_id WHERE r.person_id = p.id AND n.status <> \'closed\'))';

    public function __construct(
        private PDO $pdo,
        private Mailer $mailer,
        private string $secret,
        private int $deviceTtlDays = 90,
        private ?\Closure $now = null,
        private string $demoCode = '',
    ) {}

    private function now(): int
    {
        return ($this->now ?? static fn(): int => time())();
    }

    private function iso(int $ts): string
    {
        return gmdate('c', $ts);
    }

    /**
     * Demande de code. Retourne toujours sans rien révéler : que l'e-mail soit connu ou non,
     * l'appelant reçoit la même réponse (pas d'énumération des comptes).
     */
    public function requestCode(string $email, string $ip): void
    {
        $email = strtolower(trim($email));
        if (!$this->throttle('email:' . $email, self::MAX_REQUESTS_PER_HOUR_EMAIL)
            || !$this->throttle('ip:' . $ip, self::MAX_REQUESTS_PER_HOUR_IP)) {
            return;
        }
        $st = $this->pdo->prepare('SELECT p.id, p.first_name FROM people p WHERE p.email = ? AND ' . self::CAN_LOGIN);
        $st->execute([$email]);
        $user = $st->fetch();
        if (!$user) {
            return;
        }
        // Démonstration : les comptes fictifs partagent un code connu d'avance ; expiration et limites inchangées.
        $code = $this->demoCode !== '' && DemoAccounts::has($this->pdo, $email)
            ? $this->demoCode
            : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->pdo->prepare('UPDATE login_codes SET used_at = ? WHERE person_id = ? AND used_at IS NULL')
            ->execute([$this->iso($this->now()), $user['id']]);
        $this->pdo->prepare('INSERT INTO login_codes (person_id, code_hash, expires_at, created_at) VALUES (?,?,?,?)')
            ->execute([$user['id'], $this->hash($code), $this->iso($this->now() + self::CODE_TTL_SECONDS), $this->iso($this->now())]);
        $this->mailer->send(
            $email,
            'Votre code de connexion Relais Asso',
            "Bonjour {$user['first_name']},\n\nVotre code de connexion : $code\n\nIl est valable 10 minutes. Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.\n",
        );
    }

    /**
     * Vérifie le code. En cas de succès, crée un appareil et retourne [profil, jeton en clair].
     * Le jeton n'est jamais stocké en clair : seul son hachage l'est.
     *
     * @return array{0: array{id:string,name:string,firstName:string,isAdmin:bool,roles:list<array{activityId:string,role:string}>}, 1: string}|null
     */
    public function verifyCode(string $email, string $code, string $userAgent): ?array
    {
        $email = strtolower(trim($email));
        $st = $this->pdo->prepare('SELECT p.* FROM people p WHERE p.email = ? AND ' . self::CAN_LOGIN);
        $st->execute([$email]);
        $user = $st->fetch();
        if (!$user) {
            return null;
        }
        $st = $this->pdo->prepare(
            'SELECT * FROM login_codes WHERE person_id = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1'
        );
        $st->execute([$user['id']]);
        $row = $st->fetch();
        if (!$row || $row['attempts'] >= self::MAX_ATTEMPTS || $row['expires_at'] < $this->iso($this->now())) {
            return null;
        }
        if (!hash_equals($row['code_hash'], $this->hash($code))) {
            $this->pdo->prepare('UPDATE login_codes SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
            return null;
        }
        $this->pdo->prepare('UPDATE login_codes SET used_at = ? WHERE id = ?')->execute([$this->iso($this->now()), $row['id']]);

        $token = bin2hex(random_bytes(32));
        $this->pdo->prepare(
            'INSERT INTO devices (person_id, token_hash, label, created_at, last_seen_at, expires_at) VALUES (?,?,?,?,?,?)'
        )->execute([
            $user['id'], $this->hash($token), mb_substr($userAgent, 0, 250), // assez pour reconnaître le navigateur
            $this->iso($this->now()), $this->iso($this->now()),
            $this->iso($this->now() + $this->deviceTtlDays * 86400),
        ]);
        return [$this->profile($user), $token];
    }

    /**
     * Retrouve l'utilisateur d'un jeton d'appareil et prolonge sa durée de vie (glissante).
     *
     * @return array{id:string,name:string,firstName:string,isAdmin:bool,roles:list<array{activityId:string,role:string}>}|null
     */
    public function authenticate(string $token): ?array
    {
        if ($token === '') {
            return null;
        }
        $st = $this->pdo->prepare(
            'SELECT p.*, d.id AS device_id FROM devices d JOIN people p ON p.id = d.person_id
             WHERE d.token_hash = ? AND d.revoked_at IS NULL AND d.expires_at > ? AND ' . self::CAN_LOGIN
        );
        $st->execute([$this->hash($token), $this->iso($this->now())]);
        $user = $st->fetch();
        if (!$user) {
            return null;
        }
        $this->pdo->prepare('UPDATE devices SET last_seen_at = ?, expires_at = ? WHERE id = ?')->execute([
            $this->iso($this->now()), $this->iso($this->now() + $this->deviceTtlDays * 86400), $user['device_id'],
        ]);
        return $this->profile($user);
    }

    public const API_KEY_PREFIX = 'ra_';

    /**
     * Crée une clé d'API pour une personne qui peut se connecter. Retourne [id, jeton en clair] : le jeton
     * n'est montré qu'une fois, seul son hachage est stocké.
     *
     * @param 'read'|'write' $scope
     * @return array{0:int,1:string}
     */
    public function createApiKey(string $personId, string $label, string $scope, ?int $ttlDays): array
    {
        $st = $this->pdo->prepare('SELECT 1 FROM people p WHERE p.id = ? AND ' . self::CAN_LOGIN);
        $st->execute([$personId]);
        if (!$st->fetchColumn()) {
            throw new \InvalidArgumentException('Cette personne ne peut pas se connecter');
        }
        if (!in_array($scope, ['read', 'write'], true) || trim($label) === '') {
            throw new \InvalidArgumentException('Libellé et portée (read ou write) requis');
        }
        $token = self::API_KEY_PREFIX . bin2hex(random_bytes(32));
        $this->pdo->prepare(
            'INSERT INTO api_keys (person_id, key_hash, key_prefix, label, scope, created_at, expires_at) VALUES (?,?,?,?,?,?,?)'
        )->execute([
            $personId, $this->hash($token), substr($token, 0, 11), trim($label), $scope, $this->iso($this->now()),
            $ttlDays === null ? null : $this->iso($this->now() + $ttlDays * 86400),
        ]);
        return [(int) $this->pdo->lastInsertId(), $token];
    }

    /**
     * Retrouve l'utilisateur d'une clé d'API (jeton Bearer). Mêmes droits qu'une session de la personne, à l'instant
     * de la requête ; la portée de la clé peut seulement les restreindre.
     *
     * @return array{user: array{id:string,name:string,firstName:string,isAdmin:bool,roles:list<array{activityId:string,role:string}>}, scope:string}|null
     */
    public function authenticateApiKey(string $token): ?array
    {
        if (!str_starts_with($token, self::API_KEY_PREFIX)) {
            return null;
        }
        $st = $this->pdo->prepare(
            'SELECT p.*, k.id AS key_id, k.scope AS key_scope FROM api_keys k JOIN people p ON p.id = k.person_id
             WHERE k.key_hash = ? AND k.revoked_at IS NULL AND (k.expires_at IS NULL OR k.expires_at > ?) AND ' . self::CAN_LOGIN
        );
        $st->execute([$this->hash($token), $this->iso($this->now())]);
        $row = $st->fetch();
        if (!$row) {
            return null;
        }
        $this->pdo->prepare('UPDATE api_keys SET last_used_at = ? WHERE id = ?')->execute([$this->iso($this->now()), $row['key_id']]);
        return ['user' => $this->profile($row), 'scope' => $row['key_scope']];
    }

    public function revokeApiKey(int $id): bool
    {
        $st = $this->pdo->prepare('UPDATE api_keys SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL');
        $st->execute([$this->iso($this->now()), $id]);
        return $st->rowCount() === 1;
    }

    /** @return list<array<string,mixed>> */
    public function listApiKeys(): array
    {
        return $this->pdo->query(
            "SELECT k.id, k.key_prefix AS prefix, k.label, k.scope, p.email, k.created_at AS createdAt,
                    k.last_used_at AS lastUsedAt, k.expires_at AS expiresAt, k.revoked_at AS revokedAt
             FROM api_keys k JOIN people p ON p.id = k.person_id ORDER BY k.id"
        )->fetchAll();
    }

    public function revoke(string $token): void
    {
        $this->pdo->prepare('UPDATE devices SET revoked_at = ? WHERE token_hash = ?')
            ->execute([$this->iso($this->now()), $this->hash($token)]);
    }

    /**
     * Les appareils encore connectés d'une personne, le dernier utilisé en tête. `current` désigne celui du jeton donné.
     *
     * @return list<array{id:int,label:?string,createdAt:string,lastSeenAt:string,current:bool}>
     */
    public function devices(string $personId, string $token = ''): array
    {
        $st = $this->pdo->prepare('SELECT id, label, created_at AS createdAt, last_seen_at AS lastSeenAt, token_hash = ? AS current
            FROM devices WHERE person_id = ? AND revoked_at IS NULL AND expires_at > ? ORDER BY last_seen_at DESC, id DESC');
        $st->execute([$this->hash($token), $personId, $this->iso($this->now())]);
        return array_map(static fn(array $d): array => [...$d, 'current' => (bool) $d['current']], $st->fetchAll());
    }

    /** Coupe l'accès d'un appareil. `$personId` limite à ses propres appareils ; null = n'importe lequel (administrateur). */
    public function revokeDevice(int $id, ?string $personId = null): bool
    {
        $st = $this->pdo->prepare('UPDATE devices SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL AND person_id = COALESCE(?, person_id)');
        $st->execute([$this->iso($this->now()), $id, $personId]);
        return $st->rowCount() === 1;
    }

    /**
     * Profil renvoyé à la PWA : identité, indicateur administrateur et rôles par activité (pour l'affichage ;
     * les droits sont vérifiés côté serveur à chaque requête).
     *
     * @param array<string,mixed> $user
     * @return array{id:string,name:string,firstName:string,isAdmin:bool,roles:list<array{activityId:string,role:string}>}
     */
    private function profile(array $user): array
    {
        $st = $this->pdo->prepare('SELECT r.activity_id AS activityId, r.role FROM activity_roles r JOIN seasons n ON n.id = r.season_id '
            . 'WHERE r.person_id = ? AND n.status = \'active\' ORDER BY r.activity_id, r.role');
        $st->execute([$user['id']]);
        return [
            'id' => $user['id'],
            'name' => $user['first_name'] . ' ' . $user['last_name'],
            'firstName' => $user['first_name'],
            'isAdmin' => (int) $user['is_admin'] === 1,
            'roles' => $st->fetchAll(),
        ];
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, $this->secret);
    }

    /** Enregistre une tentative ; false si le plafond horaire est dépassé. */
    private function throttle(string $key, int $max): bool
    {
        $since = $this->iso($this->now() - 3600);
        $this->pdo->prepare('DELETE FROM auth_throttle WHERE at < ?')->execute([$since]);
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM auth_throttle WHERE key = ?');
        $st->execute([$key]);
        if ((int) $st->fetchColumn() >= $max) {
            return false;
        }
        $this->pdo->prepare('INSERT INTO auth_throttle (key, at) VALUES (?, ?)')->execute([$key, $this->iso($this->now())]);
        return true;
    }
}
