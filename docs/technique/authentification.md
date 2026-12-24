# Authentification

Connexion **sans mot de passe**, adaptée à des bénévoles et au mode hors-ligne.

```mermaid
sequenceDiagram
    autonumber
    actor N as Animateur
    participant A as PWA
    participant S as Serveur PHP
    participant M as Messagerie

    N->>A: saisit son e-mail
    A->>S: POST /api/auth/request
    S->>S: contrôle le débit (5 par heure et par e-mail, 20 par IP)
    S-->>A: 204, toujours la même réponse
    S--)M: code à 6 chiffres (10 min, usage unique)
    N->>M: lit le code
    N->>A: saisit le code
    A->>S: POST /api/auth/verify
    S->>S: compare le HMAC du code (5 essais maximum)
    S-->>A: cookie ra_device (HttpOnly, Secure, SameSite=Strict)
    Note over A,S: ensuite, appareil connecté 90 jours, renouvelés à chaque usage
```

1. **Demande de code** `POST /api/auth/request {email}` : si l'e-mail correspond à une personne active qui est administrateur ou tient un rôle sur une activité pour la saison active ou en préparation (un simple inscrit n'a pas de compte, [0011](decisions/0011-roles-par-activite-et-historique.md)), un code à 6 chiffres (valable 10 min, usage unique) est envoyé. La réponse est toujours `204`, que l'e-mail soit connu ou non (pas d'énumération).
2. **Vérification** `POST /api/auth/verify {email, code}` : 5 essais maximum par code. En cas de succès, le serveur crée un **appareil** et pose un cookie `ra_device` (`HttpOnly; Secure; SameSite=Strict`).
3. **Connexion longue** : jeton aléatoire de 256 bits ; seul son HMAC est stocké. Validité 90 jours, **prolongée à chaque usage**. Hors-ligne, l'app continue de fonctionner avec les données locales ; le jeton est revalidé à la prochaine synchro.
4. **Déconnexion / révocation** (`devices.revoked_at`) :
   - La page « Compte » liste les appareils connectés (`GET /api/devices`) et en révoque un autre (`POST /api/devices/revoke`). L'accès est coupé au prochain échange avec le serveur ; les données déjà présentes sur l'appareil révoqué y restent.
   - « Se déconnecter » (`POST /api/auth/logout`, en ligne) efface aussi les données gardées sur l'appareil, après avertissement s'il reste des saisies non envoyées.
   - Un administrateur révoque l'appareil de n'importe qui par la même route, ou par `php bin/devices.php list email` puis `revoke ID`.

## Instance de démonstration

Avec `DEMO_ACCOUNTS=1` (désactivé par défaut), la page de connexion liste les comptes fictifs de `bin/seed-demo.php` et leur profil ; toucher un compte reprend son adresse. La connexion demande toujours un code : aléatoire, ou, si `DEMO_CODE` est renseigné (6 chiffres), le même pour ces seuls comptes, à communiquer aux testeurs. La durée de validité, le nombre d'essais et la limite de demandes restent les mêmes. Réservé aux instances aux données fictives.

## Clés d'API (agents et scripts)

Accès sans code e-mail : jeton `ra_…` en `Authorization: Bearer`, rattaché à une personne, en lecture seule ou en écriture, avec expiration et révocation. Voir [api.md](api.md) et la [décision 0013](decisions/0013-api-auto-documentee-et-cles-d-api.md).

## Protections

- Limitation : 5 demandes de code par heure et par e-mail, 20 par IP.
- Codes et jetons hachés (HMAC-SHA256 avec `APP_SECRET`).
- Le serveur refuse de démarrer en production sans `APP_SECRET`.

## Points ouverts

- **Admin** : TOTP obligatoire (non implémenté).
- **Code et clavier iOS** : le code (et non un lien) évite que le lien s'ouvre dans Safari plutôt que dans la PWA installée.
- **Personnes sans e-mail dans Peps'up** : ajout manuel par l'admin.
- **Délivrabilité des e-mails** : envoi par Brevo ([décision 0010](decisions/0010-envoi-des-e-mails-brevo.md)) ; reste à authentifier le domaine d'envoi (SPF, DKIM) et à implémenter le transport.
- **Création des comptes** : aujourd'hui `php bin/create-user.php` (administrateur, ou rôle sur une activité) ; à terme automatique depuis Peps'up + attribution des rôles par l'admin.
