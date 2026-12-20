# Publier une version

Versionnage **CalVer** : `vAAAA.M.MICRO`.

| Partie | Signification | Exemple |
|---|---|---|
| `AAAA` | année de publication (UTC) | `2026` |
| `M` | mois de publication, sans zéro initial | `12` (et `1` en janvier, pour rester compatible semver) |
| `MICRO` | n° de la publication dans le mois, à partir de 0 | `0`, `1`, `2`… |

Pas de notion de « majeure » : les changements incompatibles sont signalés par `!` dans les commits
(`feat(server)!: …`) et listés dans les notes de version. Les migrations de base sont appliquées automatiquement
et ne cassent jamais l'existant (voir CONTRIBUTING.md).

## Procédure

```mermaid
flowchart LR
    main["main vert"] --> run["Actions > Release<br/>Run workflow"]
    run --> tag["scripts/next-version.sh<br/>calcule vAAAA.M.MICRO"]
    tag --> build["Build de la PWA<br/>et du serveur"]
    build --> zip["relais-asso-VERSION.zip<br/>avec fichier VERSION"]
    zip --> rel["Release GitHub<br/>et notes générées"]
    rel --> dep["Déploiement<br/>voir deploiement.md"]
```


1. Vérifier que `main` est vert (CI).
2. GitHub > Actions > **Release** > *Run workflow* sur `main`.
3. Le workflow calcule la version à partir des tags (`scripts/next-version.sh`), construit l'app et le serveur,
   crée le tag et une *release* avec les notes générées et l'archive `relais-asso-<version>.zip`.
4. Déploiement : voir [deploiement.md](deploiement.md) (l'archive contient `public/` avec la PWA, `src/`, `vendor/`, `migrations/`…).

La version courante figure dans le fichier `VERSION` de l'archive.

Calculer la prochaine version en local : `scripts/next-version.sh` (variable `NOW=AAAA-MM` pour simuler un mois).
