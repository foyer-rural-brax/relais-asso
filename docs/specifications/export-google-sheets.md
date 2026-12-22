# Export vers Google Sheets (pilote)

> **Statut : brouillon**, à valider avec le président. Rien n'est encore développé. Fonction provisoire, retirée à la bascule de septembre 2027.

## 1. Objectif et utilisateurs

Pendant le pilote, le foyer continue de suivre la fréquentation dans ses feuilles Google, sans que les animateurs saisissent deux fois.

- **CA et correspondants** : consultent les appels des activités pilotes dans le classeur de la commission.
- **Animateur, référent** : n'utilise que l'application.
- **Personne qui exploite le serveur** : choisit les activités exportées et surveille les erreurs.

## 2. Cahier des charges

Le cahier ne prévoit pas cet export. Il vient de la [décision 0018](../technique/decisions/0018-export-vers-google-sheets-pendant-le-pilote.md).

## 3. Comportement

### 3.1 Scénario nominal

Toutes les 15 minutes, `bin/export-sheets.php` réécrit, pour chaque activité configurée, son onglet à partir de la base. Une correction ou une annulation se retrouve donc dans la feuille au passage suivant, sans ligne en double.

### 3.2 Contenu de l'onglet

Une ligne par séance **validée ou annulée** de la saison en cours, triée par date puis par créneau. Un appel en cours n'est pas exporté.

| Colonne | Contenu |
|---|---|
| Date de la séance | `JJ/MM/AAAA` |
| Créneau | jour et horaire, ou libellé |
| État | « Appel fait » ou « Annulée » |
| Présents | « NOM Prénom », séparés par des virgules |
| Nombre de présents | |
| Non inscrits | « OUI » ou « NON » |
| Nom | les non-inscrits, avec leur commentaire |
| Autres remarques | [remarque de séance](pointage.md#35-remarque-de-séance) ; motif pour une séance annulée |
| Validé le | date et heure, à l'heure de Paris |

La première ligne porte les titres. La deuxième avertit que l'onglet est rempli automatiquement, que toute modification y sera perdue, et donne la date du dernier envoi.

Contrairement aux formulaires, qui ont une colonne par créneau, le créneau est ici une colonne à part. Les absents ne sont pas exportés, comme aujourd'hui.

### 3.3 Créneaux hebdomadaires sans horaire

Les créneaux `weekly` ([0016](../technique/decisions/0016-creneaux-hebdomadaires-et-cours-annules.md)) ne sont pas exportés tant qu'aucune activité pilote n'en a.

### 3.4 Configuration

Un fichier JSON sur le serveur, hors du dépôt et de la racine web, liste pour chaque activité exportée : son identifiant, l'identifiant du classeur et le nom de l'onglet. Une activité absente du fichier n'est pas exportée.

- Le nom de l'onglet commence par « Relais Asso ». Le script refuse tout autre nom : c'est ce qui protège les onglets de réponses.
- Un onglet absent est créé.
- La clé du compte de service est un fichier hors de la racine web, désigné par `GOOGLE_SERVICE_ACCOUNT_FILE` dans `.env`. Sans cette variable ou sans le fichier de configuration, le script ne fait rien.

Mise en place : créer le compte de service dans un projet Google Cloud du foyer, activer l'API Sheets, puis partager chaque classeur concerné avec l'adresse de ce compte, en modification.

### 3.5 Cas particuliers et erreurs

- **Google injoignable, droit retiré, classeur supprimé** : l'erreur est journalisée, les autres activités sont traitées, le passage suivant réessaie. L'appel dans l'application n'en dépend jamais.
- **Échec en cours d'écriture** : l'effacement et l'écriture partent dans une seule requête, pour ne pas laisser un onglet vide.
- **Texte commençant par `=`, `+`, `-` ou `@`** (remarque, nom d'un non-inscrit) : écrit comme texte, jamais interprété comme formule.
- **Aucune séance** : l'onglet ne contient que les deux premières lignes.
- **Personne partie depuis** : ses présences passées restent exportées.
- **Activité retirée de la configuration** : son onglet reste en l'état.
- **Nouvelle saison** : le pilote s'arrête avant ; rien n'est prévu.

## 4. Écrans

Aucun : ni écran dans l'application, ni réglage dans l'administration.

## 5. Données

Lues : `activities`, `slots`, `sessions`, `attendances`, `enrollments`, `people`, `guest_attendances`. Aucune table ni colonne ajoutée. Ni e-mail ni téléphone ne sont envoyés.

## 6. Critères d'acceptation

- [ ] Un appel validé apparaît dans l'onglet de son activité au passage suivant.
- [ ] Deux passages sans changement donnent les mêmes lignes, sans doublon.
- [ ] Une présence corrigée modifie la ligne existante.
- [ ] Un appel en cours n'apparaît pas.
- [ ] Le script n'écrit dans aucun onglet dont le nom ne commence pas par « Relais Asso ».
- [ ] Une remarque commençant par `=` s'affiche telle quelle.
- [ ] L'échec d'une activité n'empêche pas l'export des autres.
- [ ] Aucune clé ni aucun identifiant de classeur n'est dans le dépôt ou dans les journaux.

## 7. Décisions liées

- [0018 — Export vers Google Sheets pendant le pilote](../technique/decisions/0018-export-vers-google-sheets-pendant-le-pilote.md)
- [0009 — Pas de v1 sur Google Apps Script](../technique/decisions/0009-pas-d-apps-script.md)

## 8. À valider

1. Quelles activités sont pilotes, et à partir de quand ?
2. Une ligne par séance dans un onglet à part convient-il au CA ?
3. Les animateurs pilotes arrêtent-ils bien de remplir le formulaire ?
4. Un envoi toutes les 15 minutes suffit-il ?
