# 0011 — Créneaux, rôles par activité, une identité unique, historique conservé

- **Statut** : Acceptée
- **Date** : 2026-12-21

## Contexte

Une activité du foyer se tient en un ou plusieurs **créneaux** hebdomadaires, et ses acteurs ont des rôles distincts ([acteurs et utilisateurs](../../specifications/acteurs.md)) :

- chaque **créneau a ses inscrits** (par exemple la robotique du lundi et celle du jeudi, ou par niveau) ;
- chaque activité a au moins un **animateur ou référent**, et au moins un **correspondant** du CA ; les animateurs et référents remplissent la fiche de présence de chaque session ;
- l'**animateur** encadre l'activité et est en général salarié, auto-entrepreneur ou bénévole ; le **référent** est un participant de l'activité, toujours bénévole et en général inscrit à un ou plusieurs de ses créneaux ; ni l'un ni l'autre n'y est obligé ;
- une même personne cumule des rôles différents selon l'activité ;
- toutes ces personnes sont des contacts Peps'up ; les **non-inscrits présents** (cahier § 11) ne le sont pas forcément ;
- dans Peps'up, **un créneau correspond à un groupe** ; les activités et les créneaux sont **créés dans l'application**.

L'historique des présences doit rester indépendant des changements d'inscription dans Peps'up (cahier § 7). Peps'up ne sait dire ni qui anime, référence ou suit une activité, ni quand elle a lieu ([0007](0007-donnees-minimales.md)). L'application sera mise en service en septembre 2027 ([0009](0009-pas-d-apps-script.md)).

## Décision

**Vocabulaire.** Un **créneau** (`slots`) est la récurrence hebdomadaire d'une activité ; une **session** (`sessions`, « séance » dans le cahier des charges) est une date réelle d'un créneau. Le mot « session » ne désigne jamais le créneau. La connexion d'une personne n'est pas une session : elle s'appelle un **appareil** (`devices`).

**Une identité unique, `people`** : un contact Peps'up (`external_id` unique), quel que soit son rôle ou son absence de rôle. L'e-mail sert à la connexion. Un indicateur `is_admin` marque l'administrateur, seul rôle global.

**Activités, créneaux et inscriptions :**

