# Documentation

Point d'entrée de la documentation de Relais Asso. Chaque dossier répond à une question différente.

| Dossier ou fichier | Question | Contenu |
|---|---|---|
| [cahier-des-charges/](cahier-des-charges/README.md) | **Quoi, et pourquoi ?** | Le besoin exprimé par le foyer (version 1.2), ses maquettes, les compléments retenus et l'état d'avancement |
| [specifications/](specifications/README.md) | **Quel comportement exact ?** | Spécifications fonctionnelles détaillées, une par fonction. *En cours* : acteurs et utilisateurs rédigée |
| [technique/](technique/README.md) | **Comment est-ce construit ?** | Architecture, modèle de données, authentification, connecteur Peps'up |
| [technique/decisions/](technique/decisions/README.md) | **Pourquoi ce choix ?** | Décisions d'architecture (ADR) et leur méthodologie |
| [planification.md](planification.md) | Comment planifier et suivre le travail ? | Issues, epics, stories, tâches, jalons, Project et Board, cycle de vie d'un ticket |
| [developpement.md](developpement.md) | Comment développer ? | Installation sous macOS, Linux et Windows, lancement, tests, tablette Android |
| [deploiement.md](deploiement.md) | Comment mettre en ligne ? | Hébergement, installation, cron, mise à jour de la base, sauvegarde et restauration |
| [publication.md](publication.md) | Comment publier une version ? | CalVer, workflow *Release* |

À la racine du dépôt : [README](../README.md) (présentation) et [CONTRIBUTING](../CONTRIBUTING.md) (comment contribuer : hooks, commits, pull requests).

## Du besoin au code

```mermaid
flowchart LR
    cdc["Cahier des charges<br/>le besoin"] --> spec["Spécifications<br/>le comportement"]
    spec --> tech["Documentation technique<br/>la conception"]
    tech --> code["Code et tests<br/>app/ et server/"]
    dec["Décisions<br/>les raisons des choix"] -.-> tech
    dec -.-> spec
```

Le cahier fixe l'objectif, les spécifications précisent le comportement attendu, la documentation technique décrit la solution, et les décisions gardent la trace des choix qui ont écarté d'autres options.

## Par où commencer

- **Comprendre le projet** : le [README](../README.md), puis le [cahier des charges](cahier-des-charges/README.md).
- **Comprendre le code** : [architecture](technique/architecture.md), puis les [décisions](technique/decisions/README.md).
- **Contribuer** : [CONTRIBUTING](../CONTRIBUTING.md), [planification](planification.md), puis [développement](developpement.md).
- **Reprendre l'exploitation** : [déploiement](deploiement.md) et [publication](publication.md).

## Règles

- Un sujet = un seul endroit : on renvoie par un lien plutôt que de recopier.
- La documentation est en français ; les noms de fichiers sont en minuscules, sans accent.
- Les schémas sont en [Mermaid](https://mermaid.js.org) (rendu nativement par GitHub) ; pas de capture quand un schéma suffit.
- Pas de donnée personnelle ni de secret : le dépôt est public.
