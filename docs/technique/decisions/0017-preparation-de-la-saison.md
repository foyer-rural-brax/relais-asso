# 0017 — Saisons : préparation et validation des créneaux

- **Statut** : Acceptée
- **Date** : 2026-12-22

## Contexte

La saison suivante se prépare pendant que la saison en cours se déroule.

- Pour une **activité en cours**, le CA demande à l'équipe ses créneaux pour l'an prochain : elle reconduit ceux de la saison, en supprime ou en crée.
- Une **nouvelle activité** peut être créée pour la saison suivante, avec au moins un animateur ou un référent, qui propose des créneaux.
- Le **correspondant** accepte les créneaux ou non ; ils peuvent être modifiés en conséquence.
- Le **CA** valide les activités et les créneaux ; dans l'application, c'est le correspondant qui valide les créneaux.
- La saison 2027-2028 doit, si possible, être préparée dans l'application.
- Les créneaux validés servent pendant la saison préparée.

Aujourd'hui, les créneaux et les rôles n'ont pas de saison, seul l'administrateur configure et le correspondant est en lecture seule.

## Décision

**Une activité est permanente** ; ses créneaux et ses rôles sont propres à une saison. L'historique d'une activité reste ainsi d'un seul tenant.

| Table | Changement |
|---|---|
| `seasons` (nouvelle) | libellé (« 2027-2028 »), dates de début et de fin, état `preparation`, `active` ou `closed` ; une seule `active` et une seule `preparation` |
| `activities` | `season` disparaît |
| `activity_roles` | ajout de `season_id` |
| `slots` | ajout de `season_id`, `status`, `review_comment`, `reviewed_by`, `reviewed_at` ; `external_offer` devient unique **par saison** |

**États d'un créneau**

```mermaid
stateDiagram-v2
    [*] --> proposed : créé ou reconduit par l'équipe
    proposed --> approved : accepté par le correspondant
    proposed --> rejected : refusé, avec un commentaire
    rejected --> proposed : modifié par l'équipe
    approved --> proposed : modifié par l'équipe
```

**Déroulement**
1. L'administrateur ouvre la saison en préparation. Les rôles de la saison en cours y sont recopiés.
2. Pour chaque activité en cours, l'équipe reconduit, supprime ou crée des créneaux. Une reconduction est une **copie** : la saison en cours ne change pas.
3. Une nouvelle activité est créée par l'administrateur dans le back-office, avec au moins un animateur ou un référent, et un correspondant. L'accord du CA est acquis avant la création.
4. Le correspondant valide ou refuse chaque créneau.
5. L'administrateur relie les créneaux validés aux produits de Peps'up, quand ceux-ci existent.
6. L'administrateur active la saison. Seuls les créneaux `approved` sont utilisés ; la saison précédente est close et reste consultable.

**Droits sur la saison en préparation** : l'animateur, le référent et le correspondant définissent les créneaux de l'activité ; seul le correspondant les valide, y compris ceux qu'il a saisis ; l'administrateur peut tout faire. La création d'une activité est réservée à l'administrateur. Le correspondant reste en lecture seule sur les présences.

**Mise en œuvre** : l'administrateur ouvre et active la saison depuis l'écran « Saison » de l'application (API `/api/season`). L'activation exige au moins un créneau validé et ne se défait pas. L'équipe et le correspondant préparent les créneaux depuis « Préparer la saison », dans l'onglet « Activités » (API `/api/season/slot…`). L'administrateur y crée aussi les nouvelles activités (`POST /api/season/activity`, que le back-office réutilisera). La copie d'un créneau a un identifiant déterministe, qui dit qu'il est déjà reconduit sans colonne de plus.

## Conséquences

- Le correspondant n'est plus en simple lecture : [acteurs](../../specifications/acteurs.md) et [0011](0011-roles-par-activite-et-historique.md) sont à mettre à jour.
- La synchronisation ne traite que la saison `active` ; [sa spécification](../../specifications/synchronisation-pepsup.md) (§ 4.2) est à revoir.
- L'historique des saisons est tenu par l'application : il ne dépend pas de ce que Peps'up conserve.
- Demander les créneaux aux équipes suppose un envoi d'e-mails et des écrans de préparation, utilisables sur téléphone. La préparation se fait en ligne.
- La préparation de 2027-2028 avance la première mise en service, prévue en septembre 2027 ([0009](0009-pas-d-apps-script.md)) : il faut avant elle l'hébergement, l'envoi des e-mails et les comptes des équipes. Les migrations deviennent alors en ajout seul ([0012](0012-migrations-natives-et-sauvegardes.md)).
- Pour reconduire, les activités et les créneaux de 2026-2027 doivent d'abord être saisis ou importés.
- À préciser : que faire d'une activité sans correspondant ; une activité arrêtée est-elle signalée comme telle.

## Alternatives écartées

- Une activité recréée à chaque saison : historique coupé, liens et rôles à ressaisir.
- Modifier les créneaux en place à la rentrée : on perdrait ceux de la saison passée et la préparation en parallèle.
- Valider l'ensemble des créneaux d'une activité d'un coup : le correspondant ne pourrait pas n'en refuser qu'un.
