# Décisions d'architecture

Une décision = un fichier court : contexte, décision, conséquences. On ne réécrit pas une décision acceptée : on en ajoute une nouvelle qui la remplace (statut *Remplacée par …*).

| N° | Décision | Statut |
|---|---|---|
| [0001](0001-nom-et-licence.md) | Nom *Relais Asso* et licence AGPL-3.0 | Acceptée |
| [0002](0002-php-pur.md) | Serveur en PHP 8.5 pur, sans framework | Acceptée |
| [0003](0003-sqlite.md) | SQLite plutôt que MySQL | Acceptée (écart au cahier des charges) |
| [0004](0004-pwa-hors-ligne.md) | PWA hors-ligne d'abord (Vue, Dexie, file d'envoi) | Acceptée |
| [0005](0005-meme-origine.md) | PWA servie par le serveur PHP (même origine) | Acceptée |
| [0006](0006-authentification.md) | Authentification sans mot de passe, code par e-mail | Acceptée, TOTP admin à faire |
| [0007](0007-donnees-minimales.md) | Peps'up maître, lecture seule, données minimales | Acceptée |
| [0008](0008-depot-unique-et-conventions.md) | Dépôt unique, CI, hooks, Conventional Commits, CalVer | Acceptée |
| [0009](0009-pas-d-apps-script.md) | Pas de v1 sur Google Apps Script | Non retenue |

Gabarit : copier [0000-gabarit.md](0000-gabarit.md).
