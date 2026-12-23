# 0009 — Pas de première version sur Google Apps Script

- **Statut** : Non retenue
- **Date** : 2026-12-17 (décidée en séance de travail, 19 h 30 – 20 h 30)

## Contexte

Pour démarrer sans hébergement, une v1 sur Google Apps Script (rattachée au compte Google du foyer, qui possède les formulaires actuels) avait été proposée le 13 décembre 2026 : gratuite, **cohabitation avec les formulaires** pendant la migration activité par activité, rappels possibles dès maintenant sur les formulaires existants.

## Décision

Non retenue, décidée lors de la séance de travail du jeudi 17 décembre 2026.

**Raison principale : il n'y aura pas de mise en production avant septembre 2027**, pour la saison 2027-2028. Une v1 rapide n'a donc pas de raison d'être : son intérêt était de démarrer tout de suite et de faire cohabiter les deux systèmes pendant la transition, et il n'y aura **pas de fonctionnement avec les deux systèmes**. Les formulaires Google actuels continuent jusqu'à la bascule.

Raisons secondaires : le président n'est pas favorable à Apps Script, et les « briques de base » (serveur PHP, SQLite, PWA, API Peps'up) sont validées. L'hébergement existe (VPS du foyer, PHP 8.5.14 disponible).

On construit directement la solution cible, avec le temps de la faire correctement.

## Conséquences

- **Une seule bascule**, à la rentrée de septembre 2027 : tous les animateurs passent à l'application en même temps. Pas de migration activité par activité, pas de passerelle ni d'import des réponses des formulaires pendant la transition. Exception proposée pour le pilote : [0018](0018-export-vers-google-sheets-pendant-le-pilote.md), export à sens unique vers Google Sheets.
- Le calendrier laisse près de neuf mois : pour concevoir avec les animateurs, tester sur de vraies activités en pilote, et finaliser les relances et le tableau de bord avant la saison. La v1 du backlog (« pointage hors-ligne ») est donc un jalon de développement, pas une date de mise en service.
- Le travail dépend peu de l'urgence mais beaucoup de la **clé d'API Peps'up** et de la validation des groupes dynamiques : à sécuriser tôt, car la saison 2027-2028 y est liée.
- À trancher plus tard : que devient l'historique des formulaires de la saison en cours (archivage simple, ou import).
- L'idée des **rappels aux animateurs sur les formulaires actuels** reste utilisable séparément pour la saison 2026-2027 ; elle n'est pas dans ce dépôt.
- L'hébergement et les accès au VPS sont gérés par le président ; la documentation de déploiement doit lui permettre de tout refaire seul.
