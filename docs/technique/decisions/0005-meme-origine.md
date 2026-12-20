# 0005 — PWA servie par le serveur PHP (même origine)

- **Statut** : Acceptée
- **Date** : 2026-12-18

## Contexte

L'application et l'API pourraient être hébergées séparément (statique + API). Le cookie de session doit rester protégé.

## Décision

Le build de la PWA (`app/dist`) est copié dans `server/public/` et servi par le même hôte que l'API (`/api/*`). Le cookie d'appareil est `HttpOnly; Secure; SameSite=Strict`.

## Conséquences

- Pas de CORS, pas de jeton accessible au JavaScript, un seul domaine et un seul certificat HTTPS.
- En développement, Vite proxifie `/api` vers le serveur PHP ; sur une tablette Android, `adb reverse` expose le serveur sur `localhost`, contexte sécurisé où le service worker fonctionne sans HTTPS (voir [développement](../../developpement.md)).
- Le déploiement est un dossier à copier ; une publication = une archive (voir [publication](../../publication.md)).
