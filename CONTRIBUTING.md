# Contribuer

## Mise en place (une fois)

Le projet se développe aussi bien sous **macOS, Linux que Windows**. Il faut Git, Node 26 (`.nvmrc`), PHP 8.5 avec Composer
(voir [docs/developpement.md](docs/developpement.md)) et l'outil `pre-commit`, qui est un paquet Python.

Installer `pre-commit` (une seule des méthodes) :

| Système | Commande |
|---|---|
| Tous (recommandé) | `pipx install pre-commit` ou `pip install --user pre-commit` (Python 3.9+) |
| macOS | `brew install pre-commit` |
| Linux | `pipx install pre-commit`, ou le gestionnaire de paquets de la distribution (`apt`, `dnf`, `pacman`…) |
| Windows | `py -m pip install --user pre-commit` (ou `pipx`, ou `winget install Python.Python.3.13` puis la commande ci-dessus) |

Puis, à la racine du dépôt, sur tous les systèmes :

```bash
pre-commit install --install-hooks
```

**Windows** : installer [Git for Windows](https://gitforwindows.org) (il fournit `bash`, que les hooks `scripts/*.sh` utilisent)
et lancer les commandes depuis Git Bash ou PowerShell. WSL 2 fonctionne aussi et se comporte comme Linux.
Les fins de ligne sont forcées en LF par `.gitattributes`, pour que les scripts shell restent exécutables.
Semgrep n'est pas pris en charge nativement sous Windows : si le hook échoue, travailler dans WSL 2, ou laisser la CI faire
la passe SAST (le job `hooks` la rejoue sur chaque pull request).

Les hooks s'exécutent à chaque `git commit` et bloquent :
- **les secrets** (clés d'API, jetons, mots de passe) : [gitleaks](https://github.com/gitleaks/gitleaks) et détection de clés privées ;
- **les failles courantes** (SAST rapide sur les fichiers modifiés PHP / JS / TS / Vue) : [Semgrep](https://semgrep.dev) ;
- **les messages de commit** qui ne suivent pas Conventional Commits ;
- les fichiers trop gros (> 500 Ko), conflits oubliés, YAML/JSON invalides.

La CI refait les mêmes contrôles : un hook contourné (`--no-verify`) ne passera pas la pull request.
Faux positif légitime : `# nosemgrep: <règle>` sur la ligne, ou `# gitleaks:allow`, avec une justification en commentaire.

## Parcours d'une contribution

```mermaid
flowchart LR
    br["Branche<br/>feat/..., fix/..., docs/..."] --> co["git commit"]
    co --> hk{"Hooks pre-commit<br/>secrets, SAST, message"}
    hk -- "refus" --> co
    hk -- "ok" --> pr["Pull request"]
    pr --> ci{"CI : app, server,<br/>hooks, commits"}
    ci -- "échec" --> co
    ci -- "vert" --> mg["Fusion par rebase<br/>historique linéaire"]
    mg --> rl["Publication CalVer<br/>(workflow Release)"]
```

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

## Planifier le travail

Le travail est suivi dans les **Issues** GitHub et le **Project** de l'organisation, à trois niveaux :

| Niveau | Ticket | Exemple |
|---|---|---|
| Epic | modèle *Epic*, label `epic` | « Pointage d'une séance » (une fonction du cahier des charges) |
| User story | modèle *User story*, sous-ticket de l'epic | « En tant qu'animateur, je … afin de … », avec critères d'acceptation |
| Tâche | modèle *Tâche*, sous-ticket de la story (ou de l'epic si transverse) | « Écran `AppelView` », « endpoint push des présences » |

Une story ou une tâche donne une branche et une pull request dont la description contient `Closes #n` : le ticket se ferme à la fusion. Les stories renvoient vers le cahier des charges et vers la page de `docs/specifications/` qui les détaille. Labels : type (`epic`, `story`, `tâche`, `bug`), zone (`app`, `server`, `pepsup`, `admin`, `docs`, `ci`), priorité, et `bloqué` quand on attend un tiers.

Fonctionnement du Project, du Board (statuts, vues, automatismes), création de tickets et commandes `gh` : [docs/planification.md](docs/planification.md).

## Avant toute PR

- `cd app && npm test && npm run build` et `cd server && vendor/bin/phpunit`.
- Pas de donnée personnelle dans le dépôt (jeux de test fictifs uniquement), pas de secret : voir `server/.env.example`.
- Toute évolution du schéma passe par une nouvelle migration `server/migrations/NNN_*.sql` : on ne modifie jamais une migration déjà publiée, et le migrateur refuse sinon (empreinte, [0012](docs/technique/decisions/0012-migrations-natives-et-sauvegardes.md)). Avant la première mise en service, `001_init.sql` peut encore être modifiée : supprimer alors `server/var/relais.sqlite*` pour recréer la base. Une sauvegarde est faite automatiquement avant chaque migration d'une base en service.
