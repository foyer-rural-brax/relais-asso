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

Raisons et alternatives : [0002](decisions/0002-php-pur.md) à [0007](decisions/0007-donnees-minimales.md), puis [0011](decisions/0011-roles-par-activite-et-historique.md) pour les rôles par activité et la conservation de l'historique.

## Modèle de données

> **Modèle cible, proposé par la décision [0011](decisions/0011-roles-par-activite-et-historique.md).** La migration `server/migrations/001_init.sql` est encore en place : elle a `users` (rôle global `users.role`), `members` rattaché à une seule activité et `activity_users`. La migration `002` fera passer au modèle ci-dessous ; le code (`SyncService`, `canAccess`, `AuthService`) suivra.

```mermaid
erDiagram
    people ||--o{ devices : "possède"
    people ||--o{ login_codes : "reçoit"
    people ||--o{ enrollments : "est inscrite"
    people ||--o{ activity_roles : "tient un rôle"
    activities ||--o{ slots : "se tient en"
    activities ||--o{ activity_roles : "a"
    slots ||--o{ enrollments : "compte"
    slots ||--o{ meetings : "tient"
    meetings ||--o{ attendances : "contient"
    enrollments ||--o{ attendances : "est pointée"
    meetings ||--o{ guest_attendances : "accueille"

    people {
        text id PK
        text pepsup_id UK
        text first_name
        text last_name
        text email UK
        int is_admin "administrateur global"
        int active
    }
    activities {
        text id PK
        text name
        text category
        text season
    }
    slots {
        text id PK
        text activity_id FK
        text label "facultatif, ex. niveau 2"
        int weekday "1 à 7"
        text start_time
        text pepsup_group_id UK "groupe Peps'up du créneau"
    }
    enrollments {
        text id PK
        text slot_id FK
        text person_id FK
        text left_at "NULL = inscrite"
    }
    activity_roles {
        text activity_id PK
        text person_id PK
        text role PK "animateur, referent, correspondant"
    }
    meetings {
        text id PK
        text slot_id FK
        text date "unique par créneau"
        text created_by FK
    }
    attendances {
        text id PK
        text meeting_id FK
        text enrollment_id FK
        int present "unique par séance et inscription"
        text updated_at
    }
    guest_attendances {
        text id PK
        text meeting_id FK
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

**Qui écrit quoi.** La synchronisation Peps'up écrit `people` et `enrollments`, à partir des groupes liés aux créneaux. L'application écrit `activities`, `slots`, `activity_roles`, `meetings`, `attendances` et `guest_attendances`. La synchronisation ne touche jamais aux activités, aux créneaux ni aux rôles.

**Clés étrangères.** `ON DELETE RESTRICT` vers tout ce qui porte de l'historique (`enrollments`, `meetings`, `slots`, `activities`, `people`) ; `CASCADE` seulement pour `activity_roles`, `devices` et `login_codes`. `PRAGMA foreign_keys = ON` est requis à chaque connexion.

## Rôles

Les rôles dépendent de l'**activité** (voir [acteurs et utilisateurs](../specifications/acteurs.md)), sauf l'administrateur, global.

| Rôle | Portée | Inscrit à un créneau de l'activité | Droits |
|---|---|---|---|
| `animateur` | une activité | non | déclare les présences |
| `referent` | une activité | indifférent (à un, plusieurs ou aucun créneau) | déclare les présences |
| `correspondant` | une activité | indifférent | lit les présences et les relances |
| `is_admin` | global | indifférent | tout, plus la configuration |

Un **inscrit simple** (aucun rôle) n'a pas de compte. Chaque activité a au moins un animateur ou un référent, et au moins un correspondant : contrôle applicatif et signalement, pas une contrainte SQL. Seule règle tenue par un *trigger* SQLite : un animateur n'est inscrit à aucun créneau de l'activité qu'il anime.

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
    S-->>A: ses activités, inscriptions, séances, présences
    N->>A: coche les absents, valide l'appel
    A->>A: écrit en local et ajoute à la file d'envoi
    Note over N,A: fonctionne sans réseau
    A->>S: POST /api/sync/push (file rejouée)
    S->>S: vérifie le périmètre, applique, idempotent
    S-->>A: éléments appliqués et rejetés
    A->>A: retire de la file ce qui est traité
```

En cas d'échec de la synchronisation avec Peps'up, les données précédentes restent. Les relances aux animateurs (cron hebdomadaire sur les séances sans appel, calculées d'après le jour et l'heure des créneaux) sont à venir.

## Conception de la présence

- Une activité a un ou plusieurs **créneaux** hebdomadaires (`slots`), chacun avec ses propres inscrits et lié à un groupe Peps'up. Une **séance** (`meetings`, exposée comme `sessions`) est une date réelle d'un créneau, unique par créneau et par date. Une séance annulée est une séance sans présences, marquée comme telle (à ajouter).
- Une **présence** est unique par séance et par inscription (`UNIQUE (meeting_id, enrollment_id)`) : renvoyer la même ligne la met à jour.
- Les inscrits d'une séance sont ceux de son créneau au moment de l'appel ; l'historique ne bouge plus ensuite, même si Peps'up change (cahier § 7). Une personne qui quitte le créneau reçoit `enrollments.left_at` et n'est **jamais supprimée** ; les `RESTRICT` empêchent d'effacer des présences par erreur. `pull` renvoie aussi les inscriptions terminées, mais la feuille d'appel d'une nouvelle séance ne propose que les inscrits actifs. Un animateur ne figure sur aucune feuille d'appel de son activité ; un référent figure sur celle d'un créneau seulement s'il y est inscrit.
- Les **non-inscrits présents** (cahier § 11) sont des lignes libres de `guest_attendances` (nom, prénom, commentaire) rattachées à la séance. Ils n'entrent pas dans `people`, car ils ne sont pas forcément des contacts Peps'up.
- L'**effacement RGPD** d'une personne se fait par anonymisation de sa ligne `people`, pas par suppression : les statistiques de présence restent justes.
- Les droits sont vérifiés **côté serveur** à chaque lecture et écriture (`canAccess`) ; la PWA n'est qu'une commodité. Écriture : animateurs et référents de l'activité, plus l'administrateur ; lecture seule : correspondants de l'activité.

## Hébergement visé

VPS du foyer géré par le président : PHP **8.5.14** disponible par site (le défaut du serveur reste 8.2 pour les autres sites). Les e-mails partent par Brevo ([0010](decisions/0010-envoi-des-e-mails-brevo.md)). Reste à confirmer : extension `pdo_sqlite`, cron, sous-domaine et HTTPS, ajout des enregistrements DNS du domaine d'envoi. Voir [deploiement.md](../deploiement.md).

## À venir

Migration `002` et code du modèle de rôles par activité ([0011](decisions/0011-roles-par-activite-et-historique.md)), administration PHP (tableau de bord, configuration dont l'attribution des rôles, relances), écran de pointage, correction et trace des modifications, export, sauvegardes, puis communication avec le CA et suivi des demandes. État détaillé par rapport au cahier : [§ 12](../cahier-des-charges/README.md#12-état-davancement).
