# Planification du travail : issues, Project et Board

Le travail est planifié sur GitHub : des **issues** (epics, stories, tâches, bugs), des **jalons** et un **Project** (tableau) dans l'organisation `foyer-rural-brax`. Cette page sert aux contributeurs et aux agents IA.

- Project : https://github.com/orgs/foyer-rural-brax/projects/1
- Issues : https://github.com/foyer-rural-brax/relais-asso/issues

## Les trois niveaux

| Niveau | Modèle d'issue | Label | Rôle |
|---|---|---|---|
| **Epic** | Epic | `epic` | Une grande fonction du cahier des charges (ex. « Pointage d'une séance »). Regroupe ses stories et tâches en **sous-tickets** (*sub-issues*). |
| **User story** | User story | `story` | Un besoin d'utilisateur, livrable et testable seul : « En tant que … je veux … afin de … », avec critères d'acceptation. |
| **Tâche** | Tâche | `tâche` | Un travail technique précis (écran, endpoint, test, document). Rattachée à une story, ou directement à l'epic quand elle est transverse. |
| **Bug** | Bug | `bug` | Un défaut constaté. |

Un ticket « fini » respecte sa définition : critères d'acceptation vérifiés, tests écrits, documentation à jour, migration ajoutée si le schéma change.

### Libellés (labels)

| Famille | Valeurs |
|---|---|
| Type | `epic`, `story`, `tâche`, `bug` |
| Zone | `app`, `server`, `pepsup`, `admin`, `docs`, `ci` |
| Priorité | `priorité: haute`, `priorité: normale`, `priorité: basse` |
| Transverse | `bloqué` (on attend un tiers : clé d'API, accord, hébergement), `rgpd` (données personnelles) |

### Jalons (milestones)

- **Préparation 2027-2028** : préparer la saison suivante dans l'application (saisons, reprise de l'existant, créneaux proposés et validés). Elle précède la v1 et suppose l'application en ligne.
- **v1 — pointage hors-ligne** : connexion, synchronisation Peps'up, pointage, exploitation de base.
- **v2 — suivi, relances et administration** : tableau de bord, relances automatiques, configuration complète, conservation des données.

Chaque story et chaque tâche appartient à un jalon.

## Le Project et son Board

Le Project contient les **stories, tâches et bugs** (pas les epics : ils restent dans la liste des issues, filtrable par le label `epic`, avec leur barre d'avancement).

### Statuts (colonnes du Board)

```mermaid
flowchart LR
    todo["À faire"] --> doing["En cours"] --> review["En revue"] --> done["Fait"]
    review -. "changements demandés" .-> doing
```

| Statut | Signification | Qui le change |
|---|---|---|
| **À faire** | Prêt à être pris : critères clairs, rien ne bloque | à la création |
| **En cours** | Quelqu'un travaille dessus, une branche existe | la personne qui commence |
| **En revue** | Pull request ouverte, CI en cours ou revue demandée | à l'ouverture de la PR |
| **Fait** | PR fusionnée, ticket fermé | automatique (voir ci-dessous) |

Bonnes pratiques : une personne ne garde pas plus d'un ou deux tickets **En cours** ; un ticket `bloqué` reste en **À faire** avec son label et un commentaire qui dit ce qu'on attend.

### Champs

Statut, Priorité, Zone, Taille (S, M, L), plus les champs fournis par GitHub : jalon, ticket parent (l'epic), progression des sous-tickets, PR liées. Les labels portent déjà priorité et zone ; les champs du Project servent aux filtres et au regroupement.

### Vues

- **Board** (colonnes par statut) : la vue de travail quotidienne. Réglée dans l'interface du Project (**+ New view**, disposition *Board*, colonnes = *Status*) avec :
  - le filtre `-label:epic`, pour ne jamais afficher un epic comme une carte ;
  - des **swimlanes** par **Parent issue** : chaque epic forme une ligne horizontale qui contient ses stories et tâches réparties par statut.
- Filtres utiles dans la barre de filtre : `milestone:"v1 — pointage hors-ligne"`, `label:bloqué`, `-status:Fait`, `assignee:@me`.

### Automatismes du Project

Réglés dans le menu **⋯ → Workflows** du Project (https://github.com/orgs/foyer-rural-brax/projects/1/workflows). Réglage attendu :

| Workflow | Réglage |
|---|---|
| Auto-add to project | dépôt `foyer-rural-brax/relais-asso`, filtre `is:issue,pr is:open -label:epic` (le `-label:epic` évite de remettre les epics dans le tableau) |
| Item closed | statut **Fait** |
| Pull request merged | statut **Fait** |

Si un workflow n'est pas actif, ajouter le ticket ou changer son statut à la main. Un ticket fermé sans passer par une PR (doublon, abandon) se ferme avec un commentaire qui explique pourquoi.

## Cycle de vie d'un ticket

```mermaid
flowchart LR
    spec["Spécification<br/>docs/specifications"] --> story["Story et critères<br/>d'acceptation"]
    story --> take["Prendre le ticket<br/>statut En cours"]
    take --> branch["Branche<br/>type/n-sujet"]
    branch --> pr["Pull request<br/>Closes #n, statut En revue"]
    pr --> merge["Fusion par rebase<br/>statut Fait"]
```

1. **Choisir** un ticket du jalon courant, dans **À faire**, de priorité haute d'abord. Lire le cahier des charges, la spécification et les décisions auxquelles il renvoie.
2. **S'assigner** le ticket et le passer **En cours**.
3. **Créer une branche** `type/numéro-sujet`, par exemple `feat/12-appel-tous-presents`, `fix/34-affectation`, `docs/20-spec-pointage` (types : voir [CONTRIBUTING](../CONTRIBUTING.md)).
4. **Développer** avec des commits Conventional Commits ; le message ne porte pas le numéro, c'est la PR qui lie.
5. **Ouvrir la pull request** : `Closes #12` dans la description (un `Closes` par ticket), statut **En revue**. Les contrôles `app`, `server`, `hooks` et `commits` doivent être verts.
6. **Fusionner par rebase** : le ticket se ferme et passe à **Fait**.

Une grosse story se découpe en tâches avant de commencer ; une tâche qui s'avère plus grosse que prévu devient une story ou se scinde. Si le travail révèle un choix structurant, écrire une [décision](technique/decisions/README.md) dans la même PR.

## Créer des tickets

Depuis l'interface : **Issues → New issue**, choisir le modèle (les tickets vides sont désactivés).

Depuis un terminal avec `gh` (corps au format du modèle, titre préfixé `[Story] `, `[Tâche] ` ou `[Epic] `) :

```bash
R=foyer-rural-brax/relais-asso

# créer une story (libellés : type, zone, priorité ; jalon obligatoire)
gh issue create -R $R --title "[Story] Titre" --body-file corps.md \
  --label story --label app --label "priorité: normale" \
  --milestone "v1 — pointage hors-ligne"

# rattacher le nouveau ticket à son epic (sous-ticket) : il faut l'identifiant interne, pas le numéro
ID=$(gh api repos/$R/issues/<numéro-du-ticket> --jq .id)
gh api -X POST repos/$R/issues/<numéro-de-l-epic>/sub_issues -F sub_issue_id=$ID

# l'ajouter au Project (inutile si l'ajout automatique est actif)
gh project item-add 1 --owner foyer-rural-brax --url https://github.com/$R/issues/<numéro>
```

Ne pas mettre les epics dans le Project. Pas de donnée personnelle ni de secret dans un ticket : le dépôt est public.

## Lire et mettre à jour le Project avec `gh`

Il faut le droit `project` sur le jeton de `gh` (une fois par poste) :

```bash
gh auth refresh -h github.com -s project
```

```bash
# lister les tickets à faire d'un jalon
gh issue list -R $R --label story --milestone "v1 — pointage hors-ligne" --state open

# lire un ticket avec ses critères
gh issue view 12 -R $R

# éléments du Project
gh project item-list 1 --owner foyer-rural-brax --limit 100 --format json

# changer le statut d'un élément (identifiants : item-list, field-list)
gh project field-list 1 --owner foyer-rural-brax --format json        # id du champ Status et de ses options
gh project item-edit --id <id-élément> --project-id <id-projet> \
  --field-id <id-champ-Status> --single-select-option-id <id-option>
```

`<id-projet>` s'obtient avec `gh project view 1 --owner foyer-rural-brax --format json`. L'API ne sait pas créer de vue ni de workflow : ces réglages se font dans l'interface.

## Pour un agent IA

- Avant de coder : lire le ticket, ses critères, le cahier, la spécification et les décisions liées. Si le ticket est `bloqué` ou si les critères sont flous, le dire au lieu de deviner.
- Assigner à l'utilisateur les tickets sur lesquels on travaille et mettre leur statut à jour au fil du travail (**En cours**, puis **En revue** à l'ouverture de la PR), sans redemander.
- Ne pas créer ni fermer de tickets sans demande explicite de l'utilisateur ; ne pas publier une série de tickets sans avoir montré la liste.
- Une PR par ticket, `Closes #n` dans la description, branche `type/n-sujet`, commits Conventional Commits.
- Ne jamais mettre d'epic dans le Project ; ne pas modifier les workflows ni les vues (réglages d'interface, à la charge de l'utilisateur).
- Signaler dans la PR les écarts avec les critères d'acceptation ou avec le cahier, et proposer une décision si c'est un choix structurant.
