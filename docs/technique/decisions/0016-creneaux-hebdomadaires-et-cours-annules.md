# 0016 — Créneaux hebdomadaires sans horaire et cours annulés

- **Statut** : Acceptée
- **Date** : 2026-12-22

## Contexte

Pour les cours d'instrument, chaque élève a un cours par semaine à son propre horaire, et Peps'up vend un produit par instrument. Il faut pointer tous les élèves sur la semaine. Or un créneau a aujourd'hui obligatoirement un jour et des heures ([0011](0011-roles-par-activite-et-historique.md)), et la validation d'un appel marque absents les inscrits non pointés : un élève sans cours cette semaine-là serait compté absent. Il faut distinguer un cours qui n'avait pas lieu d'être d'un cours annulé à rattraper. Pour les autres activités, c'est la séance entière qui peut être annulée.

## Décision

**Activité** : `activities.recurrence` distingue deux cas (précisé le 2026-12-23 : c'est un réglage de l'activité, et non de chaque créneau, pour simplifier l'application).

| `recurrence` | `weekday`, `start_time`, `end_time` des créneaux | Une session | `sessions.date` |
|---|---|---|---|
| `fixed` (défaut) | obligatoires | un jour | la date de la séance |
| `weekly` | vides | une semaine | le lundi de la semaine |

Une activité hebdomadaire garde un créneau par saison, qui porte les inscrits et l'offre Peps'up reliée ; l'application ne le présente pas comme un créneau. La base refuse un créneau qui ne correspond pas à la récurrence de son activité. Une activité ne mélange pas les deux : des cours individuels et un atelier collectif sont deux activités.

**Cours d'un élève** (activités `weekly` seulement) : la colonne `attendances.present` est remplacée par un état.

```sql
status TEXT CHECK (status IN ('present', 'absent', 'no_class', 'cancelled')),  -- NULL = non renseigné
made_up_on TEXT CHECK (made_up_on IS NULL OR status = 'cancelled')              -- date du rattrapage
```

| État | Libellé | Sens | Assiduité |
|---|---|---|---|
| `present` | Présent | l'élève est venu | compte |
| `absent` | Absent | le cours a eu lieu sans lui, même s'il a prévenu | compte |
| `no_class` | Pas de cours | aucun cours n'était dû (jour férié…) | ne compte pas |
| `cancelled` | Cours annulé, à rattraper | le cours était dû et reste à donner | ne compte pas |

- Une activité `fixed` n'accepte que `present` et `absent` ; le serveur le vérifie.
- La validation passe les états vides à `absent` et ne touche pas aux autres.
- L'assiduité vaut `present / (present + absent)`.
- Un cours annulé reste **à rattraper** tant que `made_up_on` est vide. Le professeur saisit la date du rattrapage ; l'application liste les cours qui restent dus.

**Séance annulée** (activités `fixed`) : l'annulation porte sur la session entière, avec ou sans rattrapage.

```sql
-- sur sessions
cancelled_at        TEXT,  -- renseigné = séance annulée
cancelled_by        TEXT REFERENCES people(id) ON DELETE RESTRICT,
cancel_reason       TEXT NOT NULL DEFAULT '',  -- motif facultatif
to_make_up          INTEGER NOT NULL DEFAULT 0 CHECK (to_make_up IN (0, 1) AND (to_make_up = 0 OR cancelled_at IS NOT NULL)),
makes_up_session_id TEXT UNIQUE REFERENCES sessions(id) ON DELETE RESTRICT  -- sur la séance de rattrapage
```

- Une séance annulée n'a **aucun pointage** : pas d'appel à faire, rien dans l'assiduité, aucune relance. Les présences déjà saisies sont conservées, sans compter nulle part, et retrouvées si l'annulation est levée (précisé le 2026-12-23).
- Une séance **à rattraper** reste due tant qu'aucune session ne la désigne par `makes_up_session_id`. L'application liste les séances qui restent dues.
- Le **rattrapage** est une session ordinaire du même créneau, à une autre date, qui peut tomber un autre jour que celui du créneau. L'appel s'y fait normalement.
- L'annulation est réversible tant que la séance n'est pas rattrapée. Seuls l'animateur et le référent peuvent annuler ou programmer un rattrapage.

**Calendrier d'une activité hebdomadaire** : pas de session si les jours du lundi au vendredi sont tous en vacances scolaires (sauf réglage contraire). Un jour férié ne supprime pas la semaine ; le professeur marque les élèves concernés. La session est due à la fin de la semaine.

## Conséquences

- `001_init.sql` est réécrite (avant mise en service, [0012](0012-migrations-natives-et-sauvegardes.md)) ; les bases locales sont à recréer et la base de l'application (Dexie) change de version.
- À adapter côté serveur : `SyncService` (lecture, pointage, validation), `OpenApi`, données de démonstration.
- À adapter côté application : calendrier et agenda, liste des sessions, fiche d'activité, écran d'appel. Il faut un geste pour « pas de cours » et « cours annulé », distinct du toucher présent / absent, une action « annuler la séance » (à rattraper ou non), la création d'une séance de rattrapage et la liste de ce qui reste dû.
- L'écran d'appel d'une activité hebdomadaire doit avertir avant une validation anticipée : les élèves pas encore vus seraient marqués absents.
- La synchronisation Peps'up ne change pas : un produit reste lié à un créneau.
- On ne sait pas quel jour un élève a été vu ; seule la date d'un rattrapage est saisie. Un cours individuel rattrapé n'entre pas dans l'assiduité.
- Un rattrapage le même jour qu'une séance ordinaire du créneau n'est pas possible : une session est unique par créneau et par date.
- Si le professeur est absent toute la semaine, il annule les cours des élèves un par un, ou d'un geste pour tous ceux qui ne sont pas renseignés.

## Alternatives écartées

- Un créneau par élève ou par horaire : saisie et mise à jour trop lourdes, horaires absents de Peps'up.
- Un jour fictif (le dimanche) : affichages, relances et vacances faux.
- Laisser l'élève non renseigné à la validation : on ne distingue plus l'oubli de l'annulation.
- Un seul état pour « pas de cours » et « annulé » : on ne saurait plus ce qui est à rattraper.
- « Pas de cours » par inscrit sur les créneaux `fixed` : c'est la séance qui est annulée, pas le cours d'une personne.
- Des valeurs supplémentaires dans `present` (`2`, `3`) : illisible et source d'erreurs dans les calculs.
