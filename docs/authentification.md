# Authentification

Connexion **sans mot de passe**, adaptée à des bénévoles et au mode hors-ligne.

1. **Demande de code** `POST /api/auth/request {email}` : si l'e-mail correspond à un utilisateur actif, un code à 6 chiffres (valable 10 min, usage unique) est envoyé. La réponse est toujours `204`, que l'e-mail soit connu ou non (pas d'énumération).
2. **Vérification** `POST /api/auth/verify {email, code}` : 5 essais maximum par code. En cas de succès, le serveur crée un **appareil** et pose un cookie `ra_device` (`HttpOnly; Secure; SameSite=Strict`).
3. **Session longue** : jeton aléatoire de 256 bits ; seul son HMAC est stocké. Validité 90 jours, **prolongée à chaque usage**. Hors-ligne, l'app continue de fonctionner avec les données locales ; le jeton est revalidé à la prochaine synchro.
4. **Déconnexion / révocation** : `POST /api/auth/logout` ou révocation d'un appareil par l'admin (`devices.revoked_at`).

## Protections

- Limitation : 5 demandes de code par heure et par e-mail, 20 par IP.
- Codes et jetons hachés (HMAC-SHA256 avec `APP_SECRET`).
- Le serveur refuse de démarrer en production sans `APP_SECRET`.

## Points ouverts

- **Admin** : TOTP obligatoire (non implémenté).
- **Code et clavier iOS** : le code (et non un lien) évite que le lien s'ouvre dans Safari plutôt que dans la PWA installée.
- **Utilisateurs sans e-mail dans Peps'up** : ajout manuel par l'admin.
- **Délivrabilité des e-mails** : `mail()` de l'hébergeur, ou SMTP / compte du foyer.
- **Création des comptes** : aujourd'hui `php bin/create-user.php` ; à terme automatique depuis Peps'up + admin.
