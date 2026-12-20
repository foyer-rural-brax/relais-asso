# Développement

Prérequis : Node 26 (LTS, voir `.nvmrc`), PHP 8.5 + Composer (ou Docker).

```bash
# Serveur
cd server
composer install
cp .env.example .env            # APP_ENV=dev, MAIL_TRANSPORT=log : les codes sont écrits dans var/mail.log
php bin/migrate.php
php bin/create-user.php moi@exemple.fr Prénom Nom admin
php bin/seed-demo.php           # données fictives (demo@example.org)
php -S localhost:8080 -t public bin/dev-router.php   # API + PWA construite (DIST_DIR, défaut ../app/dist)
vendor/bin/phpunit

# Application
cd app
npm install
npm run dev                     # proxy /api -> http://localhost:8080
npm test && npm run build
```

Sans PHP local : `docker run --rm -v "$PWD/server":/app -w /app php:8.5-cli vendor/bin/phpunit`.

## Tester sur une tablette Android (débogage sans fil)

```bash
adb pair <ip>:<port-association> <code>      # une seule fois
adb connect <ip>:<port-connexion>
adb reverse tcp:18080 tcp:18080              # localhost de la tablette -> serveur du Mac
```

Ouvrir `http://localhost:18080` sur la tablette : `localhost` est un contexte sécurisé, donc le service worker
et le mode hors-ligne fonctionnent sans HTTPS. Le code de connexion est lu dans `server/var/mail.log`.
Pour repartir d'un service worker vide, utiliser un autre port (`adb reverse tcp:18081 tcp:18080`).
