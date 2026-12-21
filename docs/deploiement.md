# Déploiement

Cible : hébergement PHP 8.5 (mutualisé ou VPS) avec l'extension `pdo_sqlite` et un cron.

Les e-mails (codes de connexion, relances) partent par **Brevo** ([décision 0010](technique/decisions/0010-envoi-des-e-mails-brevo.md)) : compte au nom du foyer, domaine d'envoi authentifié (SPF, DKIM), clé stockée dans le `.env` du serveur.

Le VPS du foyer propose **PHP 8.5.14** pour cette application (version choisie par site, le reste du serveur restant en 8.2) : confirmé le 18 décembre 2026.

1. `cd app && npm ci && npm run build`, puis copier `app/dist/*` dans `server/public/`.
2. Sur le serveur : `composer install --no-dev -o`, créer `.env` à partir de `.env.example` (`APP_ENV=prod`, `APP_SECRET` aléatoire, clés Peps'up).
3. Faire pointer le domaine (ex. `pointage.<domaine du foyer>`, HTTPS obligatoire) sur `server/public/`. `server/var/` ne doit pas être accessible depuis le web.
4. Créer le premier administrateur : `php bin/create-user.php email@exemple.fr Prénom Nom admin`. La base est créée et migrée automatiquement (voir « Mise à jour de la base »). L'utilisateur PHP doit pouvoir écrire dans `server/var/`.
5. Crons : synchronisation `0 3 * * * php /chemin/server/bin/pepsup-sync.php`, sauvegarde `15 2 * * * php /chemin/server/bin/db-backup.php`.
6. Copier `server/var/backups/` **hors du serveur** (voir « Sauvegarde et restauration »).

## Mise à jour de la base

La base se met à jour d'elle-même ([décision 0012](technique/decisions/0012-migrations-natives-et-sauvegardes.md)) : déployer le nouveau code suffit, la première requête applique les migrations en attente.

- **Avant chaque migration**, une sauvegarde cohérente est faite dans `var/backups/` (`relais-…-avant-NNN_nom.sqlite`). Si elle échoue, rien n'est migré. Une migration qui échoue est annulée entièrement : la base reste dans son état précédent et le message d'erreur le dit.
- **Voir l'état** : `php bin/migrate.php --status`. **Appliquer à la main** : `php bin/migrate.php`. Avec `AUTO_MIGRATE=0` dans `.env`, l'application ne migre plus seule et ce déploiement manuel devient nécessaire.
- **Refus de démarrer** si la base est plus récente que le code (ancien code redéployé), si une migration publiée a été modifiée, ou si une migration s'intercale avant la dernière appliquée. Le message indique la marche à suivre.

## Sauvegarde et restauration

- **Sauvegarder** : `php bin/db-backup.php [étiquette]` (cron nocturne ci-dessus). Copie cohérente à chaud, vérifiée, en droits `0600`. Les `BACKUP_KEEP` plus récentes sont gardées (14 par défaut).
- **Hors du serveur** : le dossier `var/backups/` est sur le même disque que la base. Le copier régulièrement ailleurs (poste du président, stockage du foyer), par exemple `rsync -a serveur:/chemin/server/var/backups/ ./sauvegardes-relais/`. Ces fichiers contiennent des données personnelles : accès restreint, durée de conservation au registre RGPD.
- **Lister** : `php bin/db-restore.php --list`.
- **Restaurer** : `php bin/db-restore.php <fichier|latest>` affiche ce qui serait fait ; ajouter `--yes` pour l'exécuter. La base actuelle est d'abord conservée (« avant-restauration »). À lancer application arrêtée ou hors trafic.
- **Revenir en arrière après une mise à jour** : 1) remettre le code précédent, 2) `php bin/db-restore.php <sauvegarde "avant-NNN">` puis `--yes`. Les saisies faites depuis la mise à jour sont perdues (les appareils rejouent leur file d'envoi). Une sauvegarde plus ancienne que le code est remigrée au démarrage ; une sauvegarde plus récente que le code est refusée.
- **Tester une restauration** avant d'en avoir besoin : la lancer sur une copie du serveur.

> À automatiser : workflow GitHub Actions de déploiement (SFTP/rsync) une fois l'hébergement connu.
