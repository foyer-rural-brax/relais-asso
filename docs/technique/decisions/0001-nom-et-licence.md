# 0001 — Nom *Relais Asso* et licence AGPL-3.0

- **Statut** : Acceptée
- **Date** : 2026-12-18

## Contexte

L'application s'adresse aux animateurs et référents d'activité d'une association ; les feuilles de présence sont le premier objet, d'autres fonctions suivront (communication avec le CA, suivi des demandes). Elle doit pouvoir servir à d'autres associations que le Foyer Rural de Brax, donc ne pas porter son nom. Le cahier des charges l'appelle « FRB Présences », nom adapté au seul foyer et à la seule feuille de présence.

## Décision

- Nom **Relais Asso** (dépôt `relais-asso`) : neutre, extensible au-delà de la présence, trouvable. Plusieurs noms ont été écartés : *animo* (ne convenait pas), *tamtam* et *cordée* (écartés après recherche de noms existants).
- Licence **AGPL-3.0-or-later** : le code reste libre, y compris quand il est proposé comme service en ligne ; une association qui l'héberge et le modifie doit republier ses modifications.
- « FRB Présences » reste le nom du déploiement du foyer.

## Conséquences

- Tout le texte public (interface, docs) doit rester générique : le nom du foyer n'apparaît que dans la configuration et la documentation de déploiement.
- Toute dépendance doit être compatible AGPL.
