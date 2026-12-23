# Acteurs et utilisateurs

> **Statut :** modèle de rôles par activité des décisions [0011](../technique/decisions/0011-roles-par-activite-et-historique.md) et [0017](../technique/decisions/0017-preparation-de-la-saison.md). Le schéma de la base et l'API serveur le mettent en œuvre ; les écrans et l'administration restent à faire.

## 1. Objectif

Dire **qui intervient dans Relais Asso, ce que chacun peut faire, et à quel titre**. Les rôles dépendent de l'**activité** : une même personne peut animer une activité, participer à une autre et suivre une troisième pour le CA.

Cahier des charges : [§ 3](../cahier-des-charges/README.md) (animateurs), [§ 4 et § 6](../cahier-des-charges/README.md) (administrateurs), [§ 9](../cahier-des-charges/README.md) (accès), [§ 11](../cahier-des-charges/README.md#11-compléments-retenus-avec-le-cahier) (correspondants, plusieurs animateurs). La notion de **référent** est nouvelle par rapport au cahier : à y ajouter au § 11.

## 2. Vocabulaire

| Terme | Définition |
|---|---|
| **Personne** | Un contact Peps'up connu de l'application. Tout acteur ci-dessous en est une. |
| **Activité** | Une activité du foyer, permanente, créée dans l'application par l'administrateur. |
| **Saison** | Année d'activité. La suivante se prépare pendant que la saison active se déroule. |
| **Créneau** | Pour une saison, une récurrence hebdomadaire d'une activité (jour et heures, par exemple « lundi de 18 h à 19 h », ou sans horaire pour une activité hebdomadaire de cours individuels). Il est relié à un produit Peps'up (voir [synchronisation](synchronisation-pepsup.md)) et a ses propres inscrits. |
| **Session** | Une date réelle d'un créneau, pour laquelle on remplit une feuille de présence (« séance » dans le cahier des charges). |
| **Inscrit** (ou participant) | Une personne inscrite à un créneau dans Peps'up. Elle figure sur la feuille de présence de ce créneau. |
| **Animateur** | Personne qui encadre l'activité : en général salarié, auto-entrepreneur ou bénévole. Déclare les présences, qu'il soit ou non inscrit à un de ses créneaux. |
| **Référent** | Participant de l'activité, **toujours bénévole**, en général inscrit à un ou plusieurs de ses créneaux. Il déclare les présences, en particulier quand il n'y a pas d'animateur. |
| **Correspondant** | Fait le lien entre une activité et le conseil d'administration (CA). Lecture seule sur les présences ; valide les créneaux de la saison en préparation. |
| **Administrateur** | Gère l'application : activités suivies, affectations, relances, synchronisation. |
| **Non-inscrit présent** | Personne présente à une session sans être inscrite (« vient tester »). Pas un acteur : une ligne saisie à la main. |

## 3. Les rôles

Les rôles sont **par activité et par saison** (ils valent pour tous ses créneaux), sauf administrateur qui est global.

| Rôle | Par activité | Inscrit à l'activité ? | Se connecte ? |
|---|---|---|---|
| Animateur | 0 à N | Indifférent (à un, plusieurs ou aucun créneau) | Oui |
| Référent | 0 à N | En général oui, à un ou plusieurs créneaux ; non obligatoire | Oui |
| Correspondant | 0 à N | Indifférent | Oui |
| Inscrit simple | N | Oui | Non (pas de compte) |
| Administrateur | global | Indifférent | Oui |

Règles :

- **Au moins un animateur ou un référent par activité.** Il peut n'y avoir aucun animateur ; il y a alors au moins un référent. Ce sont eux qui remplissent la fiche de présence de chaque session.
- **Au moins un correspondant par activité.**
- Une activité qui ne respecte pas l'une de ces deux règles est signalée à l'administrateur, mais n'est pas bloquée (sinon on ne pourrait plus remplacer le dernier titulaire).
- Aucune règle n'oblige ou n'interdit l'inscription d'un animateur, d'un référent ou d'un correspondant à un créneau de son activité. Une personne figure sur la feuille de présence d'un créneau seulement si elle y est inscrite.
- Une personne peut avoir des rôles différents sur des activités différentes, et être inscrite à des créneaux de n'importe quelle activité.
- **Tout acteur est un contact Peps'up** avec une adresse e-mail, qui sert à la connexion (voir [authentification](../technique/authentification.md)).

## 4. Droits

| Action | Animateur | Référent | Correspondant | Administrateur |
|---|:-:|:-:|:-:|:-:|
| Voir les activités qui lui sont affectées | ✔ | ✔ | ✔ (celles qu'il suit) | ✔ (toutes) |
| Voir la feuille de présence et l'historique d'une activité | ✔ | ✔ | ✔ | ✔ |
| Déclarer ou corriger les présences | ✔ | ✔ | ✘ | ✘ |
| Annuler une session, programmer un rattrapage | ✔ | ✔ | ✘ | ✘ |
| Définir les créneaux de la saison en préparation | ✔ | ✔ | ✔ | ✔ |
| Valider ces créneaux | ✘ | ✘ | ✔ | ✔ |
| Créer une activité (saison en préparation) | ✘ | ✘ | ✘ | ✔ |
| Régler les séances pendant les vacances et les jours fériés (en ligne) | ✔ | ✔ | ✘ | ✔ |
| Saisir un non-inscrit présent | ✔ | ✔ | ✘ | ✘ |
| Voir les relances de ses activités | ✔ | ✔ | ✔ | ✔ |
| Être prévenu d'une session sans feuille de présence | ✔ (relance) | ✔ (relance) | ✔ (information) | ✔ |
| Tableau de bord global, configuration | ✘ | ✘ | ✘ | ✔ |
| Attribuer les rôles aux personnes | ✘ | ✘ | ✘ | ✔ |
| Ouvrir et activer une saison | ✘ | ✘ | ✘ | ✔ |

Les droits sont vérifiés **côté serveur** à chaque lecture et écriture (voir [architecture](../technique/architecture.md#conception-de-la-présence)). La PWA n'est qu'une commodité d'affichage.

Le statut d'administrateur ne donne **aucun droit d'écriture sur les présences** : un administrateur qui doit remplir une feuille de présence reçoit le rôle d'animateur ou de référent de l'activité.

L'inscrit simple n'a pas de compte : il ne voit rien dans l'application.

## 5. D'où viennent les informations

| Information | Source | Modifiable dans l'application |
|---|---|---|
| Personnes (identité, e-mail) | Peps'up, synchronisation nocturne | Non |
| Inscriptions à un créneau | Peps'up, déduites des dossiers d'adhésion du produit relié | Non |
| Activités | **L'application** | Oui, par l'administrateur |
| Créneaux (jour, heure) | **L'application** | Oui, par l'équipe, avec validation du correspondant |
| Produit Peps'up relié à un créneau | **L'application** | Oui, par l'administrateur |
| Rôles (animateur, référent, correspondant, administrateur) | **L'application** | Oui, par l'administrateur |

Peps'up ne sait pas qui anime, référence ou suit une activité, ni quand elle a lieu. Les activités, les créneaux et les rôles sont donc propres à l'application, et la synchronisation avec Peps'up **ne les écrase jamais**. Si un référent quitte un créneau ou l'équipe dans Peps'up, l'administrateur est averti : son rôle n'est pas retiré automatiquement.

## 6. Scénarios

1. **Animateur non inscrit.** Marie anime le yoga et n'y est pas inscrite : elle n'est pas sur la feuille de présence. Elle ouvre la session et coche les présents.
2. **Activité sans animateur.** Le jeu de société n'a pas d'animateur : Paul, inscrit au créneau du mardi, en est le référent. Il apparaît sur la feuille de présence du mardi et déclare les présences, y compris la sienne. Il n'est pas inscrit au créneau du jeudi : il le pointe sans y figurer.
3. **Animateur et participant.** Marie anime le yoga et est inscrite à la randonnée. Pour le yoga elle déclare les présences ; pour la randonnée elle est une simple participante. Si elle s'inscrivait aussi au créneau du yoga, elle figurerait sur sa feuille de présence tout en continuant à la remplir.
4. **Correspondant.** Luc, membre du CA, suit la randonnée et le yoga. Il consulte leurs présences et leurs relances, sans pouvoir les modifier.
5. **Plusieurs créneaux.** La robotique a deux créneaux, lundi et jeudi, avec des inscrits différents. Chaque session a sa feuille de présence, remplie par les animateurs et référents de la robotique.
6. **Plusieurs animateurs en parallèle.** Deux animateurs ouvrent la même session : la présence est unique par session et par inscrit, la dernière écriture l'emporte, sans doublon (voir l'idempotence dans l'[architecture](../technique/architecture.md)).

## 7. Données concernées

Extrait du schéma :

```mermaid
erDiagram
    people ||--o{ enrollments : "est inscrite"
    people ||--o{ activity_roles : "tient un rôle"
    activities ||--o{ slots : "se tient en"
    activities ||--o{ activity_roles : "a"
    seasons ||--o{ slots : "comprend"
    seasons ||--o{ activity_roles : "borne"
    slots ||--o{ enrollments : "compte"
    slots ||--o{ sessions : "tient"
    sessions ||--o{ attendances : "contient"
    enrollments ||--o{ attendances : "est pointée"
    sessions ||--o{ guest_attendances : "accueille"

    people {
        text id PK
        text external_id UK
        text email UK
        int is_admin "administrateur global"
    }
    slots {
        text id PK
        int weekday
        text start_time
        text end_time
        text external_offer
        text status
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

Détail du schéma et des contraintes : [architecture](../technique/architecture.md#modèle-de-données) et décision [0011](../technique/decisions/0011-roles-par-activite-et-historique.md).

## 8. Points ouverts

- **L'administrateur est-il toujours un contact Peps'up ?** Le cahier le suppose (coordonnées des administrateurs lues dans Peps'up). À confirmer ; sinon, `external_id` reste vide pour lui.
- **Statut de l'animateur (salarié, auto-entrepreneur, bénévole) : le conserver ?** Animateur et référent ont les mêmes droits dans l'application ; ils se distinguent par leur nature, pas par le schéma. Le statut n'est pas stocké : il n'a pas d'usage dans l'application et relève des ressources humaines, ce qui irait au-delà des données minimales de la décision [0007](../technique/decisions/0007-donnees-minimales.md). À stocker seulement si un besoin précis apparaît (par exemple un état pour le CA), avec accord du CA et mention au registre RGPD.
- **Pré-remplir les rôles ?** Les groupes fixes de Peps'up désignent les animateurs, référents et correspondants, mais pas leur activité (voir [pepsup.md](../technique/pepsup.md)).
- **Correspondant : relances** : reçoit-il le même e-mail que l'animateur, ou un récapitulatif séparé ?
- **Administrateur : TOTP** obligatoire (voir [authentification](../technique/authentification.md)), non implémenté.
- **Rôles par créneau ?** Ils valent ici pour toute l'activité. À rouvrir si un animateur ne couvre qu'un créneau (par exemple un niveau).

## 9. Critères d'acceptation

- Un utilisateur ne voit que les activités sur lesquelles il a un rôle (l'administrateur voit tout).
- Un correspondant lit les présences de ses activités et reçoit un refus sur toute écriture.
- Un animateur, un référent ou un correspondant peut être inscrit à un, plusieurs ou aucun créneau de son activité.
- Chaque créneau a ses propres inscrits ; la feuille de présence d'une session ne liste que ceux de son créneau.
- Une activité sans animateur ni référent, ou sans correspondant, est signalée à l'administrateur.
- Une personne peut avoir des rôles différents sur des activités différentes.
- Un inscrit simple ne peut pas se connecter.
- Une synchronisation Peps'up laisse intacts les rôles.
- Retirer le dernier animateur, référent ou correspondant d'une activité est possible, et l'activité est alors signalée à l'administrateur.

## 10. Décisions liées

- [0006 — Authentification](../technique/decisions/0006-authentification.md)
- [0007 — Peps'up maître, lecture seule, données minimales](../technique/decisions/0007-donnees-minimales.md)
- [0011 — Créneaux, rôles par activité, identité unique, historique conservé](../technique/decisions/0011-roles-par-activite-et-historique.md)
