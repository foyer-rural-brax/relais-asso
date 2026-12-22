# 0018 — Export des appels vers Google Sheets pendant le pilote

- **Statut** : Proposée
- **Date** : 2026-12-22

## Contexte

Des activités pilotes essaient l'application pendant la saison 2026-2027, alors que le foyer suit la fréquentation dans les feuilles de réponses de ses formulaires Google. Sans reprise, ce suivi aurait un trou pour chaque activité pilote, ou les animateurs saisiraient deux fois.

[0009](0009-pas-d-apps-script.md) exclut tout fonctionnement avec les deux systèmes et toute passerelle avec les formulaires. Cette décision y fait une exception, limitée au pilote.

## Décision

**Le serveur recopie les appels des activités pilotes dans Google Sheets**, à sens unique : rien n'est lu dans les feuilles pour alimenter l'application.

- La base de l'application fait foi. Une correction faite dans la feuille est écrasée.
- Chaque activité pilote a **son propre onglet**, réécrit en entier à partir de la base. Les onglets de réponses des formulaires ne sont jamais touchés.
- L'envoi est périodique (cron), en PHP ([0002](0002-php-pur.md)), par l'API Google Sheets avec un **compte de service**. Pas d'Apps Script.
- L'export s'arrête et son code est retiré à la bascule de septembre 2027.

Le détail est dans la [spécification](../../specifications/export-google-sheets.md).

## Conséquences

- Les animateurs pilotes ne saisissent que dans l'application.
- Le compte du foyer partage les feuilles concernées avec le compte de service. Ce droit porte sur tout le classeur : la limite à un onglet est tenue par le code seul.
- Une clé Google s'ajoute aux secrets du serveur.
- Des noms d'adhérents, dont des mineurs, quittent le serveur vers le compte Google du foyer, qui les reçoit déjà par les formulaires.
- Le pilote suppose l'application hébergée, des comptes pour les équipes et la liste des inscrits (clé d'API Peps'up ou saisie de remplacement).
- À valider avec le président ; les activités pilotes restent à choisir.

## Alternatives écartées

- Double saisie (formulaire et application) : charge pour les animateurs, écarts entre les deux.
- Écrire dans les onglets de réponses : colonnes différentes selon les activités, risque d'abîmer l'historique.
- Export CSV à recopier à la main : une tâche de plus, souvent en retard.
- Apps Script qui interroge le serveur : écarté par [0009](0009-pas-d-apps-script.md), code hors du dépôt.
- Importer les réponses des formulaires dans l'application : sens inverse du besoin.
