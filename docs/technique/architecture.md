# Architecture

Point de départ : le [cahier des charges](../cahier-des-charges/README.md). Les choix et leurs raisons sont dans les [décisions d'architecture](decisions/README.md) ; cette page en donne la vue d'ensemble.

```mermaid
flowchart TB
    pepsup["Peps'up<br/>API en lecture seule"]
    subgraph serveur["Serveur du foyer — PHP 8.5"]
        direction TB
        cron["Cron nocturne<br/>bin/pepsup-sync.php"]
        backup["Cron nocturne<br/>bin/db-backup.php"]
        index["public/index.php"] --> kernel["Kernel<br/>routes /api/*"]
        kernel --> auth["AuthService"]
        kernel --> sync["SyncService"]
        admin["Administration PHP<br/>(à venir)"]
        db[("SQLite<br/>var/relais.sqlite")]
        backups[("Sauvegardes<br/>var/backups")]
        cron --> db
        backup --> db
        db -. "VACUUM INTO" .-> backups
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

- **Offline-first.** L'app lit et écrit dans IndexedDB. Chaque modification est ajoutée à une *outbox* puis envoyée à `POST /api/sync/push`. Les ids sont des UUID générés par le client : le rejeu est sans effet (idempotence). `GET /api/sync/pull` renvoie le référentiel visible par l'utilisateur. Les réglages (`POST /api/activities/holidays`) ne passent pas par l’*outbox* : ils se font en ligne.
- **Un seul sens depuis Peps'up.** Peps'up → serveur → appli. Les présences ne remontent jamais vers Peps'up.
- **Même origine.** La PWA est servie par le serveur PHP (dossier `public/`) : cookie `HttpOnly; SameSite=Strict`, pas de CORS. Le build `app/dist` est copié dans `server/public/`.
- **PHP pur.** Pas de framework : peu de code, reprise facile par des bénévoles. Autoload PSR-4 via Composer, un seul paquet de dev (PHPUnit).
- **SQLite.** Un fichier. Sauvegarde cohérente à chaud (`VACUUM INTO`) et restauration par commande ; migrations SQL numérotées appliquées au démarrage, après sauvegarde, et annulées en bloc en cas d'erreur ([0012](decisions/0012-migrations-natives-et-sauvegardes.md)).

Raisons et alternatives : [0002](decisions/0002-php-pur.md) à [0007](decisions/0007-donnees-minimales.md), puis [0011](decisions/0011-roles-par-activite-et-historique.md) pour les rôles par activité et la conservation de l'historique, et [0012](decisions/0012-migrations-natives-et-sauvegardes.md) pour les migrations et sauvegardes.

## Modèle de données

> **Modèle des décisions [0011](decisions/0011-roles-par-activite-et-historique.md), [0015](decisions/0015-contact-familial.md), [0016](decisions/0016-creneaux-hebdomadaires-et-cours-annules.md) et [0017](decisions/0017-preparation-de-la-saison.md), défini dans `server/migrations/001_init.sql`.** Il évolue ensuite par ajout de migrations ([0012](decisions/0012-migrations-natives-et-sauvegardes.md)).

```mermaid
erDiagram
    people |o--o{ people : "est le contact de"
    people ||--o{ devices : "possède"
    people ||--o{ login_codes : "reçoit"
    people ||--o{ enrollments : "est inscrite"
    people ||--o{ activity_roles : "tient un rôle"
    seasons ||--o{ slots : "comprend"
    seasons ||--o{ activity_roles : "borne"
    activities ||--o{ slots : "se tient en"
    activities ||--o{ activity_roles : "a"
    slots ||--o{ enrollments : "compte"
    slots ||--o{ sessions : "tient"
    sessions ||--o{ attendances : "contient"
    enrollments ||--o{ attendances : "est pointée"
    sessions ||--o{ guest_attendances : "accueille"
    attendances ||--o{ attendance_history : "est corrigée"
    sessions |o--o| sessions : "rattrape"

    people {
        text id PK
        text external_id UK "outil du foyer ; vide avant rapprochement"
        text first_name
        text last_name
        text email UK "propre à la personne"
        text contact_id FK "proche à joindre, vide = elle-même"
        int is_admin "administrateur global"
        int active
    }
    activities {
        text id PK
        text name
        text recurrence "fixed ou weekly"
        text category
    }
    seasons {
        text id PK
        text label UK "ex. 2027-2028"
        text starts_on
        text ends_on
        text status "preparation, active ou closed"
    }
    slots {
        text id PK
        text activity_id FK
        text season_id FK
        text label "facultatif, ex. niveau 2"
        int weekday "1 (lundi) à 7 ; vide si activité weekly"
        text start_time "HH:MM ; vide si activité weekly"
        text end_time "HH:MM, après le début"
        text external_offer "produit relié, unique par saison"
        text status "proposed, approved, rejected"
        text review_comment
        text reviewed_by FK
    }
    enrollments {
        text id PK
        text slot_id FK
        text person_id FK
        text left_at "NULL = inscrite"
    }
    activity_roles {
        text season_id PK
        text activity_id PK
        text person_id PK
        text role PK "animateur, referent, correspondant"
    }
    sessions {
        text id PK
        text slot_id FK
        text date "unique par créneau ; lundi si activité weekly"
        text created_by FK
        text cancelled_at "renseigné = annulée"
        text cancel_reason
        int to_make_up
        text makes_up_session_id FK "séance rattrapée"
    }
    attendances {
        text id PK
        text session_id FK
        text enrollment_id FK
        text status "present, absent, no_class, cancelled"
        text made_up_on "rattrapage d'un cours annulé"
        text updated_at
    }
    guest_attendances {
        text id PK
        text session_id FK
        text first_name
        text last_name
        text comment
        text person_id FK "facultatif"
    }
    devices {
        int id PK
        text person_id FK
        text token_hash UK
        text expires_at
        text revoked_at
    }
    login_codes {
        int id PK
        text person_id FK
        text code_hash
        text expires_at
        int attempts
    }
```

`auth_throttle` (limitation de débit, clé = e-mail ou IP) n'a pas de relation. Les identifiants des tables métier sont des UUID. Détail : `server/migrations/`.

**Migrations et sauvegardes.** Le schéma évolue par migrations numérotées, appliquées d'elles-mêmes au démarrage après une sauvegarde cohérente de la base, contrôlées (empreintes, clés étrangères) et annulées en bloc en cas d'erreur. `bin/db-backup.php` et `bin/db-restore.php` sauvegardent et restaurent ; revenir en arrière = restaurer la sauvegarde d'avant et redéployer le code précédent. Voir [0012](decisions/0012-migrations-natives-et-sauvegardes.md) et [déploiement](../deploiement.md).

**Qui écrit quoi.** La synchronisation Peps'up écrit `people` et `enrollments`, à partir des produits reliés aux créneaux de la saison active. L'application écrit `seasons`, `activities`, `slots`, `activity_roles`, `sessions`, `attendances` et `guest_attendances` ; la base tient elle-même `attendance_history` (valeurs remplacées). La synchronisation ne touche jamais aux activités, aux créneaux ni aux rôles.

**Clés étrangères.** `ON DELETE RESTRICT` vers tout ce qui porte de l'historique (`enrollments`, `sessions`, `slots`, `activities`, `people`) ; `CASCADE` seulement pour `activity_roles`, `devices` et `login_codes`. `PRAGMA foreign_keys = ON` est requis à chaque connexion.

## Rôles

Les rôles dépendent de l'**activité** (voir [acteurs et utilisateurs](../specifications/acteurs.md)), sauf l'administrateur, global.

| Rôle | Portée | Inscrit à un créneau de l'activité | Droits |
|---|---|---|---|
| `animateur` | une activité | indifférent (à un, plusieurs ou aucun créneau) | déclare les présences |
| `referent` | une activité | en général oui, à un ou plusieurs créneaux (non obligatoire) | déclare les présences |
| `correspondant` | une activité | indifférent | lit les présences et les relances |
| `is_admin` | global | indifférent | lit tout et configure ; n'écrit pas les présences |

Un **inscrit simple** (aucun rôle) n'a pas de compte. Chaque activité a au moins un animateur ou un référent, et au moins un correspondant : contrôle applicatif et signalement, pas une contrainte SQL. Aucune règle d'inscription ne lie ces rôles aux créneaux.

## Flux de données

```mermaid
sequenceDiagram
    autonumber
    participant P as Peps'up
    participant S as Serveur PHP
    participant A as PWA (IndexedDB)
    actor N as Animateur

    Note over P,S: chaque nuit, ou à la demande
    S->>P: lit contacts et dossiers d'adhésion
    P-->>S: données de référence
    S->>S: ne garde que id, nom, prénom, e-mail

    A->>S: GET /api/sync/pull
    S-->>A: ses activités, inscriptions, sessions, présences
    N->>A: coche les absents, valide la feuille de présence
    A->>A: écrit en local et ajoute à la file d'envoi
    Note over N,A: fonctionne sans réseau
    A->>S: POST /api/sync/push (file rejouée)
    S->>S: vérifie le périmètre, applique, idempotent
    S-->>A: éléments appliqués et rejetés
    A->>A: retire de la file ce qui est appliqué, garde et signale les refus
```

En cas d'échec de la synchronisation avec Peps'up, les données précédentes restent. Les relances aux animateurs (cron hebdomadaire sur les sessions sans feuille de présence, calculées d'après le jour et l'heure des créneaux) sont à venir.

## Conception de la présence

- Une activité a, pour chaque saison, un ou plusieurs **créneaux** (`slots`), chacun avec ses propres inscrits et relié à un produit Peps'up. Seuls les créneaux validés de la saison active sont pointés. Une **session** (`sessions`, « séance » dans le cahier) est une date réelle d'un créneau, unique par créneau et par date. Une session validée porte l'auteur et la date (`validated_by`, `validated_at`) : la feuille de présence est terminée et les inscrits non renseignés deviennent absents. Annulation, rattrapage et activités hebdomadaires : [0016](decisions/0016-creneaux-hebdomadaires-et-cours-annules.md) ; une séance annulée ne se pointe pas.
- Une **présence** est unique par session et par inscription (`UNIQUE (session_id, enrollment_id)`) : renvoyer la même ligne la met à jour. `status` vaut `present`, `absent`, `no_class`, `cancelled` ou `NULL` (non renseigné).
- Les identifiants des sessions et des présences sont **déterministes** (UUID v5 de créneau + date, puis de session + inscription) : deux appareils hors ligne produisent les mêmes.
- Les inscrits d'une session sont ceux de son créneau au moment de la feuille de présence ; l'historique ne bouge plus ensuite, même si Peps'up change (cahier § 7). Une personne qui quitte le créneau reçoit `enrollments.left_at` et n'est **jamais supprimée** ; les `RESTRICT` empêchent d'effacer des présences par erreur. `pull` renvoie aussi les inscriptions terminées, mais la feuille de présence d'une nouvelle session ne propose que les inscrits actifs. Une personne figure sur la feuille de présence d'un créneau seulement si elle y est inscrite, quel que soit son rôle.
- Les **non-inscrits présents** (cahier § 11) sont des lignes libres de `guest_attendances` (nom, prénom, commentaire) rattachées à la session. Ils n'entrent pas dans `people`, car ils ne sont pas forcément des contacts Peps'up.
- L'**effacement RGPD** d'une personne se fait par anonymisation de sa ligne `people`, pas par suppression : les statistiques de présence restent justes.
- Les droits sont vérifiés **côté serveur** à chaque lecture et écriture (`SyncService`) ; la PWA n'est qu'une commodité. Écriture : animateurs et référents de l'activité seulement ; lecture seule : correspondants de l'activité et administrateur.

La **préparation de la saison suivante** ([0017](decisions/0017-preparation-de-la-saison.md)) passe par une API en ligne (`/api/season…`), hors synchronisation : rien n'en est gardé sur l'appareil.

## Hébergement visé

VPS du foyer géré par le président : PHP **8.5.14** disponible par site (le défaut du serveur reste 8.2 pour les autres sites). Les e-mails partent par Brevo ([0010](decisions/0010-envoi-des-e-mails-brevo.md)). Reste à confirmer : extension `pdo_sqlite`, cron, écriture dans `var/` (base, verrou, sauvegardes), sous-domaine et HTTPS, ajout des enregistrements DNS du domaine d'envoi, copie des sauvegardes hors du serveur. Voir [deploiement.md](../deploiement.md).

## À venir

Administration PHP (tableau de bord, configuration dont l'attribution des rôles, relances), consultation de la trace des corrections, copie des sauvegardes hors du serveur, puis communication avec le CA et suivi des demandes. État détaillé par rapport au cahier : [§ 12](../cahier-des-charges/README.md#12-état-davancement).
