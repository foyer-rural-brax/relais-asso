# 0013 — API auto-documentée (OpenAPI) et clés d'API pour les agents

- **Statut** : Acceptée (serveur MCP non fait)
- **Date** : 2026-12-21

## Contexte

L'API sert la PWA, mais on veut aussi qu'un agent (assistant IA, script) puisse l'utiliser directement, sans lire le code. Il lui faut une description machine de l'API, et un moyen de s'authentifier qui ne passe pas par le code reçu par e-mail ([0006](0006-authentification.md)), inutilisable sans humain.

## Décision

- **OpenAPI 3.1 générée depuis le code.** Le `Kernel` déclare ses routes dans une table (méthode, chemin, résumé, schéma du corps, réponses) qui sert à la fois au routage et à la spécification : elle ne peut pas se désynchroniser. `GET /api/openapi.json` la sert ; `GET /api/docs` affiche Swagger UI (chargé depuis jsDelivr, version figée, contrôle SRI). Les deux sont publics : ils ne contiennent aucune donnée. Un test vérifie que chaque route est décrite et que chaque `$ref` existe.
- **Clés d'API** : jeton `ra_` + 256 bits aléatoires dans `Authorization: Bearer`, rattaché à une **personne** et donc à ses droits (administrateur ou rôles par activité, évalués à chaque requête : retirer ses rôles à la personne coupe aussi ses clés). Seul le hachage (HMAC avec `APP_SECRET`) est stocké ; le jeton n'est affiché qu'à la création.
- **Portée** `read` (requêtes GET seulement, défaut) ou `write`. Expiration facultative (365 jours par défaut), révocation immédiate.
- **Gestion en ligne de commande** (`php bin/api-key.php create|list|revoke`), pas par l'API : une clé ne peut pas en créer d'autres, et il n'y a pas encore d'écran d'administration.
- Un en-tête Bearer invalide est refusé (`401`) sans repli sur le cookie, pour que l'agent voie son erreur.

## Conséquences

- Un agent lit `/api/openapi.json`, puis appelle l'API avec sa clé ; aucune documentation à tenir à part.
- Une clé volée donne accès aux données de la personne jusqu'à révocation ou expiration : la donner à une personne dédiée au rôle limité (et en `read`) plutôt qu'à un administrateur. Pas de limitation de débit sur les clés (jetons de 256 bits non devinables).
- Swagger UI dépend d'un CDN : sans accès à Internet, la page ne s'affiche pas, mais `openapi.json` reste disponible.
- Le niveau d'accès reste celui de l'API de synchronisation (`/sync/pull`, `/sync/push`) : pas encore de routes de lecture dédiées (activités, présences d'une session…). Les ajouter au `Kernel` les documente d'office.
- Les clés ne sont pas listées dans une page d'administration (à faire avec l'administration).

## Alternatives écartées

- **Serveur MCP** : utile pour des clients qui ne parlent que MCP, mais un second composant à maintenir et à sécuriser. Il se construira plus tard comme une fine couche au-dessus de l'OpenAPI et des clés d'API, sans changer le serveur. Les agents qui lisent OpenAPI n'en ont pas besoin.
- **Spécification écrite à la main** : se désynchronise du code.
- **Réutiliser le cookie d'appareil** : lié à la connexion par e-mail et au navigateur.
