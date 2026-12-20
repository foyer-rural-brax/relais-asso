# Architecture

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

## Choix structurants

- **Offline-first.** L'app lit et écrit dans IndexedDB. Chaque modification est ajoutée à une *outbox* puis envoyée à `POST /api/sync/push`. Les ids sont des UUID générés par le client : le rejeu est sans effet (idempotence). `GET /api/sync/pull` renvoie le référentiel visible par l'utilisateur.
- **Un seul sens depuis Peps'up.** Peps'up → serveur → appli. Les présences ne remontent jamais vers Peps'up.
- **Même origine.** La PWA est servie par le serveur PHP (dossier `public/`) : cookie `HttpOnly; SameSite=Strict`, pas de CORS. Le build `app/dist` est copié dans `server/public/`.
- **PHP pur.** Pas de framework : peu de code, reprise facile par des bénévoles. Autoload PSR-4 via Composer, un seul paquet de dev (PHPUnit).
- **SQLite.** Un fichier, sauvegarde par simple copie. Migrations SQL numérotées appliquées automatiquement.

## Modèle de données

`users` · `activities` · `activity_users` (qui anime quoi) · `members` (inscrits : nom, prénom) · `meetings` (séances, exposées comme `sessions` dans l'API) · `attendances` (une ligne par inscrit et par séance). Auth : `login_codes`, `devices`, `auth_throttle`. Détail : `server/migrations/`.

## Rôles

`animateur` (ses activités) · `correspondant` (activités qu'il suit) · `admin` (tout).

## À venir

Administration PHP, rappels (e-mail / notifications), personnes non inscrites présentes, communication avec le CA, suivi des demandes.
