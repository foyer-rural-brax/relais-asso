# Développement

Prérequis : Git, Node 26 (LTS, voir `.nvmrc`), PHP 8.5 + Composer (ou Docker). Les trois systèmes sont pris en charge.

| | macOS | Linux | Windows |
|---|---|---|---|
| Node 26 | `brew install node@26`, ou [nvm](https://github.com/nvm-sh/nvm) | [nvm](https://github.com/nvm-sh/nvm) ou [fnm](https://github.com/Schniz/fnm) | `winget install Schniz.fnm`, ou [nvm-windows](https://github.com/coreybutler/nvm-windows) |
| PHP 8.5 + Composer | `brew install php composer` | dépôt Sury (Debian/Ubuntu), Remi (Fedora), ou Docker | [php.net/downloads](https://windows.php.net/download) + [getcomposer.org](https://getcomposer.org), ou Docker Desktop |
| Docker (optionnel) | Docker Desktop / OrbStack | Docker Engine | Docker Desktop (backend WSL 2) |

Sous Windows, les commandes ci-dessous se lancent dans Git Bash ou PowerShell. `cp` se remplace par `copy` dans l'invite de commandes.
Extensions PHP requises : `pdo_sqlite`, `mbstring`, `openssl` (à activer dans `php.ini` sous Windows).

```bash
# Serveur
cd server
composer install
cp .env.example .env            # APP_ENV=dev, MAIL_TRANSPORT=log : les codes sont écrits dans var/mail.log
php bin/migrate.php             # facultatif : l'API migre d'elle-même au démarrage ; --status pour voir l'état
                                # (avant la première mise en service, après avoir modifié 001_init.sql : supprimer var/relais.sqlite* pour recréer la base)
php bin/create-user.php moi@exemple.fr Prénom Nom admin
php bin/api-key.php create moi@exemple.fr "test" read   # clé d'API ; spec sur /api/openapi.json, interface sur /api/docs
php bin/seed-demo.php           # données fictives (demo@example.org)
php bin/school-zone.php         # zone des vacances scolaires (C par défaut) ; php bin/school-zone.php A pour changer
php bin/update-school-holidays.php  # rafraîchit data/school-holidays.json depuis data.education.gouv.fr (réseau requis)
php -S localhost:8080 -t public bin/dev-router.php   # API + PWA construite (DIST_DIR, défaut ../app/dist)
vendor/bin/phpunit
php bin/db-backup.php           # sauvegarde ; php bin/db-restore.php --list pour restaurer (voir deploiement.md)

# Application
cd app
npm install
npm run dev                     # proxy /api -> http://localhost:8080
npm test && npm run build
```

Sans PHP local : `docker run --rm -v "$PWD/server":/app -w /app php:8.5-cli vendor/bin/phpunit` (PowerShell : `${PWD}` à la place de `$PWD`).

## Tester sur une tablette Android (débogage sans fil)

Nécessite `adb` ([platform-tools](https://developer.android.com/tools/releases/platform-tools), identique sous macOS, Linux et Windows).

```bash
adb pair <ip>:<port-association> <code>      # une seule fois
adb connect <ip>:<port-connexion>
adb reverse tcp:18080 tcp:18080              # localhost de la tablette -> serveur de l'ordinateur de développement
```

Ouvrir `http://localhost:18080` sur la tablette : `localhost` est un contexte sécurisé, donc le service worker
et le mode hors-ligne fonctionnent sans HTTPS. Le code de connexion est lu dans `server/var/mail.log`.
Pour repartir d'un service worker vide, utiliser un autre port (`adb reverse tcp:18081 tcp:18080`).

### Développer la version téléphone avec la tablette

Dans Chrome sur l'ordinateur, ouvrir `chrome://inspect/#devices`, cliquer sur « inspect » sous l'onglet de
l'application, puis activer la barre d'outils des appareils. Vérifier au moins **360 × 640** (petit téléphone) et
**390 × 844** : pas de défilement horizontal, action principale visible, plusieurs inscrits visibles sans défiler.
La simulation ne remplace pas un essai sur un vrai téléphone, en particulier sur iPhone.

Un agent IA pilote la même simulation par le protocole de débogage
(`adb forward tcp:9222 localabstract:chrome_devtools_remote`), en ne touchant qu'à l'onglet de l'application,
puis referme la redirection (`adb forward --remove tcp:9222`).
