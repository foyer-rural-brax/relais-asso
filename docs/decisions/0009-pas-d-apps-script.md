# 0009 — Pas de première version sur Google Apps Script

- **Statut** : Non retenue
- **Date** : 2026-12-18

## Contexte

Pour démarrer sans hébergement, une v1 sur Google Apps Script (rattachée au compte Google du foyer, qui possède les formulaires actuels) avait été proposée : gratuite, cohabitation avec les formulaires pendant la migration, rappels possibles dès maintenant sur les formulaires existants.

## Décision

Non retenue : le président n'est pas favorable à Apps Script, et les « briques de base » validées après la réunion du 17 décembre 2026 sont un serveur PHP avec SQLite. L'hébergement existe (VPS du foyer, PHP 8.5 disponible). On construit directement la solution cible.

## Conséquences

- Pas de passerelle entre les réponses des formulaires et l'application : la migration se fait activité par activité, en demandant à chaque animateur de basculer.
- L'idée des **rappels aux animateurs sur les formulaires actuels** reste utilisable séparément si la bascule traîne ; elle n'est pas dans ce dépôt.
- L'hébergement et les accès au VPS sont gérés par le président ; la documentation de déploiement doit lui permettre de tout refaire seul.
