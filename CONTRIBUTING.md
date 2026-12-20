# Contribuer

- Commits au format [Conventional Commits](https://www.conventionalcommits.org/) (`feat(app): …`, `fix(server): …`, `docs: …`).
- Avant toute PR : `cd app && npm test && npm run build`, et `cd server && vendor/bin/phpunit`.
- Pas de donnée personnelle dans le dépôt (jeux de test fictifs uniquement), pas de secret : voir `server/.env.example`.
- Toute évolution du schéma passe par une nouvelle migration `server/migrations/NNN_*.sql` (on ne modifie jamais une migration déjà publiée).
