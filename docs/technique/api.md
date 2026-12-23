# API et clés d'API

Pour l'application comme pour les agents et scripts. Décision : [0013](decisions/0013-api-auto-documentee-et-cles-d-api.md).

| URL | Contenu |
|---|---|
| `/api/openapi.json` | Spécification OpenAPI 3.1, générée depuis les routes du `Kernel` (source de vérité) |
| `/api/docs` | Swagger UI : explorer et essayer l'API (bouton *Authorize* : coller la clé) |

## Clés d'API

La personne doit exister et pouvoir se connecter (administrateur ou rôle sur une activité). Une clé a au plus ses droits.

```bash
cd server
php bin/api-key.php create agent@exemple.fr "Assistant de saisie" read 365   # read|write, jours (0 = sans expiration)
php bin/api-key.php list
php bin/api-key.php revoke 3
```

Le jeton (`ra_…`) n'est affiché qu'une fois. Utilisation :

```bash
curl -H "Authorization: Bearer ra_…" https://relais.exemple.org/api/sync/pull
```

- `read` : requêtes GET uniquement (`403` sinon) ; `write` : aussi `POST /api/sync/push`, `POST /api/activities/holidays` et `POST /api/activities/members.csv`.
- Révoquée, expirée ou sans droits (la personne a perdu ses rôles) : `401`.
- Prévoir une personne dédiée au rôle limité plutôt qu'une clé d'administrateur.

## Ajouter une route

Déclarer une `Route` dans `Kernel::routes()` (résumé, schéma du corps, réponses) et, si besoin, le schéma dans `OpenApi::schemas()`. `KernelTest` vérifie que la spec reste complète et cohérente.

## Hors périmètre

Serveur MCP (à construire au-dessus de l'OpenAPI), écran d'administration des clés.
