# Synchronisation avec Peps'up

> **Statut :** validée le 22 décembre 2026, sauf les points ouverts (§ 8). Seuls existent le client de l'API, la réduction des contacts aux champs utiles et le rapprochement des personnes ayant un rôle. L'import des inscrits, le découpage en connecteurs et l'administration restent à écrire.

## 1. Objectif

Renseigner automatiquement la base avec les personnes et les inscriptions tenues dans l'outil de gestion des adhérents du foyer, sans ressaisie.

- **Administrateur** : configure ce qui est suivi, lance une synchronisation, traite les anomalies.
- **Animateur, référent** : trouve sur sa feuille de présence les inscrits à jour, et peut les joindre.

Peps'up est le premier outil pris en charge. Le produit étant libre, un autre foyer doit pouvoir brancher le sien sans réécrire les règles.

## 2. Cahier des charges

[§ 2](../cahier-des-charges/README.md) (référentiel maître), [§ 6](../cahier-des-charges/README.md) (configuration), [§ 8](../cahier-des-charges/README.md) (synchronisation).

Écart : le cahier parle de « sélectionner les activités Peps'up à suivre ». Les activités et les créneaux sont créés dans l'application, puis reliés à une **offre** de Peps'up ([0011](../technique/decisions/0011-roles-par-activite-et-historique.md)).

## 3. Découpage : connecteur et synchronisation

```mermaid
flowchart LR
    source["Outil du foyer<br/>Peps'up, fichier CSV…"] --> connecteur["Connecteur<br/>propre à l'outil"]
    connecteur --> format["Format commun"]
    format --> synchro["Synchronisation<br/>commune"]
    synchro --> base[("Base")]
```

Le connecteur **lit** sa source et rend un instantané complet, ou échoue. Il n'écrit rien en base. La synchronisation applique les règles et ne connaît pas la source.

