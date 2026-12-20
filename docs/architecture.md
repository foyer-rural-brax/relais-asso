# Architecture

Point de départ : le [cahier des charges](cahier-des-charges.md). Les choix et leurs raisons sont dans les [décisions d'architecture](decisions/README.md) ; cette page en donne la vue d'ensemble.

```
 Peps'up (API, lecture seule)
        │  cron nocturne : server/bin/pepsup-sync.php
        ▼
 ┌──────────────────────── Serveur PHP 8.5 (hébergement du foyer) ───────────────────────┐
 │  public/index.php  →  Kernel (routes /api/*)  →  AuthService · SyncService            │
 │  SQLite (server/var/relais.sqlite, mode WAL)         admin PHP (à venir)             │
 └────────────────────────────────────────────▲──────────────────────────────────────────┘
                                              │  JSON + cookie HttpOnly (même origine)
 ┌────────────────────────────────────────────┴──────────────────────────────────────────┐
 │  PWA Vue 3 : Dexie (IndexedDB) ← lecture/écriture locale ; file d'envoi (outbox)      │
 └───────────────────────────────────────────────────────────────────────────────────────┘
```

## Choix structurants (résumé)

- **Offline-first.** L'app lit et écrit dans IndexedDB. Chaque modification est ajoutée à une *outbox* puis envoyée à `POST /api/sync/push`. Les ids sont des UUID générés par le client : le rejeu est sans effet (idempotence). `GET /api/sync/pull` renvoie le référentiel visible par l'utilisateur.
- **Un seul sens depuis Peps'up.** Peps'up → serveur → appli. Les présences ne remontent jamais vers Peps'up.
- **Même origine.** La PWA est servie par le serveur PHP (dossier `public/`) : cookie `HttpOnly; SameSite=Strict`, pas de CORS. Le build `app/dist` est copié dans `server/public/`.
- **PHP pur.** Pas de framework : peu de code, reprise facile par des bénévoles. Autoload PSR-4 via Composer, un seul paquet de dev (PHPUnit).
- **SQLite.** Un fichier, sauvegarde par simple copie. Migrations SQL numérotées appliquées automatiquement.

Raisons et alternatives : [0002](decisions/0002-php-pur.md) à [0007](decisions/0007-donnees-minimales.md).

## Modèle de données

`users` · `activities` · `activity_users` (qui anime quoi) · `members` (inscrits : nom, prénom) · `meetings` (séances, exposées comme `sessions` dans l'API) · `attendances` (une ligne par inscrit et par séance). Auth : `login_codes`, `devices`, `auth_throttle`. Détail : `server/migrations/`.

## Rôles

`animateur` (ses activités) · `correspondant` (activités qu'il suit) · `admin` (tout).

## Flux de données

1. **Peps'up → serveur** (nuit, ou à la demande) : `PepsupClient` lit les contacts, `ContactMapper` ne garde que identifiant, nom, prénom, e-mail ; activités, inscrits et animateurs sont mis à jour. En cas d'échec, les données précédentes restent.
2. **Serveur → appareil** (`GET /api/sync/pull`) : l'utilisateur reçoit **uniquement** ses activités (l'administrateur : toutes), avec inscrits, séances et présences, stockés dans IndexedDB.
3. **Pointage** : l'animateur ouvre sa séance (date proposée), coche, valide. L'application écrit dans IndexedDB, met l'action dans la file d'envoi, et l'interface se met à jour sans attendre le réseau.
4. **Appareil → serveur** (`POST /api/sync/push`) : la file est rejouée ; le serveur vérifie le périmètre de chaque élément, applique (idempotent) et renvoie les rejets. Séances : `session.upsert` ; présences : `attendance.upsert`.
5. **Serveur → animateurs** (à venir) : un cron hebdomadaire repère les séances prévues sans appel et envoie la relance.

## Conception de la présence

- Une **séance** (`meetings`, exposée comme `sessions`) est unique par activité et par date. Une séance annulée est une séance sans présences, marquée comme telle (à ajouter).
- Une **présence** est unique par séance et par inscrit (`UNIQUE (meeting_id, member_id)`) : renvoyer la même ligne la met à jour.
- Les inscrits d'une séance sont ceux de l'activité au moment de l'appel ; l'historique ne bouge plus ensuite, même si Peps'up change (cahier § 7). Les inscrits qui quittent l'activité doivent donc être **conservés** (désactivés), non supprimés : à traiter dans la synchronisation Peps'up.
- Les **non-inscrits présents** (cahier § 11) s'ajouteront à la séance sous forme de ligne libre avec commentaire, sans entrer dans le référentiel.
- Les droits sont vérifiés **côté serveur** à chaque lecture et écriture (`canAccess`) ; la PWA n'est qu'une commodité.

## Hébergement visé

VPS du foyer géré par le président : PHP **8.5.14** disponible par site (le défaut du serveur reste 8.2 pour les autres sites). Reste à confirmer : extension `pdo_sqlite`, cron, envoi d'e-mails, sous-domaine et HTTPS. Voir [deploiement.md](deploiement.md).

## À venir

Administration PHP (tableau de bord, configuration, relances), écran de pointage, correction et trace des modifications, export, sauvegardes, puis communication avec le CA et suivi des demandes. État détaillé par rapport au cahier : [§ 12](cahier-des-charges.md#12-état-davancement).
