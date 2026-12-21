# 0012 — Migrations natives, sauvegarde avant migration, restauration

- **Statut** : Acceptée
- **Date** : 2026-12-21

## Contexte

Le schéma de la base SQLite évolue par migrations SQL numérotées ([0003](0003-sqlite.md)). La base contient des données personnelles et l'historique des présences, que le cahier veut conservé. L'exploitation est faite par des bénévoles, sur le VPS du foyer, sans outil de base de données. Une migration qui change le modèle reconstruit des tables, clés étrangères suspendues : une erreur peut détruire des données sans bruit. Il faut donc, sans outil externe, des garde-fous contre une migration qui échoue, qui est modifiée après coup, qui s'exécute deux fois en même temps ou sur une base plus récente que le code, et une sauvegarde sûre avant chaque migration. Copier le fichier `.sqlite` ne l'est pas : en mode WAL, la copie peut être incohérente pendant des écritures.

## Décision

**La mise à jour de la base fait partie de l'application** : aucun outil externe, aucune étape manuelle obligatoire au déploiement.

- **Migrations appliquées au démarrage.** L'API (et chaque commande `bin/`) applique les migrations en attente avant de répondre. `AUTO_MIGRATE=0` les réserve à `php bin/migrate.php`, pour qui préfère les lancer à la main.
- **Sauvegarde automatique avant migration.** Si la base est déjà en service et qu'une migration est en attente, une copie cohérente et vérifiée (`VACUUM INTO`, puis `integrity_check`) est faite avant. Si elle échoue, rien n'est migré.
- **Transaction et vérification par migration.** Chaque migration s'exécute dans une transaction, clés étrangères suspendues (nécessaire pour reconstruire une table) puis contrôlées par `PRAGMA foreign_key_check` avant validation. Toute erreur annule la migration : la base reste dans son état précédent.
- **Garde-fous de cohérence.** Chaque migration appliquée est enregistrée avec son empreinte SHA-256 (insensible aux fins de ligne) : modifier une migration publiée, en intercaler une avant la dernière appliquée, ou démarrer un code plus ancien que la base est refusé, avec un message qui dit quoi faire. Un verrou de fichier garantit qu'une seule exécution migre à la fois (plusieurs requêtes au premier démarrage).
- **Pas de migration « descendante ».** Revenir en arrière, c'est **restaurer la sauvegarde d'avant la migration et redéployer le code précédent**. Une base restaurée plus ancienne que le code est remigrée au démarrage.
- **Sauvegardes** : `php bin/db-backup.php` (à lancer par cron chaque nuit) fait une copie cohérente à chaud, vérifiée, en droits `0600`, avec rotation (`BACKUP_KEEP`, 14 par défaut) dans `BACKUP_DIR` (`var/backups`, hors racine web). **Restauration** : `php bin/db-restore.php` liste les sauvegardes, vérifie qu'une sauvegarde est saine et connue du code, puis la restaure après avoir sauvegardé la base actuelle (« avant-restauration »). Sans `--yes`, elle n'écrit rien.

## Conséquences

- **Déploiement simplifié** : copier le code suffit ; la première requête migre. La première requête après une migration lourde peut être plus lente ; à cette échelle (quelques milliers de lignes) c'est négligeable.
- **Une sauvegarde protège des erreurs d'application, pas de la perte du serveur** : elle est sur le même disque. Il faut **copier `var/backups/` hors du serveur** (poste du président, stockage du foyer). À organiser avec l'hébergement.
- **Données personnelles dans les sauvegardes** : durée de conservation = `BACKUP_KEEP` nuits ; à indiquer au registre des traitements. Une personne effacée (anonymisée) reste présente dans les sauvegardes antérieures jusqu'à leur rotation.
- **Perte de données à la restauration** : tout ce qui a été saisi depuis la sauvegarde est perdu (les appareils hors-ligne rejouent leur file d'envoi, ce qui en récupère une partie). La copie « avant-restauration » permet d'y revenir.
- **Droits du serveur web** : l'utilisateur PHP doit pouvoir écrire dans `var/` (base, verrou, sauvegardes). Le verrou utilise `flock`, fiable sur un disque local, pas sur un partage réseau.
- **Règles d'écriture d'une migration** : numérotée à la suite (`NNN_nom.sql`), jamais modifiée une fois publiée, sans `BEGIN`, `COMMIT` ni `PRAGMA`, et convertissant les données existantes plutôt que de les supprimer. Cette règle s'applique **à partir de la première mise en service** : jusque-là, `001_init.sql` peut être modifiée, et l'on recrée la base de développement (le migrateur refuse sinon la base, dont l'empreinte de `001` a changé).
- **Hors périmètre** : sauvegarde automatique hors serveur, supervision (alerte si la sauvegarde nocturne échoue), restauration depuis l'administration. À étudier avec l'hébergement.

## Alternatives écartées

- **Outil de migration externe** (Phinx, Doctrine Migrations) : une dépendance de plus et un cadre à apprendre, contraire à [0002](0002-php-pur.md) ; le besoin tient en une centaine de lignes.
- **Migrations réversibles (`down`)** : double travail, rarement testé, et inutile ici puisque la restauration d'une sauvegarde vérifiée est plus sûre qu'un `down` écrit à la main.
- **Copie du fichier `.sqlite` comme sauvegarde** : incohérente si une écriture est en cours (mode WAL) ; `VACUUM INTO` donne une copie cohérente sans arrêter le service.
- **Migrer uniquement à la main** : simple, mais un oubli au déploiement laisse l'application tourner sur un schéma ancien. Reste possible avec `AUTO_MIGRATE=0`.
