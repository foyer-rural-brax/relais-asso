# Cahier des charges — Feuille de présence

> Source : *FRB Présences — Cahier des charges, version 1.2, 11 décembre 2026*, rédigé par le président du Foyer Rural de Brax.
> Le projet porte désormais le nom **Relais Asso** (voir [ADR 0001](../technique/decisions/0001-nom-et-licence.md)) ; « FRB Présences » désigne le déploiement du foyer.
> Les maquettes (annexes A à C) sont reproduites en images dans [`images/`](images), extraites du document d'origine ([PDF](FRB_Presences_Cahier_des_charges_V1.2.pdf)) ; elles sont décrites en texte et leurs noms et effectifs sont fictifs.
> Ce document est la référence fonctionnelle. Les écarts avec le cahier d'origine et l'état d'avancement sont en fin de page (§ 11 et § 12).

## 1. Objectif

Mettre à disposition des animateurs une application smartphone permettant de réaliser simplement et rapidement l'appel des adhérents. Permettre aux responsables du Foyer Rural de suivre la fréquentation des activités, la régularité des appels et les relances.

## 2. Principe général

Peps'up reste le **référentiel maître** des adhérents, activités, inscriptions et coordonnées des animateurs et administrateurs. Seules les données nécessaires sont répliquées localement et actualisées automatiquement. Les présences, habilitations et données de suivi sont gérées **exclusivement** dans l'application.

L'application reste rapide et opérationnelle même lorsque Peps'up est lent ou indisponible, grâce aux dernières données valides.

## 3. Application smartphone — animateurs

- Accès individuel et direct aux activités affectées ; liste des adhérents et date de séance proposées automatiquement.
- Pointage rapide : tous présents, puis sélection des absents ; validation et archivage de l'appel.
- Consultation et correction des appels précédents ; déclaration d'une séance annulée.
- Ajout d'un commentaire pour les non-inscrits.
- Export de la liste des adhérents du cours (nom, prénom, e-mail, téléphone).

Interface en portrait, sans défilement horizontal, avec un minimum de manipulations (annexe A).

## 4. Tableau de bord — administrateurs

- Liste des activités, animateurs, effectifs et date du dernier appel.
- Identification des appels manquants et suivi des relances.
- Historique et statistiques par activité et par adhérent, filtrage par période, export CSV ou Excel.
- État de la synchronisation avec Peps'up.

## 5. Relances automatiques

Chaque début de semaine, un contrôle des activités programmées la semaine précédente déclenche un e-mail de relance aux animateurs concernés en l'absence de saisie, avec un lien direct vers l'application. Les vacances, interruptions et annulations sont prises en compte. Les relances et leur régularisation sont historisées.

## 6. Configuration

Les administrateurs modifient les paramètres **sans intervention du développeur** :

- sélection des activités Peps'up à suivre et affectation d'un ou plusieurs animateurs ;
- désignation des administrateurs parmi les contacts Peps'up ;
- jours et créneaux habituels, vacances et interruptions ;
- paramètres et modèles de relance, fréquence de synchronisation, règles de correction et de conservation.

## 7. Archivage

Chaque appel conserve l'activité, la date de la séance, l'identité de l'animateur, les adhérents présents et absents, ainsi que la date et l'heure de validation. Les historiques sont indépendants des évolutions des inscriptions dans Peps'up. Les corrections sont tracées.

## 8. Synchronisation avec Peps'up

Synchronisation automatique ou manuelle des seules données nécessaires : identifiants Peps'up, noms et prénoms, e-mails des animateurs et administrateurs, libellés des activités et relations entre adhérents et activités. Ces données ne sont pas modifiables localement. En cas d'échec, les dernières données valides sont conservées.

## 9. Sécurité

Accès individuel sécurisé et droits adaptés à la fonction. Chaque animateur n'accède qu'à ses activités ; les administrateurs accèdent au suivi global et à la configuration. Les données personnelles sont limitées au strict nécessaire et sauvegardées régulièrement.

## 10. Solution technique (cahier d'origine)

Application web installable sur Android et iPhone (PWA), administration sur navigateur, serveur PHP et base MySQL. API officielle Peps'up en lecture seule ; synchronisation, relances et sauvegardes automatisées. Aucun appel à Peps'up n'est nécessaire pendant le pointage. Une connexion au serveur reste nécessaire.

