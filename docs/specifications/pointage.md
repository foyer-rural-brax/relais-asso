# Pointage d'une séance

> **Statut : brouillon**, à valider avec au moins un animateur (ticket [#20](https://github.com/foyer-rural-brax/relais-asso/issues/20)). Les choix marqués *(proposé)* ne viennent pas du cahier des charges et sont à confirmer (§ 8).

## 1. Objectif et utilisateurs

Remplir la feuille de présence d'une séance en quelques secondes, même sans réseau, puis pouvoir le corriger.

Seuls les animateurs et référents de l'activité écrivent ; les correspondants et les administrateurs lisent seulement (un administrateur écrit uniquement s'il est aussi animateur ou référent de l'activité) ; les inscrits simples n'ont pas accès (voir [acteurs](acteurs.md#4-droits)).

Vocabulaire : « séance » à l'écran, `session` dans le code ; une séance est **une date d'un créneau**.

## 2. Cahier des charges

[§ 3, § 7, § 11 et annexe A](../cahier-des-charges/README.md).

| Partie | Ticket | Jalon |
|---|---|---|
| Remplir la feuille de présence | [#12](https://github.com/foyer-rural-brax/relais-asso/issues/12) | Démo du 7 janvier 2027 |
| Consulter et corriger | [#13](https://github.com/foyer-rural-brax/relais-asso/issues/13) | Démo du 7 janvier 2027 |
| Séance annulée | [#14](https://github.com/foyer-rural-brax/relais-asso/issues/14) | Démo du 7 janvier 2027 |
| Non-inscrits présents | [#15](https://github.com/foyer-rural-brax/relais-asso/issues/15) | Démo du 7 janvier 2027 |

## 3. Comportement

### 3.1 Remplir la feuille de présence

1. Depuis l'accueil, ouvrir une activité : ses séances s'affichent, de la plus récente à la plus ancienne (huit semaines, puis « Séances plus anciennes »), avec leur état *à faire*, *en cours* ou *terminé*.
2. Toucher une séance ouvre sa feuille de présence. **Aucune date n'est saisie** ; les séances futures ne sont pas proposées. Les jours sans séance (vacances scolaires, jours fériés) ne sont pas listés, sauf si un appel y est déjà saisi. Par défaut il n'y a pas de séance ces jours-là ; l'activité peut dire le contraire, et chaque créneau peut forcer son propre réglage. Les animateurs, référents et administrateurs le modifient depuis la fiche d'activité, en ligne seulement. Les séances exceptionnelles ou déplacées, hors du jour habituel, seront traitées plus tard.
3. La feuille liste les inscrits du créneau dont `leftAt` est vide, triés par nom puis prénom *(proposé)*, tous « non renseignés ».
4. « Tous présents » marque présents **tous** les inscrits, y compris ceux déjà marqués absents.
5. Chaque inscrit a trois états : **présent** (vert), **absent** (rouge), **non renseigné** (gris). Toucher une ligne les fait tourner : non renseigné → présent → absent → non renseigné.
6. Chaque marque est enregistrée dès qu'elle est posée, puis envoyée aussitôt, ou au retour du réseau, **sans attendre la validation**.
7. « Valider la feuille » fait passer la feuille de présence à l'état **terminé**. C'est un état, pas un envoi des présences. Le bouton est toujours actif : **à la validation, les inscrits « non renseigné » passent à « absent »**. Sur un appel terminé, toucher une ligne bascule seulement entre présent et absent *(proposé)*.
8. L'application indique si la feuille est en cours ou terminée, et s'il reste des éléments à envoyer.

Cas particuliers :

- **Saisie interrompue** : les marques posées sont déjà enregistrées, les autres restent « non renseigné » ; la feuille reste « en cours ».
- **Feuille déjà remplie** pour ce créneau et cette date : elle s'ouvre avec les marques enregistrées ; toute modification s'ajoute sans doublon. Une feuille terminée reste terminée après une correction *(proposé)*.
- **Feuille ouverte sans rien pointer** : aucune séance n'est créée *(proposé)*.
- **Deux animateurs en parallèle** : une seule séance par créneau et par date ; pour chaque inscrit, le dernier envoi reçu par le serveur l'emporte ([ADR 0004](../technique/decisions/0004-pwa-hors-ligne.md)). Si cet envoi remplace une marque d'une autre personne que son auteur n'avait pas vue, l'application le lui dit (activité, date, personne, inscrits) ; la valeur remplacée reste dans la trace (§ 3.2). La feuille s'actualise à son ouverture et au retour dans l'application.
- **Sous-groupes** (par niveau, par exemple) : ce sont des créneaux de l'activité, chacun avec son libellé, ses inscrits, ses séances et ses feuilles de présence.
- **Inscrit arrivé après la validation** : il apparaît « non renseigné » si l'on rouvre la feuille ; la feuille reste terminée.
- **Créneau sans inscrit** : message explicite, validation impossible *(proposé)*.
- **Validation pendant qu'un autre appareil pointe** : le passage à « absent » ne remplace jamais une marque « présent » ou « absent » déjà reçue d'un autre appareil ; il est appliqué par le serveur à la réception de la validation *(proposé)*.
- **Hors ligne** : tout fonctionne sur les données locales ; l'envoi part au retour du réseau.
- **Serveur injoignable** : l'en-tête indique « Hors ligne », un bandeau dit que les données sont enregistrées et seront envoyées au retour du réseau ; l'application réessaie toutes les 30 secondes.
- **Connexion expirée** : un bandeau invite à se reconnecter ; les saisies sont conservées.
- **Envoi refusé par le serveur** (droits retirés, par exemple) : la saisie est conservée et l'utilisateur est averti.
- **Correspondant ou administrateur** (sans rôle d'animateur ou de référent) : feuille en lecture seule, sans « Tous présents », ni changement de présence, ni « Valider ».

### 3.2 Consulter et corriger

L'historique d'une activité liste les séances de la plus récente à la plus ancienne : date, créneau, nombre de présents et d'absents, ou « Annulée ». Ouvrir une séance affiche les personnes pointées à l'époque, même parties depuis. La correction suit les règles de 3.1 ; aucun délai limite n'est imposé tant que les règles de correction ne sont pas fixées *(proposé)*. Toute valeur remplacée est tracée (auteur, date de réception par le serveur, ancienne et nouvelle valeur), de même qu’une présence ajoutée à un appel terminé ; la première saisie ne l’est pas. La trace se consulte à partir de [#56](https://github.com/foyer-rural-brax/relais-asso/issues/56) (pas d’écran pour la démo).

Une feuille de présence est **à remplir** quand la séance est passée (la semaine, pour un cours hebdomadaire), non annulée et non validée. La liste des activités en donne le nombre sur les huit dernières semaines ; la liste des séances les signale (« Manquant », ou « Non terminé » s'il est commencé). Le correspondant les voit comme l'équipe ; il n'est prévenu qu'avec les relances ([#52](https://github.com/foyer-rural-brax/relais-asso/issues/52)).

### 3.3 Séance annulée

« Déclarer une annulation » (liste des séances) ou « La séance n'a pas lieu » (feuille de présence) : créneau, date (future admise), motif facultatif de 200 caractères au plus. Réservée aux animateurs et référents, possible hors ligne. Une séance annulée n'est pas un appel manquant et ne déclenche pas de relance. L'annulation est réversible ; les présences déjà saisies sont conservées mais exclues des statistiques *(proposé)*.

Une séance annulée peut être **à rattraper** : elle reste due tant qu'un rattrapage n'est pas programmé, à une autre date du même créneau. L'annulation n'est plus réversible une fois la séance rattrapée.

**Cours à horaire individuel** ([0016](../technique/decisions/0016-creneaux-hebdomadaires-et-cours-annules.md)) : une feuille par semaine. Le toucher fait tourner présent, absent et non renseigné ; le bouton « autres états » propose aussi « pas de cours » et « cours annulé, à rattraper », avec la date du rattrapage. La validation de la semaine en cours demande confirmation s'il reste des élèves non renseignés. La liste des séances affiche ce qui reste à rattraper.

### 3.4 Non-inscrits présents

Depuis la feuille : prénom, nom, commentaire facultatif de 200 caractères au plus (« vient tester », « va s'inscrire »). Aucune coordonnée. La personne n'entre pas dans le référentiel et n'est pas comptée parmi les présents inscrits ; le correspondant peut la consulter.

Réservé aux animateurs et référents, possible hors ligne, tant que la séance n'est ni annulée ni à venir. Une saisie faite par erreur se retire, après confirmation ; on ne la modifie pas *(proposé)*.

## 4. Écrans

Référence : [annexe A, écran 2](../cahier-des-charges/images/annexe-a-ihm-animateur.png).

De haut en bas : activité, créneau et date ; compteur « n présents • n absents • n non renseignés » ; « Tous présents » ; liste ; « Valider la feuille », toujours visible. Un indicateur discret signale ce qui reste à envoyer.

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
| Trace des corrections | `attendance_history`, alimentée par la base (epic [#54](https://github.com/foyer-rural-brax/relais-asso/issues/54)) |
| Synchronisation | validation et annulation dans `push` ; nouveaux champs et non-inscrits dans `pull` |

Une séance non annulée et non validée compte comme une feuille non terminée ; les relances la traitent comme à remplir *(proposé)*.

### Synchronisation

- Identifiants déterministes (UUID v5) pour la séance (créneau + date) et la présence (séance + inscription) : `server/src/Sync/Ids.php` et `app/src/sync/ids.ts`.
- `guest.upsert` et `guest.delete` ajoutent et retirent un non-inscrit ; la réception remplace la liste locale, sauf les saisies en attente.
- `session.validate` termine la feuille de présence. Ensuite, un « non renseigné » envoyé en retard vaut absent.
- Un élément refusé reste sur l'appareil et est signalé ; il n'est pas renvoyé.
- Une saisie lance l'envoi ; une réception ne remplace pas une saisie en attente.

## 6. Critères d'acceptation

Les termes « non pointé » et « à pointer » de l'annexe A et de [#12](https://github.com/foyer-rural-brax/relais-asso/issues/12) deviennent « non renseigné ».

Feuille de présence (démo) : les critères de [#12](https://github.com/foyer-rural-brax/relais-asso/issues/12), et :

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

1. Une feuille remplie mais non validée doit-elle être relancée ?
2. La liste se lit-elle mieux par nom ou par prénom ?
3. Jusqu'à quand peut-on corriger une feuille de présence ?
4. Peut-on remplir une feuille de présence à l'avance ?
5. Deux animateurs pointent-ils réellement la même séance ?
