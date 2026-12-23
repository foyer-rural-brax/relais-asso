# Décisions d'architecture

Ce dossier garde la mémoire des choix techniques et de conception : **pourquoi** le projet est fait ainsi, pas seulement comment. Une personne qui reprend le projet doit pouvoir comprendre un choix sans avoir assisté aux discussions, et savoir ce qu'il faudrait rouvrir pour le changer.

Format : *Architecture Decision Record* (ADR), une décision par fichier, court (une page).

## Quand écrire une décision

Écrire une décision quand le choix remplit au moins l'un de ces critères :

- il est **coûteux à défaire** (base de données, authentification, format de données, hébergement) ;
- il **s'écarte du cahier des charges** ou d'une décision précédente ;
- il **touche plusieurs parties** du projet (application, serveur, déploiement) ;
- il a donné lieu à **plusieurs options sérieuses**, et quelqu'un se demandera plus tard « pourquoi pas l'autre ? » ;
- il engage le **budget, les données personnelles ou la licence**.

Ne pas en écrire pour un détail local qu'un commentaire de code ou un message de commit explique, ni pour un choix qu'on change d'un commit à l'autre.

## Comment procéder

1. **Copier le gabarit** [0000-gabarit.md](0000-gabarit.md) en `NNNN-sujet-en-minuscules.md`, avec le numéro suivant (jamais réutilisé).
2. **Remplir** les rubriques :
   - *Contexte* : le problème, les contraintes (coût, bénévoles, RGPD, hébergement), les faits connus. Pas de solution ici ;
   - *Décision* : ce qu'on fait, à l'indicatif présent (« Le serveur utilise… ») ;
   - *Conséquences* : ce que ça apporte, ce que ça coûte, ce qui reste à faire ou à surveiller ;
   - *Alternatives écartées* : les autres options et la raison du refus, en une ligne chacune.
3. **Statut** `Proposée` et ouvrir une **pull request** : la discussion et la revue se font dans la PR, avec les personnes concernées (CA, développeurs). Le préfixe de commit est `docs(decisions): …`.
4. **Fusionner** quand l'accord est obtenu : le statut passe à `Acceptée`, la date est celle de l'accord. L'ajouter au tableau ci-dessous dans la même PR.
5. **Faire référence** à la décision depuis la documentation, le code ou la PR qui l'applique (`voir ADR 0003`), pour qu'on retrouve la raison depuis l'endroit où le choix se voit.

Une décision peut être prise avant d'être écrite (réunion, échange de mails) : on l'écrit alors dès que possible, avec sa vraie date et la source (« validé par mail le … »).

## Règles

- **Une décision acceptée ne se réécrit pas, à partir de la première mise en service.** Jusque-là (phase d'initialisation), on la **réécrit** pour qu'elle décrive l'état courant, sans garder l'historique des versions : Git le conserve. Ensuite, pour changer d'avis, on écrit une nouvelle décision qui explique pourquoi, et on passe l'ancienne à `Remplacée par NNNN` (c'est la seule modification permise sur l'ancienne, avec la correction de fautes ou de liens).
- **Statuts** : `Proposée` · `Acceptée` · `Remplacée par NNNN` · `Non retenue` (étudiée puis refusée, on la garde pour ne pas la rediscuter) · `Abandonnée` (devenue sans objet).
- **Écarts au cahier des charges** : toute décision qui s'en écarte le dit dans son statut et est signalée dans le [cahier](../../cahier-des-charges/README.md) à l'endroit concerné.
- **Honnêteté sur l'incertitude** : ce qui reste à vérifier ou à trancher figure dans *Conséquences*, pas passé sous silence.
- **Pas de secrets ni de données personnelles** : ces fichiers sont publics.
- **Court et daté** : une décision décrit l'état des connaissances à sa date ; après la première mise en service, les évolutions du code ne la mettent pas à jour.

## Liste des décisions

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
| [0010](0010-envoi-des-e-mails-brevo.md) | Envoi des e-mails par Brevo | Acceptée |
| [0011](0011-roles-par-activite-et-historique.md) | Créneaux, rôles par activité, identité unique, historique conservé | Acceptée |
| [0012](0012-migrations-natives-et-sauvegardes.md) | Migrations natives, sauvegarde avant migration, restauration | Acceptée |
| [0013](0013-api-auto-documentee-et-cles-d-api.md) | API auto-documentée (OpenAPI) et clés d'API pour les agents | Acceptée, MCP non fait |
| [0014](0014-nuxt-ui.md) | Nuxt UI pour l'interface de la PWA | Acceptée |
| [0015](0015-contact-familial.md) | Familles : un proche à contacter | Acceptée |
| [0016](0016-creneaux-hebdomadaires-et-cours-annules.md) | Créneaux hebdomadaires sans horaire et cours annulés | Acceptée |
| [0017](0017-preparation-de-la-saison.md) | Saisons : préparation et validation des créneaux | Acceptée |
| [0018](0018-export-vers-google-sheets-pendant-le-pilote.md) | Export des appels vers Google Sheets pendant le pilote | Proposée |
