# Acteurs et utilisateurs

> **Statut : proposition.** Ce document décrit le modèle cible discuté pour les rôles. Il n'est pas encore appliqué : le code actuel a un rôle global par utilisateur (`users.role`). Le modèle de données associé est proposé dans la décision [0011](../technique/decisions/0011-roles-par-activite-et-historique.md), avant d'être codé.

## 1. Objectif

Dire **qui intervient dans Relais Asso, ce que chacun peut faire, et à quel titre**. Les rôles dépendent de l'**activité** : une même personne peut animer une activité, participer à une autre et suivre une troisième pour le CA.

Cahier des charges : [§ 3](../cahier-des-charges/README.md) (animateurs), [§ 4 et § 6](../cahier-des-charges/README.md) (administrateurs), [§ 9](../cahier-des-charges/README.md) (accès), [§ 11](../cahier-des-charges/README.md#11-compléments-retenus-avec-le-cahier) (correspondants, plusieurs animateurs). La notion de **référent** est nouvelle par rapport au cahier : à y ajouter au § 11.

## 2. Vocabulaire

| Terme | Définition |
|---|---|
| **Personne** | Un contact Peps'up connu de l'application. Tout acteur ci-dessous en est une. |
| **Activité** | Une activité du foyer suivie dans l'application (référentiel Peps'up). |
| **Inscrit** (ou participant) | Une personne inscrite à une activité dans Peps'up. Elle figure sur la feuille d'appel. |
| **Animateur** | Anime une activité sans en être participant. Déclare les présences. |
| **Référent** | Participant désigné pour déclarer les présences de son activité. |
| **Correspondant** | Fait le lien entre une activité et le conseil d'administration (CA). Lecture seule. |
| **Administrateur** | Gère l'application : activités suivies, affectations, relances, synchronisation. |
| **Non-inscrit présent** | Personne présente à une séance sans être inscrite (« vient tester »). Pas un acteur : une ligne saisie à la main. |

## 3. Les rôles

Les rôles sont **par activité**, sauf administrateur qui est global.

| Rôle | Par activité | Inscrit à l'activité ? | Se connecte ? |
|---|---|---|---|
| Animateur | 0 à N | **Non**, mais peut l'être à une autre activité | Oui |
| Référent | 0 à N | **Oui, toujours** | Oui |
| Correspondant | 0 à N | Indifférent | Oui |
| Inscrit simple | N | Oui | Non (pas de compte) |
| Administrateur | global | Indifférent | Oui |

Règles :

- **Au moins un animateur ou un référent par activité.** Il peut n'y avoir aucun animateur ; il y a alors au moins un référent. Une activité sans responsable est signalée à l'administrateur, mais n'est pas bloquée (sinon on ne pourrait plus remplacer le dernier).
- Un **animateur n'est pas inscrit** à l'activité qu'il anime : il n'apparaît pas sur sa feuille d'appel.
- Un **référent est inscrit** : il figure sur la feuille d'appel, et déclare les présences comme un animateur.
- Un correspondant peut aussi être inscrit, animateur ou référent d'une **autre** activité.
- **Tout acteur est un contact Peps'up** avec une adresse e-mail, qui sert à la connexion (voir [authentification](../technique/authentification.md)).

## 4. Droits

