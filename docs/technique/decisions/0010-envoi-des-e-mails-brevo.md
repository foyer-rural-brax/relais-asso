# 0010 — Envoi des e-mails par Brevo

- **Statut** : Acceptée
- **Date** : 2026-12-17 (actée en séance de travail, 19 h 30 – 20 h 30)

## Contexte

Le serveur envoie des e-mails : codes de connexion (voir [0006](0006-authentification.md)) et, plus tard, relances aux animateurs et référents et notifications aux correspondants du CA. La fonction `mail()` de PHP, envoyée depuis le serveur lui-même, finit souvent en spam sans configuration soignée (SPF, DKIM, réputation de l'adresse IP). Un code de connexion qui n'arrive pas empêche d'utiliser l'application. Le projet vise un coût d'exploitation nul.

## Décision

Le serveur envoie ses e-mails par le service externe **Brevo** (e-mails transactionnels). Le domaine d'envoi du foyer est authentifié chez Brevo (SPF et DKIM). La clé d'accès à Brevo est un secret, stocké dans le `.env` du serveur et jamais dans le dépôt.

## Conséquences

- **Délivrabilité** : bien meilleure que `mail()` ; il faut tout de même configurer le domaine (enregistrements DNS SPF et DKIM) et utiliser une adresse d'expéditeur vérifiée.
- **Code** : un nouveau transport d'envoi pour `Mailer` (aujourd'hui `mail` et `log`), choisi par `MAIL_TRANSPORT`. Brevo propose un accès par API HTTP et par relais SMTP ; le choix se fait à l'implémentation (l'API évite d'écrire un client SMTP en PHP pur). Le transport `log` reste pour le développement et les tests.
- **Coût** : à vérifier dans l'offre gratuite de Brevo (volume quotidien, mention publicitaire éventuelle) par rapport au besoin : environ 50 animateurs, quelques codes par jour, et les relances hebdomadaires.
- **Données personnelles** : les adresses e-mail des animateurs et le texte des messages (dont les codes de connexion) transitent par un sous-traitant. À inscrire au registre des traitements du foyer ; Brevo est un prestataire européen soumis au RGPD, accord de traitement de données à vérifier.
- **Dépendance** : si Brevo est indisponible ou si le compte est suspendu, plus personne ne reçoit de code ; les appareils déjà connectés continuent de fonctionner jusqu'à 90 jours. Le compte Brevo doit appartenir au foyer, pas à une personne, avec au moins deux administrateurs.
- **Hébergement** : la question « comment le serveur envoie-t-il des e-mails ? » n'a plus à être posée à l'hébergeur ; il reste à obtenir la possibilité d'ajouter les enregistrements DNS du domaine d'envoi.

## Alternatives écartées

- **`mail()` du serveur** : délivrabilité incertaine, dépend de la configuration du serveur.
- **SMTP du compte Gmail du foyer** : limites et blocages possibles, mot de passe d'application à conserver.