> **Prérequis à valider** : accès à l'API Peps'up et récupération effective des relations entre adhérents et activités via les groupes dynamiques. Voir [pepsup.md](../technique/pepsup.md).

La base MySQL du cahier est remplacée par SQLite : voir [ADR 0003](../technique/decisions/0003-sqlite.md). La mention « une connexion au serveur reste nécessaire » est assouplie par le mode hors-ligne : voir [ADR 0004](../technique/decisions/0004-pwa-hors-ligne.md).

## Annexe A — IHM animateur (smartphone)

![Maquette de l'annexe A : écrans « Mes activités » et « Appel des adhérents »](images/annexe-a-ihm-animateur.png)

**Écran 1, « Mes activités »** : en-tête *Foyer Rural de Brax*, message « Bonjour *prénom* » avec la date du jour, liste des activités de l'animateur (nom, nombre d'adhérents, accès « Faire l'appel »), puis les entrées *Historique des appels*, *Déclarer une annulation* et *Mon compte*.

**Écran 2, « Appel des adhérents »** : titre de l'activité, date de la séance (proposée automatiquement), compteur « n présents • n absents • n à pointer », bouton **Tous présents**, liste des adhérents avec leur état, bouton **Valider l'appel** toujours accessible.

Principe : toucher une ligne pour changer la présence. **Vert** = présent, **rouge** = absent, **gris** = non pointé. Les écrans définitifs seront validés avec les animateurs.

## Annexe B — IHM administrateur (ordinateur)

![Maquette de l'annexe B : tableau de bord hebdomadaire de l'administrateur](images/annexe-b-ihm-administrateur.png)

Menu : *Tableau de bord · Historique · Statistiques · Relances · Configuration*.

Le tableau de bord hebdomadaire affiche : le nombre d'activités, le nombre « à jour », le nombre d'appels manquants, le nombre d'activités suspendues ; un filtre (*Toutes · À jour · À relancer / relancées*) ; un tableau *Activité · Animateur · Inscrits · Dernier appel · État* (états : *À jour*, *Relance envoyée*, *Suspendue*) ; la fréquentation moyenne par activité en pourcentage ; l'état de la synchronisation Peps'up avec la date de dernière mise à jour. Un clic sur une activité ouvre son détail, ses séances et son historique.

## Annexe C — IHM configuration

![Maquette de l'annexe C : menu de configuration et fiche d'activité](images/annexe-c-ihm-configuration.png)

Rubriques réservées aux administrateurs habilités : *Activités* (sélection des activités Peps'up à suivre), *Animateurs* (affectation), *Administrateurs* (utilisateurs habilités), *Planning et vacances*, *Relances automatiques* (fréquence, destinataires, modèles), *Synchronisation Peps'up* (fréquence et suivi), *Archivage et sécurité* (conservation, règles de correction).

Exemple de fiche d'activité : activité Peps'up (en lecture seule), suivi des présences (activé), animateur(s), créneau habituel (ex. vendredi 10 h), relances hebdomadaires (activées). Les données de référence Peps'up ne sont pas modifiables ; les affectations et paramètres de suivi sont propres à l'application.

## 11. Compléments retenus avec le cahier

Points ajoutés après lecture du cahier et des formulaires Google actuels, proposés le 13 décembre 2026 et approuvés par le président le 14 décembre :

- **Plusieurs animateurs par activité**, et parfois plusieurs créneaux ou sous-groupes pour une même activité (ex. robotique par niveau).
- **Personnes présentes mais non inscrites** (« va s'inscrire », « vient tester »), que les formulaires actuels permettent de signaler et qui intéressent les correspondants du CA.
- **Rôle de correspondant du CA**, en plus d'animateur et d'administrateur : il est prévenu quand une séance reste sans appel.
- **Animateurs = contacts Peps'up avec une adresse e-mail** (une cinquantaine) : à vérifier pour chacun.
- **Fréquence des relances paramétrable** : lundi par défaut, mais certaines activités gagnent à être relancées le lendemain de la séance.

Précisions apportées en décembre 2026 lors de la conception ([décision 0011](../technique/decisions/0011-roles-par-activite-et-historique.md)), **à valider avec le président** :

- **Rôle de référent** : un participant de l'activité, toujours bénévole, en général inscrit à un ou plusieurs de ses créneaux (pas obligatoirement). Il remplit les fiches de présence comme l'animateur, avec les mêmes droits. L'animateur, lui, encadre l'activité (salarié, auto-entrepreneur ou bénévole) et n'y est pas forcément inscrit.
- **Rôles par activité** : une même personne peut être animatrice d'une activité, participante d'une autre, correspondante d'une troisième.
- **Au moins un animateur ou référent, et au moins un correspondant, par activité.**
- **Créneaux** : une activité a un ou plusieurs créneaux hebdomadaires, chacun avec ses inscrits ; les fiches de présence se remplissent par session (date réelle d'un créneau).

Contrainte ajoutée le 21 décembre 2026, **à valider avec le président** :

- **Téléphone, tablette et ordinateur** : l'application des animateurs et référents est pleinement fonctionnelle et optimisée sur les trois formats. Toutes les fonctions sont accessibles sur chacun, au toucher comme à la souris et au clavier, sans défilement horizontal, avec une mise en page adaptée à la largeur de l'écran, en portrait comme en paysage. Le téléphone en portrait (§ 3) reste le format de référence pour la conception.

## 12. État d'avancement

Depuis le 23 décembre 2026, l'application dit « feuille de présence » là où ce cahier dit « appel » ([vocabulaire](../specifications/README.md#vocabulaire)).

| Exigence du cahier | État | Où |
|---|---|---|
| Accès individuel, activités affectées (§ 3, 9) | **Fait** | [authentification.md](../technique/authentification.md), `AuthService`, périmètre dans `SyncService` |
| PWA installable, hors-ligne (§ 10) | **Fait** (socle) | `app/`, [ADR 0004](../technique/decisions/0004-pwa-hors-ligne.md) |
| Téléphone, tablette et ordinateur (§ 11) | À faire ; à vérifier sur chaque écran | `app/` |
| Liste des activités de l'animateur (§ 3, écran 1) | **Fait** : accueil, « Mes feuilles de présence » et « Activités suivies » | `ActivitiesView`, [écrans](../specifications/README.md#écrans-et-navigation) |
| Feuille de présence et validation (§ 3, écran 2) | **Fait**, à essayer sur de vrais appareils | `CallView`, [pointage](../specifications/pointage.md) |
| Correction des feuilles précédentes, séance annulée (§ 3) | **Fait** | `SessionsView`, `CallView`, [pointage](../specifications/pointage.md) |
| Commentaire pour les non-inscrits (§ 3, § 11) | **Fait** | `CallView`, [pointage](../specifications/pointage.md) § 3.4 |
| Export de la liste des adhérents du cours (§ 3) | **Fait** | fiche d'activité, [ADR 0007](../technique/decisions/0007-donnees-minimales.md) ; accord du CA à obtenir avant de vraies données |
| Synchronisation Peps'up (§ 8) | Client et mapping faits | [pepsup.md](../technique/pepsup.md) ; **bloqué par la clé d'API** |
| Préparation de la saison suivante | **Fait** dans l'application | onglet Activités, [0017](../technique/decisions/0017-preparation-de-la-saison.md) |
| Tableau de bord administrateur (§ 4) | À faire | administration PHP |
| Relances automatiques (§ 5) | À faire | cron |
| Configuration par les administrateurs (§ 6) | À faire | administration PHP |
| Archivage et traçabilité des corrections (§ 7) | Partiel | historique conservé et indépendant de Peps'up ([0011](../technique/decisions/0011-roles-par-activite-et-historique.md)) ; trace des corrections en base (`attendance_history`), sans écran de consultation |
| Sauvegardes automatisées (§ 9, 10) | **Fait** sur le serveur ; copie hors serveur à organiser | `bin/db-backup.php`, `bin/db-restore.php`, [0012](../technique/decisions/0012-migrations-natives-et-sauvegardes.md), [deploiement.md](../deploiement.md) |
| Plusieurs animateurs, créneaux, rôle correspondant (§ 11) | Modèle et droits côté serveur faits ; écrans et administration à faire | `activity_roles`, `slots`, [0011](../technique/decisions/0011-roles-par-activite-et-historique.md) |

Prérequis ouverts : clé d'API Peps'up et contenu de `groups` (voir [pepsup.md](../technique/pepsup.md)).
