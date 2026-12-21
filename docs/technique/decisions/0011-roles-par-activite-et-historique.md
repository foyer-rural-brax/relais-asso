# 0011 — Créneaux, rôles par activité, une identité unique, historique conservé

- **Statut** : Proposée
- **Date** : 2026-12-21

## Contexte

Le premier schéma (prototype, avant toute mise en service) avait un rôle **global** par utilisateur (`users.role` : animateur, correspondant, admin) et des inscrits (`members`) rattachés à une seule activité. Il ne représentait pas la réalité du foyer ([acteurs et utilisateurs](../../specifications/acteurs.md)) :

- une activité a un à plusieurs **créneaux** par semaine (par exemple la robotique du lundi et celle du jeudi, ou par niveau) ; **chaque créneau a ses inscrits** ;
- chaque activité a au moins un **animateur ou référent**, et au moins un **correspondant** du CA ; les animateurs et référents remplissent la fiche de présence de chaque session ;
- l'**animateur** encadre l'activité et est en général salarié, auto-entrepreneur ou bénévole ; le **référent** est un participant de l'activité, toujours bénévole et en général inscrit à un ou plusieurs de ses créneaux ; ni l'un ni l'autre n'y est obligé : ils peuvent être inscrits à un, plusieurs ou aucun créneau ;
- une même personne cumule des rôles différents selon l'activité ;
- toutes ces personnes sont des contacts Peps'up ; les **non-inscrits présents** (cahier § 11) ne le sont pas forcément ;
- dans Peps'up, **un créneau correspond à un groupe** ; les activités et les créneaux sont **créés dans l'application**.

Deux autres défauts de ce premier schéma menaçaient l'historique des présences, que le cahier veut indépendant des changements dans Peps'up (§ 7) : `attendances.member_id` et `members.activity_id` étaient en `ON DELETE CASCADE`, et `members` était dupliqué pour chaque activité, sans unicité sur `pepsup_id`. Un inscrit retiré d'une activité effaçait ses présences passées.

Peps'up ne sait pas dire qui anime, référence ou suit une activité ([0007](0007-donnees-minimales.md)). L'application n'est pas encore en production (septembre 2027, [0009](0009-pas-d-apps-script.md)) : aucune donnée réelle à migrer.

## Décision

**Vocabulaire.** Un **créneau** (`slots`) est la récurrence hebdomadaire d'une activité ; une **session** (`sessions`, « séance » dans le cahier des charges) est une date réelle d'un créneau. Le mot « session » ne désigne jamais le créneau. La connexion d'une personne n'est pas une session : elle s'appelle un **appareil** (`devices`).

**Une identité unique, `people`.** Elle remplace `users` et l'identité portée par `members`. Une personne est un contact Peps'up (`pepsup_id` unique) ; l'e-mail sert à la connexion. Les tables `devices` et `login_codes` pointent vers `people`. Un indicateur `is_admin` marque l'administrateur, seul rôle global.

**Des activités, des créneaux et des inscriptions :**

- `activities` : créées et gérées dans l'application (nom, catégorie, saison). La colonne `pepsup_ref` disparaît, le lien avec Peps'up passe par les créneaux.
- `slots` : un créneau d'une activité (jour de la semaine, heures de début et de fin, libellé facultatif) lié à un **groupe Peps'up** (`pepsup_group_id`, unique). Créé et géré dans l'application.
- `enrollments` : la **participation** d'une personne à un **créneau**, venue de Peps'up (appartenance au groupe). `left_at` vaut `NULL` tant que la personne est inscrite.
- `sessions` : une session, rattachée à un créneau, unique par `(slot_id, date)`. Elle remplace la table des séances de `001`, qui est renommée.
- `attendances` : la **présence**, rattachée à la session et à l'inscription (`enrollment_id`), unique par couple.

**Des rôles par activité :** `activity_roles` (`animateur`, `referent`, `correspondant`) remplace `activity_users`, avec la clé primaire `(activity_id, person_id, role)`. Le rôle vaut pour tous les créneaux de l'activité. Il est propre à l'application.

**Règles d'intégrité :**

- **Aucune contrainte d'inscription** pour les animateurs, référents et correspondants : ils peuvent être inscrits à un, plusieurs ou aucun créneau de leur activité. Il n'y a donc aucun trigger entre `enrollments` et `activity_roles`.
- « Au moins un animateur ou référent » et « au moins un correspondant » par activité ne sont **pas** des contraintes SQL (elles empêcheraient de remplacer le dernier titulaire). Ce sont des contrôles applicatifs : l'administration et la synchronisation signalent les activités qui ne les respectent pas.
- `people.pepsup_id` est `UNIQUE` et **nullable** : un compte créé à la main avant le rapprochement avec Peps'up par e-mail (l'administrateur d'amorçage, `bin/create-user.php`) n'en a pas encore. Tout acteur doit finir rapproché ; ce n'est pas une contrainte SQL, pour ne pas bloquer ce démarrage. `enrollments` est unique par `(slot_id, person_id)`.

**Droits** : écriture des présences pour les animateurs et référents de l'activité (et l'administrateur) ; lecture seule des activités suivies et de leurs présences pour les correspondants ; tout pour l'administrateur ; l'inscrit simple n'a pas de compte. Les droits sont vérifiés côté serveur.

**La synchronisation Peps'up n'écrit que `people` et `enrollments`**, d'après les groupes liés aux créneaux. Elle ne crée ni ne modifie les activités, les créneaux ou les rôles. Une personne qui quitte un groupe, y compris un référent, est signalée à l'administrateur sans que son rôle soit retiré.

**Historique conservé :**

