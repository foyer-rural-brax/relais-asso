# Développement

Prérequis : Node 22+, PHP 8.5 + Composer (ou Docker).

```bash
# Serveur
cd server
composer install
cp .env.example .env            # APP_ENV=dev, MAIL_TRANSPORT=log : les codes sont écrits dans var/mail.log
php bin/migrate.php
php bin/create-user.php moi@exemple.fr Prénom Nom admin
php -S localhost:8080 -t public public/index.php
vendor/bin/phpunit

# Application
cd app
npm install
npm run dev                     # proxy /api -> http://localhost:8080
npm test && npm run build
```

Sans PHP local : `docker run --rm -v "$PWD/server":/app -w /app php:8.5-cli vendor/bin/phpunit`.