| Action | Animateur | Référent | Correspondant | Administrateur |
|---|:-:|:-:|:-:|:-:|
| Voir les activités qui lui sont affectées | ✔ | ✔ | ✔ (celles qu'il suit) | ✔ (toutes) |
| Voir la feuille d'appel et l'historique d'une activité | ✔ | ✔ | ✔ | ✔ |
| Déclarer ou corriger les présences | ✔ | ✔ | ✘ | ✔ |
| Annuler une séance | ✔ | ✔ | ✘ | ✔ |
| Saisir un non-inscrit présent | ✔ | ✔ | ✘ | ✔ |
| Voir les relances de ses activités | ✔ | ✔ | ✔ | ✔ |
| Être prévenu d'une séance sans appel | ✔ (relance) | ✔ (relance) | ✔ (information) | ✔ |
| Tableau de bord global, configuration | ✘ | ✘ | ✘ | ✔ |
| Attribuer les rôles aux personnes | ✘ | ✘ | ✘ | ✔ |

Les droits sont vérifiés **côté serveur** à chaque lecture et écriture (voir [architecture](../technique/architecture.md#conception-de-la-présence)). La PWA n'est qu'une commodité d'affichage.

L'inscrit simple n'a pas de compte : il ne voit rien dans l'application.

## 5. D'où viennent les informations

| Information | Source | Modifiable dans l'application |
|---|---|---|
| Personnes (identité, e-mail) | Peps'up, synchronisation nocturne | Non |
| Inscriptions à une activité | Peps'up, déduites des groupes | Non |
| Rôles (animateur, référent, correspondant, administrateur) | **L'application** | Oui, par l'administrateur |

Peps'up ne sait pas qui anime, référence ou suit une activité. Les rôles sont donc propres à l'application, et la synchronisation avec Peps'up **ne les écrase jamais**. Si un référent quitte l'activité dans Peps'up, l'administrateur est averti : son rôle n'est pas retiré automatiquement.

## 6. Scénarios

1. **Animateur seul.** Marie anime le yoga. Elle n'est pas sur la feuille d'appel. Elle ouvre la séance et coche les présents.
2. **Activité sans animateur.** Le jeu de société n'a pas d'animateur : Paul, inscrit, en est le référent. Il apparaît sur la feuille d'appel et déclare les présences, y compris la sienne.
3. **Animateur et participant ailleurs.** Marie anime le yoga et est inscrite à la randonnée. Pour le yoga elle déclare les présences ; pour la randonnée elle est une simple participante.
4. **Correspondant.** Luc, membre du CA, suit la randonnée et le yoga. Il consulte leurs présences et leurs relances, sans pouvoir les modifier.
5. **Plusieurs animateurs en parallèle.** Deux animateurs ouvrent la même séance : la présence est unique par séance et par inscrit, la dernière écriture l'emporte, sans doublon (voir l'idempotence dans l'[architecture](../technique/architecture.md)).

## 7. Données concernées

Cible, à confirmer par la décision d'architecture :

```mermaid
erDiagram
    people ||--o{ enrollments : "est inscrite"
    people ||--o{ activity_roles : "tient un rôle"
    activities ||--o{ enrollments : "compte"
    activities ||--o{ activity_roles : "a"
    activities ||--o{ meetings : "tient"
    meetings ||--o{ attendances : "contient"
    enrollments ||--o{ attendances : "est pointée"
    meetings ||--o{ guest_attendances : "accueille"

    people {
        text id PK
        text pepsup_id UK
        text email UK
        int is_admin "administrateur global"
    }
    enrollments {
        text id PK
        text left_at "NULL = inscrit"
    }
    activity_roles {
        text role "animateur, referent, correspondant"
    }
    guest_attendances {
        text first_name
        text last_name
        text comment
    }
```

Détail du schéma et des contraintes : [architecture](../technique/architecture.md#modèle-de-données) et décision [0011](../technique/decisions/0011-roles-par-activite-et-historique.md). La migration `002` reste à écrire.

## 8. Points ouverts

- **L'administrateur est-il toujours un contact Peps'up ?** Le cahier le suppose (coordonnées des administrateurs lues dans Peps'up). À confirmer ; sinon, `pepsup_id` reste vide pour lui.
- **Référent et animateur : différence de traitement ?** Ici ils ont les mêmes droits. À confirmer qu'aucune différence d'affichage ou de relance n'est attendue.
- **Vérifier le contenu de `groups` dans Peps'up** (voir [pepsup.md](../technique/pepsup.md)) : s'il permet de reconnaître les animateurs, référents et correspondants, les rôles pourraient être pré-remplis.
- **Correspondant : relances** : reçoit-il le même e-mail que l'animateur, ou un récapitulatif séparé ?
- **Administrateur : TOTP** obligatoire (voir [authentification](../technique/authentification.md)), non implémenté.
- **Créneaux et sous-groupes** d'une même activité (cahier § 11) : effet sur les rôles non étudié (un animateur par sous-groupe ?).

## 9. Critères d'acceptation

- Un utilisateur ne voit que les activités sur lesquelles il a un rôle (l'administrateur voit tout).
- Un correspondant lit les présences de ses activités et reçoit un refus sur toute écriture.
- Un animateur ne figure pas sur la feuille d'appel de l'activité qu'il anime ; un référent y figure.
- Une personne peut avoir des rôles différents sur des activités différentes.
- Un inscrit simple ne peut pas se connecter.
- Une synchronisation Peps'up laisse intacts les rôles.
- Retirer le dernier animateur ou référent d'une activité est possible, et l'activité est alors signalée à l'administrateur.

## 10. Décisions liées

- [0006 — Authentification](../technique/decisions/0006-authentification.md)
- [0007 — Peps'up maître, lecture seule, données minimales](../technique/decisions/0007-donnees-minimales.md)
- [0011 — Rôles par activité, identité unique, historique conservé](../technique/decisions/0011-roles-par-activite-et-historique.md) (proposée)