- La synchronisation ne fait **jamais de `DELETE`** : une personne retirée d'un créneau reçoit `left_at`, et le perd si elle revient.
- Les clés étrangères d'historique (vers `enrollments`, `sessions`, `slots`, `activities` et `people`) sont en `ON DELETE RESTRICT` : une suppression accidentelle échoue au lieu d'effacer des présences. `CASCADE` reste réservé aux tables sans historique (`activity_roles`, `devices`, `login_codes`).
- L'**effacement RGPD** se fait par **anonymisation** de la ligne `people` (nom et prénom remplacés, `pepsup_id` et e-mail vidés), pas par suppression : les statistiques de présence restent justes.
- `pull` renvoie aussi les inscriptions terminées, pour que les sessions passées affichent les noms. La feuille d'appel d'une nouvelle session ne propose que les inscrits dont `left_at` est nul.

**Non-inscrits présents :** table `guest_attendances` à part (session, nom, prénom, commentaire libre, et `person_id` facultatif si la personne est un contact Peps'up connu). Ces personnes n'entrent pas dans `people`.

## Conséquences

- **Schéma** : le modèle est défini directement dans `001_init.sql`, **réécrite** parce que rien n'a été déployé ni utilisé en conditions réelles : pas de migration de conversion, pas de table à reconstruire. À partir de la première mise en service, toute évolution passe par une nouvelle migration ([0012](0012-migrations-natives-et-sauvegardes.md)). Une base de développement créée avec l'ancien `001` se supprime (`server/var/relais.sqlite`) ; le migrateur la refuse sinon (empreinte différente).
- **Code** adapté dans la foulée : `SyncService` (`pull` et `push`), `canAccess`, `AuthService`, `ContactMapper` et la future synchronisation, les tests, le schéma Dexie et les types de l'API. L'API est renommée sans compatibilité (rien n'est déployé) : `pull` renvoie `activities`, `slots`, `enrollments`, `sessions`, `attendances` ; une session se crée sur un `slotId`, une présence se pose sur un `enrollmentId` ; le profil de la personne contient `isAdmin` et ses `roles` par activité. La PWA stocke ces mêmes entités dans IndexedDB.
- **Relances** : le jour et les heures des créneaux permettent de calculer les sessions attendues, de savoir à partir de quand une session est terminée donc due, et de repérer celles sans appel (cahier § 5), avec le calendrier des vacances.
- **Peps'up** : la synchronisation suppose que chaque créneau correspond à un groupe lisible par l'API. Cela reste à valider avec la clé d'API (contenu du champ `groups`, groupes dynamiques, voir [pepsup.md](../pepsup.md)) ; si ce n'est pas le cas, il faudra un repli.
- **Écart avec 0007** : la décision parle d'activités déduites des groupes. Ici les activités et les créneaux sont créés dans l'application, et seul le lien créneau-groupe vient de Peps'up. 0007 n'est pas remplacée, mais sa phrase sur les activités est précisée par celle-ci.
- **PRAGMA** : `foreign_keys = ON` doit être activé à chaque connexion PDO, sinon les `RESTRICT` ne protègent rien. À vérifier dans le code.
- **Statut de l'animateur** : les deux rôles se distinguent par la nature de la personne, pas par les droits ni par le schéma. Le statut (salarié, auto-entrepreneur, bénévole) n'est **pas stocké** : il relève des ressources humaines et dépasserait les données minimales de [0007](0007-donnees-minimales.md). À rouvrir si un besoin précis apparaît.
- **Connexion** : un contact Peps'up qui n'a aucun rôle ni `is_admin` ne peut pas se connecter, même s'il a une adresse e-mail.
- **Cahier des charges** : la notion de **référent** n'y figure pas ; à ajouter au § 11 avec l'accord du président, de même que la règle « au moins un correspondant par activité ». Le rôle correspondant passe de « modèle prêt » à « à faire » dans l'état d'avancement (§ 12) tant que la `002` n'est pas écrite.
- **À confirmer** : l'administrateur est-il toujours un contact Peps'up ? En attendant, `pepsup_id` est nullable. Si la réponse est oui, on pourra ajouter un `CHECK` ou un contrôle à la synchronisation.
- **Registre RGPD** : mentionner l'anonymisation comme mode d'effacement.

## Alternatives écartées

- **Garder `members` rattaché à l'activité**, avec `UNIQUE(activity_id, pepsup_id)` et `left_at` : plus simple, mais une personne présente dans deux créneaux ou activités est dupliquée, il faut corriger son nom ou l'effacer ligne par ligne, et l'animateur n'a pas d'identité commune avec l'inscrit. Écarté au profit d'une identité unique.
- **Inscriptions rattachées à l'activité, sans créneau** : ne dit pas qui est présent à quelle session quand une activité a plusieurs créneaux avec des inscrits différents.
- **Rôles par créneau** : plus fin, mais les règles du foyer (au moins un responsable et un correspondant) portent sur l'activité, et un animateur suit en général toute l'activité. Peut être rouvert si un animateur ne couvre qu'un créneau.
- **Interdire à l'animateur d'être inscrit à son activité** : règle envisagée puis retirée, car un animateur peut aussi participer à ses créneaux.
- **Rôle global dans `people`** (comme `users.role`) : ne représente pas une personne animatrice d'une activité et participante d'une autre.
- **Contraintes SQL « au moins un responsable » et « au moins un correspondant »** : empêchent de remplacer le dernier titulaire sans astuce. Un contrôle applicatif suffit.
- **Suppression en cascade avec archivage séparé** : plus complexe qu'un `RESTRICT` plus `left_at`, et ne protège pas contre une erreur.
- **Non-inscrits présents dans `people`** : ils ne sont pas forcément des contacts Peps'up, et cela gonflerait le référentiel avec des personnes de passage.