- `activities` : permanentes, créées et gérées dans l'application (nom, catégorie).
- `slots` : un créneau d'une activité (jour de la semaine, heures de début et de fin, libellé facultatif), propre à une **saison** et relié à un **produit Peps'up** (`external_offer`, unique par saison). Créé et géré dans l'application ([0017](0017-preparation-de-la-saison.md)).
- `enrollments` : la **participation** d'une personne à un **créneau**, venue de Peps'up (dossiers d'adhésion). `left_at` vaut `NULL` tant que la personne est inscrite.
- `sessions` : une date réelle d'un créneau, unique par `(slot_id, date)`.
- `attendances` : la **présence**, rattachée à la session et à l'inscription (`enrollment_id`), unique par couple.

**Rôles par activité :** `activity_roles` (`animateur`, `referent`, `correspondant`), clé primaire `(season_id, activity_id, person_id, role)`. Le rôle vaut pour tous les créneaux de l'activité pendant la saison. Il est propre à l'application.

**Règles d'intégrité :**

- **Aucune contrainte d'inscription** pour les animateurs, référents et correspondants : ils peuvent être inscrits à un, plusieurs ou aucun créneau de leur activité. Aucun trigger ne lie `enrollments` et `activity_roles`.
- « Au moins un animateur ou référent » et « au moins un correspondant » par activité ne sont **pas** des contraintes SQL (elles empêcheraient de remplacer le dernier titulaire). Ce sont des contrôles applicatifs : l'administration et la synchronisation signalent les activités qui ne les respectent pas.
- `people.external_id` est `UNIQUE` et **nullable** : un compte créé à la main avant le rapprochement avec Peps'up par e-mail (l'administrateur d'amorçage, `bin/create-user.php`) n'en a pas encore. Tout acteur doit finir rapproché ; ce n'est pas une contrainte SQL, pour ne pas bloquer ce démarrage.
- `enrollments` est unique par `(slot_id, person_id)`.

**Droits** : écriture des présences pour les seuls animateurs et référents de l'activité ; lecture seule des activités suivies et de leurs présences pour les correspondants ; l'administrateur lit tout et configure, mais n'écrit pas les présences sans l'un de ces deux rôles ; l'inscrit simple n'a pas de compte. Les droits sont vérifiés côté serveur.

**La synchronisation Peps'up n'écrit que `people` et `enrollments`**, d'après les produits reliés aux créneaux. Elle ne crée ni ne modifie les activités, les créneaux ou les rôles. Une personne qui quitte un créneau, y compris un référent, est signalée à l'administrateur sans que son rôle soit retiré.

**Historique conservé :**

- La synchronisation ne fait **jamais de `DELETE`** : une personne retirée d'un créneau reçoit `left_at`, et le perd si elle revient.
- Les clés étrangères d'historique (vers `enrollments`, `sessions`, `slots`, `activities` et `people`) sont en `ON DELETE RESTRICT` : une suppression accidentelle échoue au lieu d'effacer des présences. `CASCADE` est réservé aux tables sans historique (`activity_roles`, `devices`, `login_codes`).
- L'**effacement RGPD** se fait par **anonymisation** de la ligne `people` (nom et prénom remplacés, `external_id` et e-mail vidés), pas par suppression : les statistiques de présence restent justes.
- `pull` renvoie aussi les inscriptions terminées, pour que les sessions passées affichent les noms. La feuille d'appel d'une nouvelle session ne propose que les inscrits dont `left_at` est nul.

**Non-inscrits présents :** table `guest_attendances` à part (session, nom, prénom, commentaire libre, et `person_id` facultatif si la personne est un contact Peps'up connu). Ces personnes n'entrent pas dans `people`.

## Conséquences

- **API** : `pull` renvoie `activities`, `slots`, `enrollments`, `sessions` et `attendances` ; une session se crée sur un `slotId`, une présence se pose sur un `enrollmentId` ; le profil de la personne contient `isAdmin` et ses `roles` par activité. La PWA stocke ces mêmes entités dans IndexedDB.
- **Relances** : le jour et les heures des créneaux permettent de calculer les sessions attendues, de savoir à partir de quand une session est terminée donc due, et de repérer celles sans appel (cahier § 5), avec le calendrier des vacances.
- **Peps'up** : la synchronisation suppose que chaque créneau correspond à un produit des dossiers d'adhésion ([pepsup.md](../pepsup.md)).
- **Précision sur 0007** : les activités et les créneaux sont créés dans l'application ; seuls les inscrits et le lien créneau-produit viennent de Peps'up. 0007 n'est pas remplacée.
- **Clés étrangères** : `Db::connect` active `PRAGMA foreign_keys = ON` à chaque connexion, sans quoi les `RESTRICT` ne protègent rien ; `SchemaTest` vérifie ces protections.
- **Statut de l'animateur** : les deux rôles se distinguent par la nature de la personne, pas par les droits ni par le schéma. Le statut (salarié, auto-entrepreneur, bénévole) n'est **pas stocké** : il relève des ressources humaines et dépasserait les données minimales de [0007](0007-donnees-minimales.md). À rouvrir si un besoin précis apparaît.
- **Connexion** : un contact Peps'up qui n'a aucun rôle ni `is_admin` ne peut pas se connecter, même s'il a une adresse e-mail.
- **Cahier des charges** : la notion de **référent** n'y figure pas ; à ajouter au § 11 avec l'accord du président, de même que la règle « au moins un correspondant par activité ».
- **À confirmer** : l'administrateur est-il toujours un contact Peps'up ? En attendant, `external_id` est nullable. Si oui, on pourra ajouter un `CHECK` ou un contrôle à la synchronisation.
- **Registre RGPD** : mentionner l'anonymisation comme mode d'effacement.

## Alternatives écartées

- **Une personne par inscription** (pas d'identité commune) : une personne présente dans deux créneaux ou activités serait dupliquée, il faudrait corriger son nom ou l'effacer ligne par ligne, et l'animateur n'aurait pas d'identité commune avec l'inscrit.
- **Inscriptions rattachées à l'activité, sans créneau** : ne dit pas qui est présent à quelle session quand une activité a plusieurs créneaux avec des inscrits différents.
- **Rôles par créneau** : plus fin, mais les règles du foyer (au moins un responsable et un correspondant) portent sur l'activité, et un animateur suit en général toute l'activité. Peut être rouvert si un animateur ne couvre qu'un créneau.
- **Interdire à l'animateur d'être inscrit à son activité** : un animateur peut aussi participer à ses créneaux.
- **Un rôle global par personne** : ne représente pas une personne animatrice d'une activité et participante d'une autre.
- **Contraintes SQL « au moins un responsable » et « au moins un correspondant »** : empêchent de remplacer le dernier titulaire sans astuce. Un contrôle applicatif suffit.
- **Suppression en cascade avec archivage séparé** : plus complexe qu'un `RESTRICT` plus `left_at`, et ne protège pas contre une erreur.
- **Non-inscrits présents dans `people`** : ils ne sont pas forcément des contacts Peps'up, et cela gonflerait le référentiel avec des personnes de passage.
