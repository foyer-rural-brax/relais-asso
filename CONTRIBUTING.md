# Contribuer

## Mise en place (une fois)

```bash
brew install pre-commit      # ou : pipx install pre-commit
pre-commit install --install-hooks
```

Les hooks s'exécutent à chaque `git commit` et bloquent :
- **les secrets** (clés d'API, jetons, mots de passe) : [gitleaks](https://github.com/gitleaks/gitleaks) et détection de clés privées ;
- **les failles courantes** (SAST rapide sur les fichiers modifiés PHP / JS / TS / Vue) : [Semgrep](https://semgrep.dev) ;
- **les messages de commit** qui ne suivent pas Conventional Commits ;
- les fichiers trop gros (> 500 Ko), conflits oubliés, YAML/JSON invalides.

La CI refait les mêmes contrôles : un hook contourné (`--no-verify`) ne passera pas la pull request.
Faux positif légitime : `# nosemgrep: <règle>` sur la ligne, ou `# gitleaks:allow`, avec une justification en commentaire.

## Messages de commit — Conventional Commits

```
type(scope): description à l'impératif présent, en français, sans majuscule initiale ni point final
```

Types : `feat` `fix` `docs` `refactor` `chore` `test` `style` `perf` `build` `ci` `revert`.
Scopes usuels : `app`, `server`, `pepsup`, `ci`, `docs`. Un `!` après le type signale un changement incompatible (`feat(server)!: …`).

Les pull requests sont fusionnées **par rebase** (historique linéaire, pas de squash) : chaque commit doit être
cohérent et correctement nommé, car c'est lui qui entre dans `main`.

## Versions — CalVer

Les versions suivent **`AAAA.M.MICRO`** (ex. `2026.12.0`, puis `2026.12.1`, puis `2027.1.0`) :
année et mois de publication (mois sans zéro initial, compatible semver), puis un compteur de publications du mois.
Voir [docs/publication.md](docs/publication.md).

## Avant toute PR

- `cd app && npm test && npm run build` et `cd server && vendor/bin/phpunit`.
- Pas de donnée personnelle dans le dépôt (jeux de test fictifs uniquement), pas de secret : voir `server/.env.example`.
- Toute évolution du schéma passe par une nouvelle migration `server/migrations/NNN_*.sql` (on ne modifie jamais une migration déjà publiée).
