# 0008 — Dépôt unique, CI, hooks et conventions

- **Statut** : Acceptée
- **Date** : 2026-12-20

## Contexte

Projet libre, repris à terme par d'autres bénévoles, avec des contributeurs sous macOS, Linux et Windows.

## Décision

- **Un seul dépôt** (`foyer-rural-brax/relais-asso`) : `app/` (PWA), `server/` (API, administration, connecteur Peps'up dans `server/connectors/pepsup/`), `docs/`.
- **Branche `main` protégée** : pull request obligatoire, contrôles `app`, `server`, `hooks` et `commits` requis et à jour, historique linéaire, pas de force-push. **Fusion par rebase uniquement** (pas de squash, pas de commit de merge).
- **Conventional Commits** vérifiés par un hook local et par la CI.
- **Versions CalVer** `AAAA.M.MICRO` (ex. `2026.12.0`), calculées depuis les tags par `scripts/next-version.sh` ; publication par le workflow manuel *Release*.
- **Hooks `pre-commit`** : gitleaks (secrets), Semgrep (SAST rapide), hygiène des fichiers. La CI rejoue les mêmes contrôles.
- **Dependabot** hebdomadaire (npm, composer, GitHub Actions), mises à jour mineures groupées ; les versions majeures sont revues à la main.
- **Node 26 LTS** (`.nvmrc`), PHP 8.5.

Détail : [CONTRIBUTING.md](../../../CONTRIBUTING.md), [publication](../../publication.md).

## Conséquences

- Un contributeur n'a besoin que de Git, Node, PHP/Composer et `pre-commit`.
- Un commit contourné (`--no-verify`) est rattrapé par la CI.
- Les fiches d'agent IA (`CLAUDE.md`, `.github/copilot-instructions.md`) renvoient toutes vers `.ai-agents/README.md`, source unique.
