# Relais Asso — contexte pour les agents IA

Source unique de vérité pour Claude Code, Copilot, etc. Ne pas dupliquer ailleurs.

- Produit : PWA des animateurs/référents d'une association (feuilles de présence hors-ligne d'abord). Licence AGPL-3.0-or-later.
- `app/` : Vue 3 + Vite + TS + Pinia + Dexie. Tests : `npm test`. Build : `npm run build`.
- `server/` : PHP 8.5 **pur** (pas de framework), SQLite/PDO, PSR-4 (`RelaisAsso\`). Tests : `vendor/bin/phpunit`.
- Connecteur Peps'up : `server/connectors/pepsup/` (lecture seule ; ne garder que id, nom, prénom, e-mail).
- Cahier des charges : `docs/cahier-des-charges/`. Architecture : `docs/technique/architecture.md`. Authentification : `docs/technique/authentification.md`. Décisions : `docs/technique/decisions/`.
- Planification : issues et Project GitHub, procédure et règles pour les agents dans `docs/planification.md` (un agent assigne au mainteneur qui le sollicite les tickets sur lesquels il travaille et met leur statut à jour sans redemander ; il ne crée ni ne ferme rien sans demande explicite).
- Interface : chaque écran de `app/` doit être fonctionnel et optimisé sur téléphone (format de référence), tablette et ordinateur (cahier § 11). Un écran avec un lien de retour le déclare avec `PageHead.vue`, qui garde retour et titre visibles au défilement.
- Développement de l'interface : la vérifier sur la tablette Android, format téléphone simulé compris (procédure dans `docs/developpement.md`).
- Règles : français partout (code en anglais, docs/commits en français) ; Conventional Commits ; migrations SQL append-only à partir de la première mise en service (jusque-là `001_init.sql` peut être réécrite ; voir [0012](../docs/technique/decisions/0012-migrations-natives-et-sauvegardes.md)) ; aucune donnée personnelle ni secret dans le dépôt.