| Liste | Champs |
|---|---|
| Offres (ce à quoi on s'inscrit) | référence, libellé |
| Personnes | référence, prénom, nom, e-mail, téléphone, mineur (oui, non, inconnu) |
| Inscriptions | référence de la personne, référence de l'offre, référence du titulaire du dossier |
| Équipe (facultatif) | référence de la personne |

Le connecteur d'un foyer se choisit dans la configuration du serveur.

### Connecteur Peps'up

| Format commun | Source (voir [pepsup.md](../technique/pepsup.md)) |
|---|---|
| Offre | nom du produit, lu dans `joinRequestProducts[].displayProductPrice` ; il sert aussi de référence, faute d'identifiant |
| Inscription | dossier `VALIDATED` et non remboursé, produit hors liste d'attente (`inQueue`) ; la saison est celle des dates du dossier, le produit n'en porte pas |
| Titulaire | `ownerId` du dossier |
| Personne | `/contacts`, rapprochée par `membreId` ; le mobile, à défaut le fixe ; `age` sert à dire « mineur » et n'est pas conservé |
| Équipe | membres des groupes fixes désignés en configuration |

L'API est limitée à 10 appels par minute : une lecture complète prend environ 4 minutes. Aucun appel n'a lieu pendant le pointage.

## 4. Comportement

### 4.1 Ce qui est automatique, ce qui est manuel

| Donnée | Origine |
|---|---|
| Inscrits d'un créneau, arrivées et départs | Synchronisation |
| Nom, e-mail, téléphone, proche à joindre | Synchronisation |
| Liste des offres à relier | Synchronisation |
| Vacances scolaires et jours fériés | Déjà géré à part |
| Activités : nom, catégorie, description, saison | Administrateur |
| Créneaux : jour et heures (sans horaire pour une activité hebdomadaire, 4.3) ; libellé | Équipe de l'activité, validés par le correspondant |
| Lien entre un créneau et une offre | Administrateur |
| Rôles : animateur, référent, correspondant | Administrateur |
| Séances pendant les vacances ou les jours fériés | Administrateur, si différent du défaut |
| Ouverture et activation d'une saison | Administrateur |
| Clé d'API, zone scolaire, premier administrateur | À l'installation |

La synchronisation ne crée et ne modifie **jamais** les activités, les créneaux, les rôles ni les présences.

### 4.2 Mise en place, puis à chaque saison

1. La saison est préparée dans l'application : activités, rôles, créneaux proposés puis validés ([0017](../technique/decisions/0017-preparation-de-la-saison.md)).
2. L'administrateur lance une première synchronisation : elle lit les offres et les membres de l'équipe.
3. Il relie chaque créneau validé à une offre et active la saison.
4. Il synchronise à nouveau, puis contrôle les effectifs.

Les offres non reliées sont ignorées : les adhésions, licences et réductions de Peps'up ne demandent aucun réglage.

La synchronisation ne traite que les créneaux validés de la saison active ; ceux des autres saisons restent en l'état.

### 4.3 Cours à horaire individuel

Pour les cours d'instrument (guitare, piano, batterie…), chaque élève a **un cours par semaine à son propre horaire**. Peps'up vend un produit par instrument, sans horaire.

- L'activité est **hebdomadaire** : son créneau, sans jour ni heure, est relié au produit de l'instrument.
- Il a **une feuille de présence par semaine**, avec tous les élèves. Le professeur la complète au fil des cours et la valide en fin de semaine : les élèves non pointés sont alors absents. Pour un élève dont le cours n'a pas eu lieu, le professeur indique « pas de cours » ou « cours annulé, à rattraper » ; aucun des deux ne compte dans l'assiduité. Pour les autres activités, ces états n'existent pas : on annule la séance entière, à rattraper ou non, sans pointage.
- Une semaine entière de vacances n'a pas de feuille.
- La relance porte sur une semaine terminée dont la feuille n'est pas validée.

La synchronisation est la même que pour les autres créneaux. Le modèle correspondant est proposé dans [0016](../technique/decisions/0016-creneaux-hebdomadaires-et-cours-annules.md).

### 4.4 Déclenchement

- Chaque nuit, par une tâche planifiée.
- À la demande de l'administrateur. La synchronisation s'exécute en arrière-plan.
- Une seule à la fois.

### 4.5 Étapes

1. Le connecteur lit toute la source. Si la lecture est incomplète, on s'arrête sans rien écrire.
2. La synchronisation calcule les changements et vérifie le garde-fou (4.8).
3. Elle écrit tout en une seule transaction.
4. Elle enregistre un compte rendu : date, résultat, nombres, anomalies.

### 4.6 Règles

**Inscriptions**
- Nouvelle inscription à une offre reliée : ajoutée au créneau.
- Inscription disparue : close (`left_at`), jamais supprimée ; les présences passées restent.
- Retour d'une personne partie : la même inscription est rouverte.
- Créneau délié ou relié à une autre offre : les inscriptions qui n'en relèvent plus sont closes.

**Personnes et coordonnées** ([0007](../technique/decisions/0007-donnees-minimales.md), [0015](../technique/decisions/0015-contact-familial.md))
- On reconnaît une personne à sa référence dans la source. À défaut (compte créé à la main), par l'e-mail, et aussi par le nom si l'adresse est partagée.
- Le proche à joindre est le titulaire du dossier, quand ce n'est pas l'inscrit lui-même. Il est enregistré même s'il n'est inscrit à rien.
- Un mineur qui a un proche à joindre ne garde ni e-mail ni téléphone.
- Un majeur qui a un proche à joindre ne garde que les coordonnées qui lui sont propres.
- Un âge inconnu vaut « mineur ».
- Une adresse n'appartient qu'à une personne. Si plusieurs la partagent, elle va à celle qui a un rôle, sinon au titulaire du compte ; dans le doute, à personne, et l'anomalie est signalée.

**Équipe**
- Les membres de l'équipe sont enregistrés pour pouvoir leur attribuer un rôle. Ils n'en reçoivent aucun d'office.
- Une personne qui quitte l'équipe ou un créneau garde son rôle ; l'administrateur est averti.

### 4.7 Anomalies signalées

| Anomalie | Effet | Action attendue |
|---|---|---|
| Offre reliée introuvable (renommée ou retirée) | Les inscriptions du créneau sont conservées | Relier le créneau à nouveau |
| Créneau sans offre | Aucun inscrit | Le relier |
| Activité sans animateur ni référent, ou sans correspondant | Aucun blocage | Attribuer un rôle |
| Personne ayant un rôle non retrouvée, ou sans adresse propre | Elle ne peut pas se connecter, ou garde ses anciennes données | Corriger dans la source |
| Inscrit sans aucun moyen de le joindre | « Pas de coordonnées » sur sa fiche | Corriger dans la source |

### 4.8 Erreurs et garde-fou

- Source injoignable, clé refusée, limite d'appels dépassée, réponse illisible : on réessaie, puis on abandonne. Les dernières données valides restent, et l'échec est journalisé.
- Si la synchronisation devait clore plus de **30 %** des inscriptions actives, elle n'écrit rien et demande confirmation à l'administrateur (seuil à ajuster).
- Les journaux et comptes rendus techniques ne contiennent ni donnée personnelle ni secret.
- Hors ligne, l'application garde les inscrits reçus à sa dernière synchronisation avec le serveur.

## 5. Écrans

À concevoir avec l'administration, utilisables sur téléphone, tablette et ordinateur.

| Écran | Contenu | États à prévoir |
|---|---|---|
| Synchronisation | dernière réussite, lancement manuel, compte rendu, anomalies | jamais lancée, en cours, réussie, échouée, à confirmer |
| Activités et créneaux | saisie, choix de l'offre d'un créneau, effectif | aucune offre lue, offre introuvable |
| Rôles | choix parmi l'équipe, ou recherche d'une personne connue | personne sans adresse propre |

Pour la mise en place initiale, un import par fichier des activités, créneaux et rôles éviterait une longue saisie.

## 6. Données

| Table | Champs écrits par la synchronisation |
|---|---|
| `people` | `external_id`, prénom, nom, e-mail, téléphone, `contact_id` |
| `enrollments` | `slot_id`, `person_id`, `left_at` |

Le schéma porte déjà les références externes (`people.external_id`, `slots.external_offer`) et la saison suivie, qui est la saison `active` de `seasons` ([0017](../technique/decisions/0017-preparation-de-la-saison.md)). Restent à créer avec la synchronisation : la table des comptes rendus et celle des offres lues.

## 7. Critères d'acceptation

- [ ] Une inscription validée à une offre reliée apparaît sur le créneau après synchronisation.
- [ ] Une demande en liste d'attente, ou d'une autre saison, n'apparaît pas.
- [ ] Un départ clôt l'inscription et conserve les présences.
- [ ] Deux synchronisations de suite sur la même source ne changent rien à la seconde.
- [ ] Une lecture interrompue ou en échec ne modifie pas la base.
- [ ] Une offre renommée est signalée et ne désinscrit personne.
- [ ] La synchronisation ne modifie ni les activités, ni les créneaux, ni les rôles, ni les présences.
- [ ] Seuls les champs prévus sont conservés ; les règles des mineurs et du proche à joindre sont vérifiées par des tests.
- [ ] La limite de 10 appels par minute est respectée, y compris lors d'un lancement manuel.
- [ ] Les tests de la synchronisation n'utilisent que le format commun, sans Peps'up.

## 8. Points ouverts

- Une activité suivie **deux fois par semaine** et vendue en un seul produit demande qu'une offre alimente deux créneaux, ce que le schéma ne permet pas. Existe-t-il de tels cas ?
- **Dossiers remboursés** (`joinFileStatus` à `REFUNDED`) : ils restent `VALIDATED` avec leurs produits, pour un montant nul. La synchronisation les écarte ; à confirmer auprès du secrétariat.
- **Saisons passées** : tous les dossiers lus en décembre 2026 sont de la saison 2026-2027. On ignore si l'API conserve les précédentes (à demander à Peps'up).
- La liste obtenue par les dossiers correspond-elle au groupe dynamique de Peps'up, qui filtre aussi sur la catégorie « Adhérent » ? À comparer avec un export CSV.
- **RGPD** : accord du CA et registre pour les coordonnées, les titulaires non inscrits et l'équipe ; durée de conservation d'une personne sans inscription ni rôle.

## 9. Décisions liées

- [0007 — Peps'up maître, lecture seule, données minimales](../technique/decisions/0007-donnees-minimales.md)
- [0011 — Créneaux, rôles par activité, identité unique, historique conservé](../technique/decisions/0011-roles-par-activite-et-historique.md)
- [0015 — Familles : un proche à contacter](../technique/decisions/0015-contact-familial.md)
- [0016 — Créneaux hebdomadaires et cours annulés](../technique/decisions/0016-creneaux-hebdomadaires-et-cours-annules.md)
- Le découpage en connecteurs (§ 3) mérite sa propre décision.
