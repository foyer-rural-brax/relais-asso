# 0002 — Serveur en PHP 8.5 pur, sans framework

- **Statut** : Acceptée
- **Date** : 2026-12-18

## Contexte

Le cahier des charges demande un serveur PHP. L'hébergement du foyer est un VPS géré par le président : PHP 8.2 par défaut, PHP 8.5.14 disponible par site, confirmé le 18 décembre 2026. La reprise du projet se fera par des bénévoles, sans équipe dédiée. Calendrier de support : la 8.4 reçoit ses dernières corrections le 31 décembre 2026 (sécurité jusqu'à fin 2028), la 8.5 est supportée jusqu'à fin 2029.

## Décision

- **PHP 8.5** (`composer.json` : `php >= 8.5`).
- **Pas de framework** : un point d'entrée (`public/index.php`), un `Kernel` qui route, des services (`AuthService`, `SyncService`, `Mailer`, `Migrator`, `Backup`), PDO. Autoload PSR-4 via Composer ; seule dépendance de développement : PHPUnit.
- Les tests tournent dans `php:8.5-cli` ; la CI utilise `setup-php` en 8.5.

## Conséquences

- Peu de code, peu de dépendances à surveiller, surface d'attaque réduite, déploiement par simple copie.
- On réécrit soi-même ce qu'un framework fournirait (routage, validation, CSRF). C'est acceptable à la taille du projet ; si l'administration grossit beaucoup, rouvrir la question.
- Le passage à PHP 8.6 (sorti en novembre 2026) se fera quand l'hébergement le proposera.
