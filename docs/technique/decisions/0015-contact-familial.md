# 0015 — Familles : un proche à contacter

- **Statut** : Acceptée
- **Date** : 2026-12-22

## Contexte

Dans Peps'up, un membre d'une famille a en général un compte avec son adresse et inscrit toute la famille. Les autres membres portent le plus souvent cette adresse, ou aucune qui leur soit propre. Les animateurs, référents et correspondants ont, eux, leur adresse personnelle. L'exploration de l'API le confirme, à quelques exceptions près : environ la moitié des contacts partagent une adresse. Or `people.email` est unique, car il sert à la connexion.

## Décision

- `people.email` reste **unique** et désigne l'adresse **propre** à la personne.
- `people.contact_id` désigne le **membre de la famille à joindre** pour une personne qu'il a inscrite (`NULL` = elle-même). Ce proche est une ligne de `people`, même s'il n'est inscrit à rien.
- Le proche est le **titulaire du dossier d'adhésion** (`ownerId` de `/dossiers-adhesions`), quand ce n'est pas l'inscrit lui-même.
- Pour une personne qui a un proche à contacter : un mineur ne garde ni e-mail ni téléphone ; un majeur ne garde que ceux qui diffèrent de ceux du proche et ne sont ceux de personne d'autre.
- Une personne ayant un rôle garde sa propre adresse. Elle est rapprochée de Peps'up par e-mail, et aussi par le nom si l'adresse est partagée ; dans le doute, pas de rapprochement.
- L'application montre les coordonnées de la personne, à défaut celles du proche, en le nommant.

## Conséquences

- La connexion ne change pas. Un inscrit sans adresse propre ne peut pas se connecter.
- Des personnes non inscrites (le titulaire d'un dossier) sont conservées, avec nom, e-mail et téléphone : à porter au registre RGPD avec le complément de [0007](0007-donnees-minimales.md).
- L'effacement d'un proche se fait par anonymisation, comme pour toute personne.
- L'import des inscrits, qui applique ces règles, reste à écrire.
- Un rôle dont l'adresse n'est pas personnelle ne peut pas être distingué : l'administrateur doit corriger l'adresse dans Peps'up.

## Alternatives écartées

- E-mail non unique : on ne saurait plus qui se connecte avec une adresse partagée.
- Copier les coordonnées du proche sur chaque inscrit : doublons, et l'on perd qui répond.
- Une table des familles : plus qu'il n'en faut, seul le proche à joindre sert.
