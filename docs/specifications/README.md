# Spécifications

> **En cours de rédaction** (la page [acteurs et utilisateurs](acteurs.md) est écrite, la [synchronisation](synchronisation-pepsup.md) est validée, le [pointage](pointage.md) est en brouillon). Ce dossier reçoit les spécifications fonctionnelles détaillées : le comportement attendu de chaque fonction (écrans, règles métier, cas limites, critères d'acceptation), précis assez pour développer et tester.

Elles découlent du [cahier des charges](../cahier-des-charges/README.md) (le *quoi*, à haut niveau) et s'appuient sur la [documentation technique](../technique/README.md) (le *comment*). Les écrans définitifs seront validés avec les animateurs.

## Spécifications prévues

Une page par fonction, dans l'ordre où on les développe, chacune liée au paragraphe du cahier qu'elle détaille :

| Spécification | Cahier | Points à préciser |
|---|---|---|
| [Acteurs et utilisateurs](acteurs.md) | § 3, § 9, § 11 | *rédigée* : rôles par activité, droits, points ouverts |
| [Pointage d'une séance](pointage.md) | § 3, annexe A | *brouillon*, à valider avec un animateur |
| Correction et annulation d'une séance | § 3, § 7 | délai de correction, trace des modifications, séance annulée |
| Non-inscrits présents | § 3, § 11 | saisie, commentaire, destinataires |
| Export de la liste des adhérents | § 3 | champs (e-mail, téléphone), droits, données personnelles |
| [Synchronisation Peps'up](synchronisation-pepsup.md) | § 8 | *validée* : connecteurs, automatique et manuel, départs, échecs |
| Tableau de bord administrateur | § 4, annexe B | indicateurs, états d'une activité, filtres, exports |
| Relances automatiques | § 5 | calendrier, vacances, fréquence par activité, historique |
| Configuration | § 6, annexe C | activités suivies, affectations, planning, modèles de messages |
| Archivage et conservation | § 7 | durée, règles de correction, RGPD |

## Vocabulaire

L'application dit **feuille de présence**, pas « appel » : la feuille se remplit après la séance, de mémoire, et non en faisant l'appel comme à l'école. Elle est *à remplir*, *en cours* ou *terminée* ; on la *valide*. Le cahier des charges et les décisions antérieures, documents datés, gardent le mot « appel » ; les noms dans le code et les adresses `/appel/…` aussi.

## Écrans et navigation

Communs à toutes les fonctions de l'application :

- **En-tête** toujours visible pendant le défilement : icône et nom de l'application, état de la connexion et saisies en attente.
- **Retour au défilement** (règle de tous les écrans qui ont un lien de retour) : quand le haut de la page sort de l'écran, l'en-tête montre sur une ligne la flèche de retour et le titre, à la place de la marque. La feuille de présence y ajoute la date de la séance. Composant `app/src/PageHead.vue`.
- **Menu principal** en bas sur téléphone, à gauche à partir de 768 px. L'onglet actif a une pastille pleine et un libellé en gras. Le menu est masqué sur téléphone pendant la saisie d'une feuille de présence.

| Onglet | Contenu |
|---|---|
| Accueil | « Mes feuilles de présence » (activités que j'anime ou dont je suis référent) puis « Activités suivies » (celles que je suis seulement comme correspondant, en consultation) ; feuilles à remplir |
| Activités | « Préparer la saison » quand une saison est en préparation ; catalogue, fiches et inscrits |
| Calendrier | séances à venir et passées. Un bouton à côté du titre, dont l'icône indique l'affichage en cours, fait tourner les trois : **1 ligne** (une semaine du calendrier, séances listées dessous), **Mois** (le mois entier, même liste) et **Semaine** (le détail est dans le calendrier : horaire, groupe, état, présences ou motif d'annulation ; un jour par ligne sur téléphone, sept colonnes sur grand écran). Sous la grille, un chevron déplie le mois ou le replie sur une ligne. Les activités suivies sont repérées (voir ci-dessous) ; dans la grille, leurs icônes sont pâles. Un bouton en entonnoir filtre les activités : une à une, ou par rôle pour qui a les deux : « Mes feuilles de présence » puis « Mes activités suivies », chacun suivi de ses activités en retrait, les groupes étant séparés. Chaque choix, intertitres compris, porte un bouton radio. Avec une seule activité, pas de filtre. Aujourd'hui est marqué d'une pastille pleine, les semaines sont numérotées (ISO 8601). Une case montre trois icônes au plus ; au-delà, la plus urgente (feuille à remplir, puis en cours) et le nombre des autres, par exemple « +4 ». Légende encadrée, affichée par défaut, masquable par sa croix en haut à droite ; masquée, un bouton d'information à côté du titre la rouvre. L'affichage choisi et la légende sont mémorisés sur l'appareil. Quand le haut de l'écran a défilé, l'en-tête garde la période affichée, avec la semaine et le filtre en cours. Samedis et dimanches ont leur propre couleur, sauf s'ils sont fériés ou en vacances. La couleur des vacances scolaires commence le lundi : le dimanche qui les ouvre reste un week-end ordinaire |
| Compte | mes appareils, déconnexion ; « Saison » pour les administrateurs |

## Activités suivies

Une activité est **suivie** quand on en est seulement correspondant : on la consulte, sans remplir ses feuilles de présence.

**Quand la repérer.** Seulement si la personne a les deux sortes d'activités : au moins une qu'elle anime ou dont elle est référente, et au moins une suivie. Avec une seule activité, ou uniquement des activités suivies, il n'y a rien à distinguer : ni repère, ni filtre par rôle.

**Comment.** Les miennes ont un liseré plein à gauche ; les suivies un contour en pointillés, un œil et le mot « Suivie ». La forme et le texte doublent la couleur. Les suivies passent après les miennes.

| Écran | Repère |
|---|---|
| Accueil | deux groupes, « Mes feuilles de présence » puis « Activités suivies » ; cartes habillées ; une feuille en retard d'une activité suivie est dite « manquante », pas « à remplir » |
| Activités | cartes habillées dans « Mes activités » |
| Fiche d'activité | étiquette « Suivie » à côté du nom |
| Séances et feuille de présence | « Suivie · lecture seule » sous le nom, et dans l'en-tête au défilement |
| Calendrier | cartes habillées, icônes pâles dans la grille, ligne de légende, filtres par rôle |

La lecture seule reste indiquée sur la feuille de présence d'une personne qui n'a que des activités suivies. Code : `isFollowed` (`app/src/stores/session.ts`), `followed.ts`, `FollowedTag.vue`.

## Une seule activité

Qui n'a qu'une activité (quel que soit son rôle, même plusieurs créneaux) n'a rien à choisir. Les administrateurs ne sont pas concernés : ils consultent toutes les activités.

| Écran | Simplification |
|---|---|
| Accueil | après la salutation, le nom de l'activité et ses séances, avec la déclaration d'annulation ; pas de carte à toucher |
| Menu | « Mon activité » au lieu d'« Activités » : ouvre directement la fiche, sans lien de retour ; « Préparer la saison » y figure |
| Feuille de présence | le retour ramène à « Accueil » |
| Calendrier | inchangé : il sert à suivre l'activité (il n'a déjà pas de filtre) |

Code : `soleActivity` (`app/src/stores/session.ts`), redirections dans `router.ts`.

## Gabarit d'une spécification

1. **Objectif** et utilisateurs concernés (rôle).
2. **Cahier des charges** : paragraphes détaillés.
3. **Comportement** : scénario nominal, puis cas particuliers et erreurs (hors-ligne, droits, données absentes).
4. **Écrans** : maquette ou capture, états (vide, chargement, erreur).
5. **Données** : tables et champs utilisés, validations.
6. **Critères d'acceptation** : liste de vérifications testables.
7. **Décisions liées** : renvoi vers les [décisions d'architecture](../technique/decisions/README.md).
