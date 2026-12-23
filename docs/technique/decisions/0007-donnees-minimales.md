# 0007 — Peps'up maître, lecture seule, données minimales

- **Statut** : Acceptée
- **Date** : 2026-12-18

## Contexte

Peps'up est le référentiel des adhérents ; il contient des données sensibles (mineurs, santé, allergies). Son API est en **lecture seule**, limitée à 10 appels par minute, sans webhook ; la clé s'obtient auprès du support, par un gestionnaire de l'association. Il n'existe pas de route « activités » : les inscrits d'un créneau se déduisent des groupes des contacts (à valider, voir [pepsup.md](../pepsup.md)).

## Décision

- Peps'up reste **maître** : l'application n'y écrit jamais, et les données de référence ne sont pas modifiables localement (cahier § 2 et § 8).
- **Synchronisation périodique** (cron nocturne `bin/pepsup-sync.php`, plus déclenchement manuel) ; aucun appel à Peps'up pendant le pointage ; en cas d'échec, on garde les dernières données valides.
- **Minimisation** (`ContactMapper`) : on ne conserve que l'identifiant Peps'up, le nom, le prénom et l'e-mail. Jamais de date de naissance, de santé ni d'allergie.
- Les présences sont **propres à l'application** et indépendantes des changements d'inscription dans Peps'up (cahier § 7).
- Les identifiants Peps'up sont gardés (`external_id`) pour rapprocher les personnes, les personnes ayant un rôle étant rapprochées par e-mail.

## Complément du 22 décembre 2026 : coordonnées

Le **téléphone** et l'**e-mail** des inscrits, animateurs, référents et correspondants sont enregistrés, pour les contacter depuis l'application. Ils ne sont transmis qu'aux personnes ayant un rôle sur l'activité (et aux administrateurs), et sont conservés sur leur appareil pour servir hors ligne.

Le **titulaire du dossier** qui a inscrit un proche est conservé de même, pour être joint à sa place ([0015](0015-contact-familial.md)).

Reste à faire : accord du CA, mention au registre RGPD (les inscrits comptent des mineurs), import du téléphone depuis Peps'up (`ContactMapper` ne le reprend pas encore) et effacement des données d'un appareil révoqué à distance (la déconnexion les efface).

## Conséquences

- **Export de la liste des adhérents** (tranché le 23 décembre 2026) : les coordonnées étant désormais enregistrées (complément ci-dessus), le serveur fabrique à la demande un fichier CSV pour les seuls animateurs et référents de l'activité ; il n'est ni mis en cache ni gardé dans l'application.
- **Écart initial** : l'export de la liste des adhérents avec e-mail et téléphone (cahier § 3) demande des données que l'on ne stocke pas. Options : ne pas les stocker et les relire dans Peps'up à la demande (réservé aux animateurs de l'activité, jamais mis en cache hors-ligne), ou étendre la minimisation avec accord du CA et mention dans le registre RGPD. À décider avant de développer l'export.
- Le travail réel dépend du contenu du champ `groups` de `/contacts` : si les groupes dynamiques n'y figurent pas, il faudra un repli (groupe fixe par créneau, champ personnalisé, ou import manuel).
- Les animateurs, référents et correspondants doivent être des contacts Peps'up avec une adresse e-mail ; sinon l'administrateur les ajoute à la main. Les activités et les créneaux se créent dans l'application, seuls les inscrits et le lien créneau-groupe viennent de Peps'up ([0011](0011-roles-par-activite-et-historique.md)).
