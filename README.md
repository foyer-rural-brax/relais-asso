# Relais Asso

L'application des **animateurs et référents d'activité** d'une association : liste de leurs activités, **feuilles de présence** (utilisables hors-ligne), rappels, et plus tard communication avec le CA et suivi des demandes.

Conçue pour le Foyer Rural de Brax, mais **réutilisable par toute association** : le logiciel est libre (AGPL-3.0).

## Principes

- **PWA hors-ligne d'abord** : on peut pointer sans réseau, tout est synchronisé au retour de la connexion.
- **Coût d'exploitation nul** : un hébergement PHP mutualisé suffit, base SQLite, aucun service payant.
- **Données minimales** : nom et prénom des inscrits uniquement (RGPD, beaucoup de mineurs).
- **Source des adhérents : [Peps'up](https://pepsup.com)** (API en lecture seule) ; Relais Asso n'y écrit jamais.

## Contenu du dépôt

| Dossier | Rôle |
|---|---|
| `app/` | PWA : Vue 3, Vite, TypeScript, Pinia, Dexie (IndexedDB) |
| `server/` | Backend PHP 8.5 pur : API REST, SQLite, administration |
| `server/connectors/pepsup/` | Connecteur Peps'up (lecture seule) |
| `docs/` | [index](docs/README.md) : [cahier des charges](docs/cahier-des-charges/README.md), [documentation technique](docs/technique/README.md) (architecture, authentification, Peps'up, décisions), [spécifications](docs/specifications/README.md) (à écrire), développement, déploiement |

## Démarrer

Voir [docs/developpement.md](docs/developpement.md).

## Licence

[AGPL-3.0-or-later](LICENSE). Contributions bienvenues : [CONTRIBUTING.md](CONTRIBUTING.md).
