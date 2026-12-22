# Connecteur Peps'up

API en **lecture seule** : `https://api.pepsup.com`, en-têtes `X-API-KEY` et `X-API-SECRET` (clés délivrées par le support Peps'up, demande faite par un gestionnaire). Limite : 10 appels/minute. Pas de webhooks.

Routes utiles : `/api/v1/contacts` (nom, prénom, e-mail, `groups`…), `/api/v1/dossiers-adhesions`, `/api/v1/evenements`.

## État

- Fait : client (`PepsupClient`), minimisation des données (`ContactMapper`), rapprochement des personnes ayant un rôle par e-mail, et par nom si l'adresse est partagée.
- La synchronisation des inscrits reste à écrire ; la méthode proposée est décrite ci-dessous.

## Exploration avec la clé (22 décembre 2026)

Réponses du support, vérifiées sur les données réelles :

- `groups` de `/contacts` ne contient que les groupes **fixes**. Les membres d'un groupe dynamique ne sont pas lisibles par l'API.
- Les inscriptions se lisent dans `/dossiers-adhesions` : 25 par page (`page` à partir de 0, total dans l'en-tête `X-Total-Count`), soit environ 36 appels et 4 minutes par synchronisation.
- `joinRequestProducts[].displayProductPrice` vaut « Nom (prix) » ; pas d'identifiant de produit.
- `joinRequestMemberId` correspond au `membreId` des contacts (tous les inscrits sont retrouvés).
- `/contacts` renvoie tout en un appel, avec des données sensibles (date de naissance, adresse, allergies) à ne jamais écrire ni journaliser.

Constats sur les produits :

- Un produit correspond en général à un **créneau**, pas à une activité (« Badminton Mardi », « Badminton Dimanche »).
- Les produits « Adhésion… » et « Licence… » ne sont pas des créneaux.
- Les produits « Réduction… », y compris « X Réduction Mardi + Dimanche », doublent les produits de créneau : tous leurs inscrits y figurent déjà. On peut les ignorer.

## Méthode proposée (à valider)

1. Un créneau est lié au **nom d'un produit** (remplace `slots.pepsup_group_id`). L'administrateur choisit parmi les noms lus dans les dossiers ; les produits non liés sont ignorés, sans liste d'exclusion à maintenir.
2. Retenir les demandes `VALIDATED` de la saison (`joinRequestDateStartJoin` / `EndJoin`), hors produits `inQueue`.
3. Lire toutes les pages avant d'écrire : en cas d'échec, les dernières données restent.
4. Signaler à l'administrateur un produit lié qui disparaît (renommage) et ne pas clore ses inscriptions.
5. Compléter les personnes avec `/contacts`, rapprochées par `membreId`, et le proche à contacter avec `ownerId` ([0015](decisions/0015-contact-familial.md)).

## À régler avant de coder

- **Familles** : environ la moitié des contacts partagent une adresse. Le proche à contacter est le titulaire du dossier (`ownerId`) ; règles dans [0015](decisions/0015-contact-familial.md).
- Comparer un ou deux créneaux avec l'export CSV du groupe dynamique (qui filtre aussi sur la catégorie « Adhérent »).
- Les groupes fixes (référents, correspondants, animateurs) n'indiquent pas l'activité : les rôles restent saisis dans l'application.

Ne jamais stocker plus que ce que prévoit [0007](decisions/0007-donnees-minimales.md) (données de mineurs, allergies, santé…).
