# 0006 — Authentification sans mot de passe

- **Statut** : Acceptée (TOTP administrateur à implémenter)
- **Date** : 2026-12-19

## Contexte

Une cinquantaine d'animateurs et de référents, souvent peu à l'aise avec les mots de passe, sur leur propre téléphone, et un mode hors-ligne : la session doit survivre longtemps sans réseau. Le cahier exige un accès individuel sécurisé et des droits adaptés à la fonction (§ 9).

## Décision

- **Code à 6 chiffres envoyé par e-mail** (10 minutes, usage unique, 5 essais). Un code plutôt qu'un lien : sur iPhone, un lien s'ouvrirait dans Safari et non dans la PWA installée.
- **Appareil de confiance** : jeton aléatoire de 256 bits en cookie, **seul son HMAC est stocké** ; validité 90 jours renouvelée à chaque usage ; révocable par l'administrateur.
- **Anti-énumération et débit** : réponse identique pour une adresse connue ou non ; 5 demandes par heure et par adresse, 20 par IP.
- **Rôles par activité** ([0011](0011-roles-par-activite-et-historique.md)) : `animateur` et `referent` (écrivent les présences de leurs activités), `correspondant` (lit celles qu'il suit), et `is_admin` (lecture de tout et configuration, sans écriture des présences). Un simple inscrit n'a pas de compte. Le périmètre est appliqué côté serveur à chaque lecture et écriture, d'après les rôles du moment.
- **Administrateurs** : TOTP en plus du code (à faire).

Détail : [authentification.md](../authentification.md).

## Conséquences

- Aucun mot de passe à stocker, oublier ou réinitialiser ; le support se réduit à « as-tu reçu le courriel ? ».
- La sécurité dépend de la messagerie de l'animateur et de la délivrabilité des e-mails du serveur (envoi par Brevo, voir [0010](0010-envoi-des-e-mails-brevo.md) ; à surveiller : SPF et DKIM du domaine d'envoi).
- Un appareil volé donne accès aux données pendant 90 jours au plus, ou jusqu'à révocation.
