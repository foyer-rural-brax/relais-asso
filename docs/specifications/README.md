# Spécifications

> **En cours de rédaction** (la page [acteurs et utilisateurs](acteurs.md) est écrite, la [synchronisation](synchronisation-pepsup.md) est validée, le [pointage](pointage.md) est en brouillon). Ce dossier reçoit les spécifications fonctionnelles détaillées : le comportement attendu de chaque fonction (écrans, règles métier, cas limites, critères d'acceptation), précis assez pour développer et tester.

Elles découlent du [cahier des charges](../cahier-des-charges/README.md) (le *quoi*, à haut niveau) et s'appuient sur la [documentation technique](../technique/README.md) (le *comment*). Les écrans définitifs seront validés avec les animateurs.

## Spécifications prévues

Une page par fonction, dans l'ordre où on les développe, chacune liée au paragraphe du cahier qu'elle détaille :

| Spécification | Cahier | Points à préciser |
|---|---|---|
| [Acteurs et utilisateurs](acteurs.md) | § 3, § 9, § 11 | *rédigée* : rôles par activité, droits, points ouverts |
| [Pointage d'une séance](pointage.md) | § 3, annexe A | *brouillon*, à valider avec un animateur |
| Correction et annulation d'une séance | § 3, § 7 | délai de correction, trace des modifications, séance annulée |
| Non-inscrits présents | § 3, § 11 | saisie, commentaire, destinataires |
| Export de la liste des adhérents | § 3 | champs (e-mail, téléphone), droits, données personnelles |
| [Synchronisation Peps'up](synchronisation-pepsup.md) | § 8 | *validée* : connecteurs, automatique et manuel, départs, échecs |
| Tableau de bord administrateur | § 4, annexe B | indicateurs, états d'une activité, filtres, exports |
| Relances automatiques | § 5 | calendrier, vacances, fréquence par activité, historique |
| Configuration | § 6, annexe C | activités suivies, affectations, planning, modèles de messages |
| Archivage et conservation | § 7 | durée, règles de correction, RGPD |
| [Export vers Google Sheets](export-google-sheets.md) | hors cahier | *brouillon*, provisoire, pour le pilote |

## Gabarit d'une spécification

1. **Objectif** et utilisateurs concernés (rôle).
2. **Cahier des charges** : paragraphes détaillés.
3. **Comportement** : scénario nominal, puis cas particuliers et erreurs (hors-ligne, droits, données absentes).
4. **Écrans** : maquette ou capture, états (vide, chargement, erreur).
5. **Données** : tables et champs utilisés, validations.
6. **Critères d'acceptation** : liste de vérifications testables.
7. **Décisions liées** : renvoi vers les [décisions d'architecture](../technique/decisions/README.md).
