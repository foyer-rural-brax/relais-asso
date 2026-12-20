# 0003 — SQLite plutôt que MySQL

- **Statut** : Acceptée (écart au cahier des charges, § 10)
- **Date** : 2026-12-17 (validée en séance de travail, 19 h 30 – 20 h 30)

## Contexte

Le cahier des charges prévoit « serveur PHP et base MySQL ». Les contraintes du projet : coût d'exploitation nul, reprise par des bénévoles, une cinquantaine d'animateurs, une quarantaine d'activités, quelques écritures par jour.

## Décision

**SQLite**, un seul fichier (`server/var/relais.sqlite`), en mode WAL avec clés étrangères activées. Le schéma évolue par migrations SQL numérotées (`server/migrations/NNN_*.sql`), appliquées automatiquement et jamais modifiées après publication. Cet écart a été **validé lors de la séance de travail du jeudi 17 décembre 2026 (19 h 30 – 20 h 30)**. Le président l'a confirmé par écrit le 18 décembre en acceptant les « briques de base » (PHP, SQLite, PWA, API Peps'up), et en précisant que PHP 8.5.14 est disponible sur son serveur.

## Conséquences

- Aucun serveur de base à installer, à sécuriser ni à payer. Sauvegarde = copie du fichier (de préférence avec `sqlite3 .backup` ou `VACUUM INTO` pour une copie cohérente pendant l'écriture).
- Une seule écriture à la fois : sans importance à cette échelle.
- Le SQL reste standard : un passage à MySQL ou PostgreSQL resterait possible en changeant la couche `Db` et le dialecte des migrations.
- L'extension `pdo_sqlite` est exigée sur l'hébergement.
