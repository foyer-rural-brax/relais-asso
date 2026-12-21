# 0011 — Rôles par activité, une identité unique, historique conservé

- **Statut** : Proposée
- **Date** : 2026-12-21

## Contexte

Le schéma initial (migration `001`) a un rôle **global** par utilisateur (`users.role` : animateur, correspondant, admin) et des inscrits (`members`) rattachés à une seule activité. Il ne représente pas la réalité du foyer ([acteurs et utilisateurs](../../specifications/acteurs.md)) :

- une activité a de 0 à N animateurs, de 0 à N référents et de 0 à N correspondants du CA ; il y a toujours au moins un animateur ou un référent ;
- le **référent** est un participant de l'activité, l'**animateur** n'en est pas un (mais peut participer à une autre) ;
- une même personne cumule des rôles différents selon l'activité ;
- toutes ces personnes sont des contacts Peps'up ; les **non-inscrits présents** (cahier § 11) ne le sont pas forcément.

Deux autres défauts du schéma `001` menacent l'historique des présences, que le cahier veut indépendant des changements dans Peps'up (§ 7) : `attendances.member_id` et `members.activity_id` sont en `ON DELETE CASCADE`, et `members` est dupliqué pour chaque activité, sans unicité sur `pepsup_id`. Un inscrit retiré d'une activité efface ses présences passées.

Peps'up ne sait pas dire qui anime, référence ou suit une activité ([0007](0007-donnees-minimales.md)). L'application n'est pas encore en production (septembre 2027, [0009](0009-pas-d-apps-script.md)) : aucune donnée réelle à migrer.

## Décision

**Une identité unique, `people`.** Elle remplace `users` et l'identité portée par `members`. Une personne est un contact Peps'up (`pepsup_id` unique) ; l'e-mail sert à la connexion. Les tables `devices` et `login_codes` pointent vers `people`. Un indicateur `is_admin` marque l'administrateur, seul rôle global.

**Trois notions séparées :**

- `enrollments` : la **participation** d'une personne à une activité, venue de Peps'up. `left_at` vaut `NULL` tant que la personne est inscrite.
- `activity_roles` : le **rôle** (`animateur`, `referent`, `correspondant`) d'une personne sur une activité, propre à l'application. Remplace `activity_users`. Clé primaire `(activity_id, person_id, role)`.
- `attendances` : la **présence**, rattachée à la séance et à l'inscription (`enrollment_id`), unique par couple.

**Règles d'intégrité :**

- Un référent est inscrit à son activité ; un animateur ne l'est pas. Des *triggers* SQLite refusent les écritures qui violent ces règles, chacun couvert par un test PHPUnit.
- « Au moins un animateur ou un référent » n'est **pas** une contrainte SQL (elle empêcherait de remplacer le dernier responsable). C'est un contrôle applicatif : l'administration et la synchronisation signalent les activités sans responsable.
- `people.pepsup_id` est `NOT NULL UNIQUE`, `enrollments` est unique par `(activity_id, person_id)`.

**Droits** : écriture des présences pour les animateurs et référents de l'activité (et l'administrateur) ; lecture seule des activités suivies et de leurs présences pour les correspondants ; tout pour l'administrateur ; l'inscrit simple n'a pas de compte. Les droits sont vérifiés côté serveur.

**Les rôles ne viennent jamais de la synchronisation Peps'up.** Elle écrit `people` et `enrollments` uniquement, et ne touche pas à `activity_roles`. Un référent qui quitte l'activité dans Peps'up est signalé à l'administrateur, son rôle n'est pas retiré.

**Historique conservé :**

- La synchronisation ne fait **jamais de `DELETE`** : une personne retirée d'une activité reçoit `left_at`, et le perd si elle revient.
- Les clés étrangères vers `enrollments`, `meetings`, `activities` et `people` depuis les données d'historique sont en `ON DELETE RESTRICT` : une suppression accidentelle échoue au lieu d'effacer des présences. `CASCADE` reste réservé aux tables sans historique (`activity_roles`, `devices`, `login_codes`).
- L'**effacement RGPD** se fait par **anonymisation** de la ligne `people` (nom et prénom remplacés, `pepsup_id` et e-mail vidés), pas par suppression : les statistiques de présence restent justes.
- `pull` renvoie aussi les inscriptions terminées, pour que les séances passées affichent les noms. La feuille d'appel d'une nouvelle séance ne propose que les inscrits dont `left_at` est nul.

**Non-inscrits présents :** table `guest_attendances` à part (séance, nom, prénom, commentaire libre, et `person_id` facultatif si la personne est un contact Peps'up connu). Ces personnes n'entrent pas dans `people`.

## Conséquences

- **Migration `002`** : reconstruction des tables (SQLite ne modifie pas une contrainte sur place), à écrire en **ajout** de `001`, qui reste inchangée. Les données de démonstration (`seed-demo.php`) sont à refaire ; il n'y a pas de données réelles.
- **Code** à adapter : `SyncService` (`pull` et `push`), `canAccess`, `AuthService`, `ContactMapper` et la future synchronisation, les tests, le schéma Dexie et les types de l'API. L'API garde les noms publics existants (`sessions`) ; `memberId` devient une référence d'inscription.
- **PRAGMA** : `foreign_keys = ON` doit être activé à chaque connexion PDO, sinon les `RESTRICT` ne protègent rien. À vérifier dans le code.
- **Connexion** : un contact Peps'up qui n'a aucun rôle ni `is_admin` ne peut pas se connecter, même s'il a une adresse e-mail.
- **Cahier des charges** : la notion de **référent** n'y figure pas ; à ajouter au § 11 avec l'accord du président. Le rôle correspondant passe de « modèle prêt » à « à faire » dans l'état d'avancement (§ 12) tant que la `002` n'est pas écrite.
- **À confirmer** : l'administrateur est-il toujours un contact Peps'up ? Sinon, `pepsup_id` devient nullable avec `CHECK (is_admin = 1 OR pepsup_id IS NOT NULL)`.
- **Non étudié** : les créneaux et sous-groupes d'une même activité (cahier § 11), qui pourraient demander un animateur par sous-groupe.
- **Registre RGPD** : mentionner l'anonymisation comme mode d'effacement.

## Alternatives écartées

- **Garder `members` rattaché à l'activité**, avec `UNIQUE(activity_id, pepsup_id)` et `left_at` : plus simple, mais une personne présente dans deux activités est dupliquée, il faut corriger son nom ou l'effacer ligne par ligne, et l'animateur n'a pas d'identité commune avec l'inscrit. Écarté au profit d'une identité unique.
- **Rôle global dans `people`** (comme `users.role`) : ne représente pas une personne animatrice d'une activité et participante d'une autre.
- **Contrainte SQL « au moins un responsable par activité »** : empêche de remplacer le dernier animateur sans astuce. Un contrôle applicatif suffit.
- **Suppression en cascade avec archivage séparé** : plus complexe qu'un `RESTRICT` plus `left_at`, et ne protège pas contre une erreur.
- **Non-inscrits présents dans `people`** : ils ne sont pas forcément des contacts Peps'up, et cela gonflerait le référentiel avec des personnes de passage.
