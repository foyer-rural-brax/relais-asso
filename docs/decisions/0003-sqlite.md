# 0003 — SQLite plutôt que MySQL

- **Statut** : Acceptée (écart au cahier des charges, § 10)
- **Date** : 2026-12-18

## Contexte

Le cahier des charges prévoit « serveur PHP et base MySQL ». Les contraintes du projet : coût d'exploitation nul, reprise par des bénévoles, une cinquantaine d'animateurs, une quarantaine d'activités, quelques écritures par jour.

## Décision

**SQLite**, un seul fichier (`server/var/relais.sqlite`), en mode WAL avec clés étrangères activées. Le schéma évolue par migrations SQL numérotées (`server/migrations/NNN_*.sql`), appliquées automatiquement et jamais modifiées après publication. Cet écart a été présenté au président du foyer et à un autre membre du CA ; le président a validé les « briques de base » (PHP, SQLite, PWA, API Peps'up) le 18 décembre 2026.

## Conséquences

- Aucun serveur de base à installer, à sécuriser ni à payer. Sauvegarde = copie du fichier (de préférence avec `sqlite3 .backup` ou `VACUUM INTO` pour une copie cohérente pendant l'écriture).
- Une seule écriture à la fois : sans importance à cette échelle.
- Le SQL reste standard : un passage à MySQL ou PostgreSQL resterait possible en changeant la couche `Db` et le dialecte des migrations.
- L'extension `pdo_sqlite` est exigée sur l'hébergement.
