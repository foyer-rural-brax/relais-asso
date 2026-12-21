# Connecteur Peps'up

API en **lecture seule** : `https://api.pepsup.com`, en-têtes `X-API-KEY` et `X-API-SECRET` (clés délivrées par le support Peps'up, demande faite par un gestionnaire). Limite : 10 appels/minute. Pas de webhooks.

Routes utiles : `/api/v1/contacts` (nom, prénom, e-mail, `groups`…), `/api/v1/dossiers-adhesions`, `/api/v1/evenements`.

## État

- Fait : client (`PepsupClient`), minimisation des données (`ContactMapper`), rapprochement des personnes par e-mail.
- **À valider avec la clé d'API** : que contient `groups` dans `/contacts` ? Si c'est la liste des groupes (y compris dynamiques) dont fait partie le contact, on en tire les inscrits de chaque créneau (un créneau = un groupe, [0011](decisions/0011-roles-par-activite-et-historique.md)) ; les activités et les créneaux sont créés dans l'application. Sinon : groupe fixe par créneau, champ personnalisé, ou export manuel.
- Questions pour le support Peps'up : `groups` inclut-il les groupes dynamiques ? existe-t-il un accès API aux membres d'un groupe dynamique ? peut-on ajouter nom/id du produit dans `joinRequestProducts` ?

Ne jamais stocker plus que id, nom, prénom, e-mail (données de mineurs, allergies, santé…).
