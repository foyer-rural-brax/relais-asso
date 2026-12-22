# 0014 — Nuxt UI pour l'interface de la PWA

- **Statut** : Acceptée
- **Date** : 2026-12-22

## Contexte

Les premiers écrans, écrits en CSS à la main, ne convenaient pas. L'interface doit être soignée et utilisable sur téléphone (référence), tablette et ordinateur (cahier § 11), fonctionner hors ligne ([0004](0004-pwa-hors-ligne.md)), rester accessible et être maintenable par des bénévoles, sous une licence compatible avec l'AGPL ([0001](0001-nom-et-licence.md)).

## Décision

- **Nuxt UI 4** (MIT), utilisé avec Vue et Vite, sans Nuxt ; composants bâtis sur Reka UI, styles avec Tailwind CSS 4.
- Couleurs : turquoise (primaire) et ardoise (neutre), en teintes foncées pour le contraste (`app/src/assets/main.css`).
- **Icônes Lucide embarquées à la compilation** : aucune icône n'est demandée au réseau.
- Pas de thème sombre pour l'instant.

## Conséquences

- Le cache de l'application passe d'environ 200 à 730 Ko (JavaScript compressé : de 71 à 132 Ko).
- `app/auto-imports.d.ts` et `app/components.d.ts` sont générés par le plugin et versionnés, car `vue-tsc` en a besoin avant la compilation.
- La charte du foyer, si elle est fournie, s'applique en changeant les couleurs.

## Alternatives écartées

- **Vuetify** : complet, mais le style Material est difficile à effacer.
- **Ionic Vue** : très adapté au téléphone, moins à l'ordinateur.
- **Tailwind et daisyUI** : plus léger, mais les comportements et l'accessibilité restent à écrire.
- **PrimeVue** : n'est plus open source depuis la version 5.
