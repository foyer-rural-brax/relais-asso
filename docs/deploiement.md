# Déploiement

Cible : hébergement PHP 8.5 (mutualisé ou VPS) avec l'extension `pdo_sqlite` et un cron.

Les e-mails (codes de connexion, relances) partent par **Brevo** ([décision 0010](technique/decisions/0010-envoi-des-e-mails-brevo.md)) : compte au nom du foyer, domaine d'envoi authentifié (SPF, DKIM), clé stockée dans le `.env` du serveur.

Le VPS du foyer propose **PHP 8.5.14** pour cette application (version choisie par site, le reste du serveur restant en 8.2) : confirmé le 18 décembre 2026.

1. `cd app && npm ci && npm run build`, puis copier `app/dist/*` dans `server/public/`.
2. Sur le serveur : `composer install --no-dev -o`, créer `.env` à partir de `.env.example` (`APP_ENV=prod`, `APP_SECRET` aléatoire, clés Peps'up).
3. Faire pointer le domaine (ex. `pointage.<domaine du foyer>`, HTTPS obligatoire) sur `server/public/`. `server/var/` ne doit pas être accessible depuis le web.
4. `php bin/migrate.php`, puis `php bin/create-user.php … admin`.
5. Cron nocturne : `0 3 * * * php /chemin/server/bin/pepsup-sync.php`.
6. Sauvegarde : copier `server/var/relais.sqlite` (par exemple quotidiennement).

> À automatiser : workflow GitHub Actions de déploiement (SFTP/rsync) une fois l'hébergement connu.
