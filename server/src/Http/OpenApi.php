<?php
declare(strict_types=1);

namespace RelaisAsso\Http;

/** Génère la spécification OpenAPI 3.1 de l'API à partir de la table des routes du Kernel. */
final class OpenApi
{
    public const VERSION = '1';

    /**
     * @param list<Route> $routes
     * @return array<string,mixed>
     */
    public static function build(array $routes, string $cookieName): array
    {
        $paths = [];
        foreach ($routes as $r) {
            $responses = [];
            foreach ($r->responses as $code => $resp) {
                $responses[(string) $code] = ['description' => $resp['description']]
                    + (isset($resp['schema']) ? ['content' => ['application/json' => ['schema' => self::ref($resp['schema'])]]] : []);
            }
            if (!$r->public) {
                $responses['401'] = ['$ref' => '#/components/responses/Unauthenticated'];
                if ($r->method !== 'GET') {
                    $responses['403'] ??= ['$ref' => '#/components/responses/ReadOnlyKey'];
                }
            }
            $op = ['tags' => [$r->tag], 'summary' => $r->summary, 'operationId' => self::operationId($r)]
                + ($r->description !== '' ? ['description' => $r->description] : [])
                + ($r->body !== null ? ['requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => self::ref($r->body)]]]] : [])
                + ['responses' => $responses]
                + ($r->public ? ['security' => []] : []);
            $paths[$r->path][strtolower($r->method)] = $op;
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Relais Asso — API',
                'version' => self::VERSION,
                'description' => "API de Relais Asso (feuilles de présence des activités d'une association).\n\n"
                    . "**Agents et scripts** : créer une clé d'API avec `php bin/api-key.php create` (voir docs/technique/api.md), "
                    . "puis envoyer `Authorization: Bearer ra_...`. Une clé a au plus les droits de la personne à qui elle appartient ; "
                    . "une clé `read` ne peut faire que des requêtes GET. Cette spécification est servie par `GET /api/openapi.json`.\n\n"
                    . "**Application web** : cookie `$cookieName` posé par `POST /api/auth/verify`.",
                'license' => ['name' => 'AGPL-3.0-or-later', 'identifier' => 'AGPL-3.0-or-later'],
            ],
            'servers' => [['url' => '/']],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'apiKey' => ['type' => 'http', 'scheme' => 'bearer', 'description' => "Clé d'API (`ra_...`)."],
                    'deviceCookie' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => $cookieName, 'description' => "Session de l'application web."],
                ],
                'responses' => [
                    'Unauthenticated' => ['description' => 'Non authentifié (clé ou session absente, invalide, expirée ou révoquée).', 'content' => ['application/json' => ['schema' => self::ref('Error')]]],
                    'ReadOnlyKey' => ['description' => "Clé d'API en lecture seule : seules les requêtes GET sont permises.", 'content' => ['application/json' => ['schema' => self::ref('Error')]]],
                ],
                'schemas' => self::schemas(),
            ],
            'security' => [['apiKey' => []], ['deviceCookie' => []]],
            'tags' => [
                ['name' => 'Système'], ['name' => 'Authentification'], ['name' => 'Données'], ['name' => 'Saisons'],
            ],
        ];
    }

    private static function operationId(Route $r): string
    {
        $words = preg_split('#[^a-z0-9]+#i', $r->path, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return strtolower($r->method) . implode('', array_map('ucfirst', $words));
    }

    /** @return array{'$ref':string} */
    private static function ref(string $name): array
    {
        return ['$ref' => '#/components/schemas/' . $name];
    }

    /** @return array<string,mixed> */
    private static function schemas(): array
    {
        $str = ['type' => 'string'];
        $status = ['type' => ['string', 'null'], 'enum' => ['present', 'absent', 'no_class', 'cancelled', null],
            'description' => 'null = non renseigné. no_class (pas de cours) et cancelled (à rattraper) : activités hebdomadaires seulement.'];
        $rows = static fn(string $schema): array => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/' . $schema]];
        $obj = static fn(array $props, ?array $required = null): array => [
            'type' => 'object', 'properties' => $props, 'required' => $required ?? array_keys($props),
        ];

        return [
            'Error' => $obj(['error' => $str]),
            'Profile' => $obj([
                'id' => $str,
                'name' => $str,
                'firstName' => $str,
                'isAdmin' => ['type' => 'boolean'],
                'roles' => ['type' => 'array', 'items' => $obj([
                    'activityId' => $str,
                    'role' => ['type' => 'string', 'enum' => ['animateur', 'referent', 'correspondant']],
                ])],
            ]),
            'AuthRequest' => $obj(['email' => ['type' => 'string', 'format' => 'email']]),
            'AuthVerify' => $obj(['email' => ['type' => 'string', 'format' => 'email'], 'code' => ['type' => 'string', 'pattern' => '^\d{6}$']]),
            'Devices' => ['type' => 'array', 'items' => $obj(['id' => ['type' => 'integer'],
                'label' => ['type' => ['string', 'null'], 'description' => 'En-tête User-Agent à la connexion.'],
                'createdAt' => ['type' => 'string', 'format' => 'date-time'], 'lastSeenAt' => ['type' => 'string', 'format' => 'date-time'],
                'current' => ['type' => 'boolean', 'description' => "Vrai pour l'appareil qui fait la requête."]])],
            'DeviceRevoke' => $obj(['id' => ['type' => 'integer']]),
            'MemberExportRequest' => $obj(['activityId' => $str]),
            'Season' => $obj(['id' => $str, 'label' => $str, 'startsOn' => ['type' => 'string', 'format' => 'date'],
                'endsOn' => ['type' => 'string', 'format' => 'date'],
                'slots' => ['type' => 'object', 'description' => 'Administrateur, saison en préparation : nombre de créneaux par état.']],
                ['id', 'label', 'startsOn', 'endsOn']),
            'SeasonOverview' => $obj(['active' => ['anyOf' => [self::ref('Season'), ['type' => 'null']]],
                'preparation' => ['anyOf' => [self::ref('Season'), ['type' => 'null']]], 'canPrepare' => ['type' => 'boolean']]),
            'PreparationActivities' => ['type' => 'array', 'items' => $obj(['id' => $str, 'name' => $str,
                'recurrence' => ['type' => 'string', 'enum' => ['fixed', 'weekly']], 'canReview' => ['type' => 'boolean'],
                'current' => ['type' => 'array', 'items' => ['type' => 'object', 'description' => 'Créneau en cours ; `kept` : déjà reconduit.']],
                'next' => ['type' => 'array', 'items' => ['type' => 'object', 'description' => 'Créneau préparé, avec `status`, `comment` et `reviewedBy`.']]])],
            'SlotCopy' => $obj(['slotId' => $str]),
            'SlotSave' => $obj(['id' => $str, 'activityId' => $str, 'weekday' => ['type' => ['integer', 'null']],
                'startTime' => ['type' => ['string', 'null']], 'endTime' => ['type' => ['string', 'null']], 'label' => $str], ['activityId']),
            'SlotDelete' => $obj(['id' => $str]),
            'SlotReview' => $obj(['id' => $str, 'approved' => ['type' => 'boolean'], 'comment' => $str], ['id', 'approved']),
            'ActivityCreate' => $obj(['name' => $str, 'category' => $str, 'description' => $str,
                'recurrence' => ['type' => 'string', 'enum' => ['fixed', 'weekly']],
                'team' => ['type' => 'array', 'items' => $obj(['personId' => $str,
                    'role' => ['type' => 'string', 'enum' => ['animateur', 'referent', 'correspondant']]])]], ['name', 'team']),
            'People' => ['type' => 'array', 'items' => $obj(['id' => $str, 'firstName' => $str, 'lastName' => $str, 'hasEmail' => ['type' => 'boolean']])],
            'SeasonOpen' => $obj(['label' => $str, 'startsOn' => ['type' => 'string', 'format' => 'date'], 'endsOn' => ['type' => 'string', 'format' => 'date']]),
            'Activity' => $obj(['id' => $str, 'name' => $str, 'category' => $str, 'description' => $str,
                'recurrence' => ['type' => 'string', 'enum' => ['fixed', 'weekly'], 'description' => 'weekly : sans jour ni heure, une session par semaine.'],
                'runsSchoolHolidays' => ['type' => 'boolean'], 'runsPublicHolidays' => ['type' => 'boolean']]),
            'Calendar' => $obj([
                'zone' => ['type' => 'string', 'enum' => ['A', 'B', 'C']],
                'holidays' => ['type' => 'array', 'items' => $obj([
                    'name' => $str, 'start' => ['type' => 'string', 'format' => 'date'], 'end' => ['type' => 'string', 'format' => 'date'],
                ])],
            ]),
            'TeamMember' => $obj([
                'id' => $str, 'activityId' => $str, 'personId' => $str, 'firstName' => $str, 'lastName' => $str,
                'email' => ['type' => ['string', 'null']], 'phone' => ['type' => ['string', 'null']],
                'role' => ['type' => 'string', 'enum' => ['animateur', 'referent', 'correspondant']],
            ]),
            'Slot' => $obj([
                'id' => $str, 'activityId' => $str, 'label' => $str,
                'weekday' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => 7, 'description' => '1 = lundi ; null pour une activité hebdomadaire.'],
                'startTime' => ['type' => ['string', 'null'], 'pattern' => '^\d{2}:\d{2}$'],
                'endTime' => ['type' => ['string', 'null'], 'pattern' => '^\d{2}:\d{2}$'],
                'runsSchoolHolidays' => ['type' => ['boolean', 'null'], 'description' => "null = comme l'activité."],
                'runsPublicHolidays' => ['type' => ['boolean', 'null'], 'description' => "null = comme l'activité."],
            ]),
            'Enrollment' => $obj([
                'id' => $str, 'slotId' => $str, 'personId' => $str, 'firstName' => $str, 'lastName' => $str,
                'email' => ['type' => ['string', 'null']], 'phone' => ['type' => ['string', 'null']],
                'leftAt' => ['type' => ['string', 'null'], 'description' => 'Renseigné : la personne a quitté le créneau.'],
                'contact' => ['type' => ['object', 'null'], 'description' => "Membre de la famille qui l'a inscrite, à joindre à sa place ; null = elle-même.",
                    'properties' => ['firstName' => $str, 'lastName' => $str,
                        'email' => ['type' => ['string', 'null']], 'phone' => ['type' => ['string', 'null']]]],
            ]),
            'Session' => $obj([
                'id' => $str, 'slotId' => $str, 'date' => ['type' => 'string', 'format' => 'date'],
                'validatedAt' => ['type' => ['string', 'null'], 'description' => 'Renseigné : feuille de présence terminée.'],
                'cancelledAt' => ['type' => ['string', 'null'], 'description' => "Renseigné : la séance n'a pas eu lieu."],
                'cancelReason' => ['type' => 'string', 'description' => "Motif de l'annulation, éventuellement vide."],
                'toMakeUp' => ['type' => 'boolean', 'description' => 'Séance annulée à rattraper.'],
                'makesUpSessionId' => ['type' => ['string', 'null'], 'description' => 'Renseigné : rattrapage de cette séance.'],
            ]),
            'Attendance' => $obj(['id' => $str, 'sessionId' => $str, 'enrollmentId' => $str, 'status' => $status,
                'madeUpOn' => ['type' => ['string', 'null'], 'format' => 'date', 'description' => "Rattrapage d'un cours annulé."]]),
            'Guest' => $obj(['id' => $str, 'sessionId' => $str, 'firstName' => $str, 'lastName' => $str, 'comment' => $str]),
            'SyncPull' => $obj([
                'calendar' => self::ref('Calendar'), 'activities' => $rows('Activity'), 'team' => $rows('TeamMember'), 'slots' => $rows('Slot'), 'enrollments' => $rows('Enrollment'),
                'sessions' => $rows('Session'), 'attendances' => $rows('Attendance'),
                'guests' => $rows('Guest'),
            ]),
            'SyncPushItem' => $obj([
                'id' => ['type' => 'string', 'description' => "Identifiant de l'élément (UUID du client), repris dans `rejected`."],
                'type' => ['type' => 'string', 'enum' => ['session.upsert', 'attendance.upsert', 'session.validate', 'session.cancel', 'session.restore', 'guest.upsert', 'guest.delete']],
                'payload' => [
                    'description' => "`session.upsert` : {id, slotId, date, makesUpSessionId?} ; activité hebdomadaire : date = lundi. `attendance.upsert` : {id, sessionId, enrollmentId, status, madeUpOn?, previous?} ; `previous`, l'état vu par l'expéditeur, sert à signaler les conflits. `session.validate` : {id de la session}, termine la feuille de présence et passe les non renseignés à absent. `session.cancel` : {id de la session, reason?, toMakeUp?}, activités à jour fixe, motif de 200 caractères au plus. `session.restore` : {id de la session}, revient sur l'annulation. `guest.upsert` : {id, sessionId, firstName, lastName, comment?}, personne présente non inscrite ; `guest.delete` : {id}. Idempotent. Les id de séance et de présence sont des UUID v5 (voir docs/technique/architecture.md).",
                    'anyOf' => [
                        $obj(['id' => $str, 'slotId' => $str, 'date' => ['type' => 'string', 'format' => 'date'], 'makesUpSessionId' => $str], ['id', 'slotId', 'date']),
                        $obj(['id' => $str, 'sessionId' => $str, 'enrollmentId' => $str, 'status' => $status, 'madeUpOn' => $str], ['id', 'sessionId', 'enrollmentId', 'status']),
                        $obj(['id' => $str, 'reason' => $str, 'toMakeUp' => ['type' => 'boolean']], ['id']),
                        $obj(['id' => $str, 'sessionId' => $str, 'firstName' => $str, 'lastName' => $str, 'comment' => $str], ['id', 'sessionId', 'firstName', 'lastName']),
                    ],
                ],
            ]),
            'SyncPushRequest' => $obj(['items' => ['type' => 'array', 'items' => self::ref('SyncPushItem')]]),
            'SyncPushResult' => $obj([
                'conflicts' => ['type' => 'array', 'description' => "Marques d'une autre personne remplacées sans avoir été vues (`previous` différent).",
                    'items' => $obj(['sessionId' => $str, 'enrollmentId' => $str, 'by' => $str])],
                'applied' => ['type' => 'integer'],
                'rejected' => ['type' => 'array', 'items' => $str, 'description' => 'Ids des éléments refusés (hors du périmètre de la personne ou invalides).'],
            ]),
            'HolidaySettings' => $obj([
                'activityId' => $str,
                'runsSchoolHolidays' => ['type' => 'boolean'], 'runsPublicHolidays' => ['type' => 'boolean'],
                'slots' => ['type' => 'array', 'items' => $obj([
                    'id' => $str,
                    'runsSchoolHolidays' => ['type' => ['boolean', 'null'], 'description' => "null = comme l'activité."],
                    'runsPublicHolidays' => ['type' => ['boolean', 'null'], 'description' => "null = comme l'activité."],
                ])],
            ]),
            'Health' => $obj(['ok' => ['type' => 'boolean']]),
        ];
    }
}
