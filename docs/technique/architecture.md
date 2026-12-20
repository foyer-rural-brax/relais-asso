# Architecture

Point de départ : le [cahier des charges](../cahier-des-charges/README.md). Les choix et leurs raisons sont dans les [décisions d'architecture](decisions/README.md) ; cette page en donne la vue d'ensemble.

```mermaid
flowchart TB
    pepsup["Peps'up<br/>API en lecture seule"]
    subgraph serveur["Serveur du foyer — PHP 8.5"]
        direction TB
        cron["Cron nocturne<br/>bin/pepsup-sync.php"]
        index["public/index.php"] --> kernel["Kernel<br/>routes /api/*"]
        kernel --> auth["AuthService"]
        kernel --> sync["SyncService"]
        admin["Administration PHP<br/>(à venir)"]
        db[("SQLite<br/>var/relais.sqlite")]
        cron --> db
        auth --> db
        sync --> db
        admin --> db
    end
    subgraph appareil["Appareil de l'animateur — PWA Vue 3"]
        direction TB
        ui["Écrans Vue"] <--> idb[("IndexedDB<br/>Dexie")]
        idb --> outbox["File d'envoi<br/>(outbox)"]
    end
    brevo["Brevo<br/>envoi des e-mails"]
    pepsup -- "contacts, groupes" --> cron
    auth -- "codes de connexion, relances" --> brevo
    outbox -- "POST /api/sync/push" --> kernel
    kernel -- "GET /api/sync/pull" --> idb
```

*Même origine* : la PWA est servie par le serveur PHP, le cookie de session est `HttpOnly`. *Un seul sens* depuis Peps'up : les présences ne remontent jamais vers lui.

## Choix structurants (résumé)

- **Offline-first.** L'app lit et écrit dans IndexedDB. Chaque modification est ajoutée à une *outbox* puis envoyée à `POST /api/sync/push`. Les ids sont des UUID générés par le client : le rejeu est sans effet (idempotence). `GET /api/sync/pull` renvoie le référentiel visible par l'utilisateur.
- **Un seul sens depuis Peps'up.** Peps'up → serveur → appli. Les présences ne remontent jamais vers Peps'up.
- **Même origine.** La PWA est servie par le serveur PHP (dossier `public/`) : cookie `HttpOnly; SameSite=Strict`, pas de CORS. Le build `app/dist` est copié dans `server/public/`.
- **PHP pur.** Pas de framework : peu de code, reprise facile par des bénévoles. Autoload PSR-4 via Composer, un seul paquet de dev (PHPUnit).
- **SQLite.** Un fichier, sauvegarde par simple copie. Migrations SQL numérotées appliquées automatiquement.

Raisons et alternatives : [0002](decisions/0002-php-pur.md) à [0007](decisions/0007-donnees-minimales.md).

## Modèle de données

```mermaid
erDiagram
    users ||--o{ devices : "possède"
    users ||--o{ login_codes : "reçoit"
    users ||--o{ activity_users : "anime ou suit"
    activities ||--o{ activity_users : "est animée par"
    activities ||--o{ members : "compte"
    activities ||--o{ meetings : "tient"
    meetings ||--o{ attendances : "contient"
    members ||--o{ attendances : "est pointé"

    users {
        text id PK
        text email UK
        text first_name
        text last_name
        text role "animateur, correspondant, admin"
        text pepsup_id
        int active
    }
    activities {
        text id PK
        text name
        text category
        text pepsup_ref
    }
    members {
        text id PK
        text activity_id FK
        text first_name
        text last_name
        text pepsup_id
    }
    meetings {
        text id PK
        text activity_id FK
        text date "unique par activité"
        text created_by FK
    }
    attendances {
        text id PK
        text meeting_id FK
        text member_id FK
        int present "unique par séance et inscrit"
        text updated_at
    }
    devices {
        int id PK
        text user_id FK
        text token_hash UK
        text expires_at
        text revoked_at
    }
    login_codes {
        int id PK
        text user_id FK
        text code_hash
        text expires_at
        int attempts
    }
```

`auth_throttle` (limitation de débit, clé = e-mail ou IP) n'a pas de relation. Les identifiants des tables métier sont des UUID. Détail : `server/migrations/`.

## Rôles

`animateur` (ses activités) · `correspondant` (activités qu'il suit) · `admin` (tout).

## Flux de données

```mermaid
sequenceDiagram
    autonumber
    participant P as Peps'up
    participant S as Serveur PHP
    participant A as PWA (IndexedDB)
    actor N as Animateur

    Note over P,S: chaque nuit, ou à la demande
    S->>P: lit contacts et groupes
    P-->>S: données de référence
    S->>S: ne garde que id, nom, prénom, e-mail

    A->>S: GET /api/sync/pull
    S-->>A: ses activités, inscrits, séances, présences
    N->>A: coche les absents, valide l'appel
    A->>A: écrit en local et ajoute à la file d'envoi
    Note over N,A: fonctionne sans réseau
    A->>S: POST /api/sync/push (file rejouée)
    S->>S: vérifie le périmètre, applique, idempotent
    S-->>A: éléments appliqués et rejetés
    A->>A: retire de la file ce qui est traité
```

En cas d'échec de la synchronisation avec Peps'up, les données précédentes restent. Les relances aux animateurs (cron hebdomadaire sur les séances sans appel) sont à venir.

## Conception de la présence

- Une **séance** (`meetings`, exposée comme `sessions`) est unique par activité et par date. Une séance annulée est une séance sans présences, marquée comme telle (à ajouter).
- Une **présence** est unique par séance et par inscrit (`UNIQUE (meeting_id, member_id)`) : renvoyer la même ligne la met à jour.
- Les inscrits d'une séance sont ceux de l'activité au moment de l'appel ; l'historique ne bouge plus ensuite, même si Peps'up change (cahier § 7). Les inscrits qui quittent l'activité doivent donc être **conservés** (désactivés), non supprimés : à traiter dans la synchronisation Peps'up.
- Les **non-inscrits présents** (cahier § 11) s'ajouteront à la séance sous forme de ligne libre avec commentaire, sans entrer dans le référentiel.
- Les droits sont vérifiés **côté serveur** à chaque lecture et écriture (`canAccess`) ; la PWA n'est qu'une commodité.

## Hébergement visé

VPS du foyer géré par le président : PHP **8.5.14** disponible par site (le défaut du serveur reste 8.2 pour les autres sites). Les e-mails partent par Brevo ([0010](decisions/0010-envoi-des-e-mails-brevo.md)). Reste à confirmer : extension `pdo_sqlite`, cron, sous-domaine et HTTPS, ajout des enregistrements DNS du domaine d'envoi. Voir [deploiement.md](../deploiement.md).

## À venir

Administration PHP (tableau de bord, configuration, relances), écran de pointage, correction et trace des modifications, export, sauvegardes, puis communication avec le CA et suivi des demandes. État détaillé par rapport au cahier : [§ 12](../cahier-des-charges/README.md#12-état-davancement).
