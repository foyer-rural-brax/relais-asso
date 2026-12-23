# 0004 — PWA hors-ligne d'abord

- **Statut** : Acceptée
- **Date** : 2026-12-18

## Contexte

Les salles d'activité captent parfois mal. Le cahier des charges demande une application installable (PWA) sur Android et iPhone et dit qu'« une connexion au serveur reste nécessaire ». Les animateurs ne doivent pas perdre un appel faute de réseau.

## Décision

- **Vue 3 + Vite + TypeScript**, Pinia, vue-router ; **service worker** généré par `vite-plugin-pwa` (le cache ne touche jamais `/api/`).
- **Dexie (IndexedDB)** est la source de lecture de l'interface : les écrans lisent la base locale (`liveQuery`), jamais le réseau.
- **File d'envoi (outbox)** : chaque modification est écrite en local puis placée dans une file ; `POST /api/sync/push` la rejoue.
  - Les identifiants sont des **UUID générés par le client** : rejouer un envoi est sans effet (idempotence).
  - Le serveur répond avec les identifiants rejetés (hors périmètre) plutôt que d'échouer en bloc.
- **`GET /api/sync/pull`** renvoie le référentiel visible par la personne connectée (ses activités, créneaux, inscriptions, sessions, présences). Sans réseau, l'application continue sur les dernières données valides.
- **Conflits** : pour une même session et une même inscription, le dernier envoi reçu l'emporte (`attendances.updated_at`, horodatage serveur). Deux animateurs ou référents d'une même activité pointant en parallèle sont rares ; la trace des corrections (cahier § 7) garde la valeur remplacée, et l'expéditeur est prévenu quand il remplace une marque qu'il n'avait pas vue.
- **Synchronisation** : au lancement, après connexion, au retour du réseau ; l'état (en ligne, éléments en attente, dernière synchro, erreur) est visible dans l'en-tête.

## Conséquences

- Le pointage fonctionne sans réseau ; l'écart avec le cahier (« connexion nécessaire ») est une amélioration, pas une contrainte.
- iOS vide parfois le stockage d'une PWA inutilisée plusieurs semaines : l'état de synchronisation doit rester visible, et l'outbox ne doit pas rester vide de sens (alerte si des éléments restent en attente).
- Les données personnelles résident sur l'appareil de l'animateur : voir [0006](0006-authentification.md) (révocation) et [0007](0007-donnees-minimales.md).
- Piège connu : Dexie `orderBy('champ')` échoue si le champ n'est pas indexé ; trier en mémoire.
