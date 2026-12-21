# Documentation technique

Architecture, conception et choix techniques : comment Relais Asso est construit, et pourquoi. Elle découle du [cahier des charges](../cahier-des-charges/README.md) ; les raisons des choix sont dans les [décisions d'architecture](decisions/README.md).

| Document | Contenu |
|---|---|
| [architecture.md](architecture.md) | Vue d'ensemble, modèle de données, flux de synchronisation, conception de la présence, hébergement visé |
| [authentification.md](authentification.md) | Connexion par code e-mail, appareils de confiance, protections |
| [api.md](api.md) | OpenAPI, Swagger UI, clés d'API pour agents et scripts |
| [pepsup.md](pepsup.md) | Connecteur Peps'up : API, minimisation des données, points à valider |
| [decisions/](decisions/README.md) | Décisions d'architecture (ADR) et leur méthodologie |

Le **comportement attendu** (écrans, règles métier, cas limites) est décrit dans les [spécifications](../specifications/README.md), en cours de rédaction.

Pour développer, déployer ou publier : [développement](../developpement.md), [déploiement](../deploiement.md), [publication](../publication.md).
