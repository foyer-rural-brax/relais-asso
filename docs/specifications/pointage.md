# Pointage d'une séance

> **Statut : brouillon**, à valider avec au moins un animateur (ticket [#20](https://github.com/foyer-rural-brax/relais-asso/issues/20)). Les choix marqués *(proposé)* ne viennent pas du cahier des charges et sont à confirmer (§ 8).

## 1. Objectif et utilisateurs

Faire l'appel d'une séance en quelques secondes, même sans réseau, puis pouvoir le corriger.

Seuls les animateurs et référents de l'activité écrivent ; les correspondants et les administrateurs lisent seulement (un administrateur écrit uniquement s'il est aussi animateur ou référent de l'activité) ; les inscrits simples n'ont pas accès (voir [acteurs](acteurs.md#4-droits)).

Vocabulaire : « séance » à l'écran, `session` dans le code ; une séance est **une date d'un créneau**.

## 2. Cahier des charges

[§ 3, § 7, § 11 et annexe A](../cahier-des-charges/README.md).

| Partie | Ticket | Jalon |
|---|---|---|
| Faire l'appel | [#12](https://github.com/foyer-rural-brax/relais-asso/issues/12) | Démo du 7 janvier 2027 |
| Consulter et corriger | [#13](https://github.com/foyer-rural-brax/relais-asso/issues/13) | v1 |
| Séance annulée | [#14](https://github.com/foyer-rural-brax/relais-asso/issues/14) | v1 |
| Non-inscrits présents | [#15](https://github.com/foyer-rural-brax/relais-asso/issues/15) | v2 |

## 3. Comportement

### 3.1 Faire l'appel

1. Depuis « Mes activités », toucher « Faire l'appel ».
2. L'application propose le créneau et la date : la séance du jour s'il y en a une, sinon la dernière occurrence passée d'un créneau de l'activité. Les deux sont modifiables ; une date future est refusée *(proposé)*.
3. La feuille liste les inscrits du créneau dont `leftAt` est vide, triés par nom puis prénom *(proposé)*, tous « non renseignés ».
4. « Tous présents » marque présents **tous** les inscrits, y compris ceux déjà marqués absents.
5. Chaque inscrit a trois états : **présent** (vert), **absent** (rouge), **non renseigné** (gris). Toucher une ligne les fait tourner : non renseigné → présent → absent → non renseigné.
6. Chaque marque est enregistrée dès qu'elle est posée, puis envoyée aussitôt, ou au retour du réseau, **sans attendre la validation**.
7. « Valider l'appel » fait passer l'appel à l'état **terminé**. C'est un état, pas un envoi des présences. Il est toujours actif : **à la validation, les inscrits « non renseigné » passent à « absent »**. Sur un appel terminé, toucher une ligne bascule seulement entre présent et absent *(proposé)*.
8. L'application indique si l'appel est en cours ou terminé, et s'il reste des éléments à envoyer.

Cas particuliers :

- **Saisie interrompue** : les marques posées sont déjà enregistrées, les autres restent « non renseigné » ; l'appel reste « en cours ».
- **Feuille déjà remplie** pour ce créneau et cette date : elle s'ouvre avec les marques enregistrées ; toute modification s'ajoute sans doublon. Un appel terminé reste terminé après une correction *(proposé)*.
- **Feuille ouverte sans rien pointer** : aucune séance n'est créée *(proposé)*.
- **Deux animateurs en parallèle** : une seule séance par créneau et par date ; pour chaque inscrit, le dernier envoi reçu par le serveur l'emporte ([ADR 0004](../technique/decisions/0004-pwa-hors-ligne.md)).
- **Inscrit arrivé après l'appel** : il apparaît « non renseigné » si l'on rouvre la feuille ; l'appel reste terminé.
- **Créneau sans inscrit** : message explicite, validation impossible *(proposé)*.
- **Validation pendant qu'un autre appareil pointe** : le passage à « absent » ne remplace jamais une marque « présent » ou « absent » déjà reçue d'un autre appareil ; il est appliqué par le serveur à la réception de la validation *(proposé)*.
- **Hors ligne** : tout fonctionne sur les données locales ; l'envoi part au retour du réseau.
- **Envoi refusé par le serveur** (droits retirés, par exemple) : la saisie est conservée et l'utilisateur est averti.
- **Correspondant ou administrateur** (sans rôle d'animateur ou de référent) : feuille en lecture seule, sans « Tous présents », ni changement de présence, ni « Valider ».

### 3.2 Consulter et corriger

L'historique d'une activité liste les séances de la plus récente à la plus ancienne : date, créneau, nombre de présents et d'absents, ou « Annulée ». Ouvrir une séance affiche les personnes pointées à l'époque, même parties depuis. La correction suit les règles de 3.1 ; aucun délai limite n'est imposé tant que les règles de correction ne sont pas fixées *(proposé)*. Chaque changement est tracé (auteur, date, ancienne et nouvelle valeur).

### 3.3 Séance annulée

« Déclarer une annulation » : créneau, date (future admise), motif facultatif. Une séance annulée n'est pas un appel manquant et ne déclenche pas de relance. L'annulation est réversible ; les présences déjà saisies sont conservées mais exclues des statistiques *(proposé)*.

### 3.4 Non-inscrits présents

Depuis la feuille : prénom, nom, commentaire (« vient tester », « va s'inscrire »). Aucune coordonnée. La personne n'entre pas dans le référentiel ; le correspondant peut la consulter.

## 4. Écrans

Référence : [annexe A, écran 2](../cahier-des-charges/images/annexe-a-ihm-animateur.png).

De haut en bas : activité, créneau et date ; compteur « n présents • n absents • n non renseignés » ; « Tous présents » ; liste ; « Valider l'appel », toujours visible. Un indicateur discret signale ce qui reste à envoyer.

- Chaque état se distingue par la couleur (vert, rouge, gris) **et** par un libellé ou une icône *(proposé)*.
- Toute la ligne est cliquable, hauteur d'au moins 44 px, utilisable au clavier *(proposé)*.
- **Téléphone** (référence) : une colonne. **Tablette et ordinateur** : largeur utile plus grande, liste en plusieurs colonnes si la place le permet, sans défilement horizontal, en portrait comme en paysage (cahier § 11).
- États à prévoir : chargement, aucun inscrit, hors ligne, envoi en attente, envoi refusé, lecture seule.

## 5. Données

Existant : `slots`, `enrollments`, `sessions`, `attendances`, `guest_attendances` ([schéma](../../server/migrations/001_init.sql)).

À ajouter (avant la première mise en service, `001_init.sql` peut être réécrite) :

| Besoin | Proposition |
|---|---|
| État terminé : qui a validé et quand (cahier § 7) | `sessions.validated_by`, `sessions.validated_at` |
| Qui a pointé | `attendances.updated_by`, en plus de `updated_at` |
| Retour à « non renseigné » | `attendances.present` accepte `NULL`, dans la base et dans `push` |
| Annulation | `sessions.cancelled_at`, `sessions.cancel_reason` |
| Trace des corrections | table d'historique (epic [#54](https://github.com/foyer-rural-brax/relais-asso/issues/54)) |
| Synchronisation | validation et annulation dans `push` ; nouveaux champs et non-inscrits dans `pull` |

Une séance non annulée et non validée compte comme un appel non terminé ; les relances la traitent comme manquante *(proposé)*.

### Points du code à corriger avec #12

Droits : `SyncService::canWrite` autorise encore tout administrateur à écrire les présences.

Pertes possibles, relevées à la lecture et pas encore reproduites par un test :

1. **Même séance créée sur deux appareils** : le second identifiant est ignoré par le serveur (`INSERT OR IGNORE`), puis ses présences sont refusées. *Proposition* : identifiants déterministes (UUID v5) pour la séance (créneau + date) et la présence (séance + inscription).
2. **Refus ignorés** : `flush()` supprime toute la file, y compris les éléments que le serveur a rejetés. La saisie est perdue sans message.
3. **Ordre d'envoi** : la file est triée par `createdAt` à la milliseconde ; à égalité, une présence peut partir avant sa séance et être refusée.
4. **Déclenchement** : rien ne lance la synchronisation après une saisie (seulement au lancement, à la connexion et au retour du réseau).

## 6. Critères d'acceptation

Les termes « non pointé » et « à pointer » de l'annexe A et de [#12](https://github.com/foyer-rural-brax/relais-asso/issues/12) deviennent « non renseigné ».

Appel (démo) : les critères de [#12](https://github.com/foyer-rural-brax/relais-asso/issues/12), et :

- [ ] Avant validation, un inscrit marqué peut revenir à « non renseigné », et ce retour est transmis.
- [ ] À la validation, chaque inscrit « non renseigné » passe à « absent », sans écraser une marque saisie sur un autre appareil.
- [ ] Chaque marque est conservée et envoyée sans attendre la validation, y compris après fermeture de l'application.
- [ ] Deux appareils pointant la même séance hors ligne aboutissent à une seule séance, sans saisie perdue.
- [ ] Un envoi refusé reste visible et n'est pas supprimé.
- [ ] Un correspondant ou un administrateur sans rôle d'animateur ou de référent ne peut rien modifier (vérifié côté serveur).
- [ ] L'auteur et la date de chaque marque, puis de la validation, sont enregistrés.

Correction, annulation et non-inscrits : les critères de [#13](https://github.com/foyer-rural-brax/relais-asso/issues/13), [#14](https://github.com/foyer-rural-brax/relais-asso/issues/14) et [#15](https://github.com/foyer-rural-brax/relais-asso/issues/15).

## 7. Décisions liées

- [0004 — PWA hors-ligne](../technique/decisions/0004-pwa-hors-ligne.md)
- [0011 — Créneaux, rôles par activité, historique](../technique/decisions/0011-roles-par-activite-et-historique.md)

## 8. À valider avec un animateur

1. Un appel pointé mais non validé doit-il être relancé ?
2. La liste se lit-elle mieux par nom ou par prénom ?
3. Jusqu'à quand peut-on corriger un appel ?
4. Peut-on faire l'appel à l'avance ?
5. Deux animateurs pointent-ils réellement la même séance ?
6. Les non-inscrits (prévus en v2) sont-ils nécessaires dès la première mise en service ?
