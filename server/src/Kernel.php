<?php
declare(strict_types=1);

namespace RelaisAsso;

use PDO;
use RelaisAsso\Auth\AuthService;
use RelaisAsso\Calendar\HolidaySettings;
use RelaisAsso\Export\MemberExport;
use RelaisAsso\Http\OpenApi;
use RelaisAsso\Http\Request;
use RelaisAsso\Http\Response;
use RelaisAsso\Http\Route;
use RelaisAsso\Http\SwaggerUi;
use RelaisAsso\Season\Preparation;
use RelaisAsso\Season\Refused;
use RelaisAsso\Season\SeasonService;
use RelaisAsso\Sync\SyncService;

/**
 * Routage de l'API (préfixe /api). Volontairement simple : une table de routes, pas de framework.
 * La même table produit la spécification OpenAPI (`GET /api/openapi.json`, interface sur `/api/docs`).
 */
final class Kernel
{
    public const COOKIE = 'ra_device';

    /** @var list<Route>|null */
    private ?array $routes = null;

    public function __construct(
        private AuthService $auth,
        private SyncService $sync,
        private PDO $pdo,
        private bool $secureCookie = true,
        private int $deviceTtlDays = 90,
        private bool $demoAccounts = false,
    ) {}

    /** @return list<Route> */
    public function routes(): array
    {
        return $this->routes ??= [
            new Route('GET', '/health', 'Système', 'État du service', fn() => Response::json(['ok' => true]),
                public: true, responses: [200 => ['description' => 'Le service répond', 'schema' => 'Health']]),
            new Route('GET', '/openapi.json', 'Système', 'Spécification OpenAPI de cette API',
                fn() => Response::json(OpenApi::build($this->routes(), self::COOKIE)),
                public: true, responses: [200 => ['description' => 'Document OpenAPI 3.1']]),
            new Route('GET', '/docs', 'Système', 'Documentation interactive (Swagger UI)',
                fn() => Response::html(SwaggerUi::html('/api/openapi.json')),
                public: true, responses: [200 => ['description' => 'Page HTML']]),

            new Route('GET', '/demo-accounts', 'Authentification', "Comptes fictifs d'une instance de démonstration",
                fn() => Response::json($this->demoAccounts ? DemoAccounts::present($this->pdo) : []),
                public: true, description: 'Liste vide hors démonstration (`DEMO_ACCOUNTS=1`).',
                responses: [200 => ['description' => 'Comptes : adresse et description']]),
            new Route('POST', '/auth/request', 'Authentification', "Demande d'un code de connexion par e-mail",
                function (Request $r): Response {
                    $this->auth->requestCode($r->str('email'), $r->ip);
                    return new Response(204);
                },
                public: true, body: 'AuthRequest',
                description: "Toujours `204`, que l'e-mail soit connu ou non. 5 demandes par heure et par e-mail, 20 par IP.",
                responses: [204 => ['description' => 'Demande prise en compte']]),
            new Route('POST', '/auth/verify', 'Authentification', 'Échange le code contre une session (cookie)',
                function (Request $r): Response {
                    $res = $this->auth->verifyCode($r->str('email'), $r->str('code'), $r->userAgent);
                    if ($res === null) {
                        return Response::error(401, 'Code invalide ou expiré');
                    }
                    return Response::json($res[0])->withCookie($this->cookieLine($res[1], $this->deviceTtlDays * 86400));
                },
                public: true, body: 'AuthVerify',
                description: "Pose le cookie de session de l'application web. Les agents utilisent une clé d'API, pas ce flux.",
                responses: [200 => ['description' => 'Connecté', 'schema' => 'Profile'], 401 => ['description' => 'Code invalide ou expiré', 'schema' => 'Error']]),
            new Route('POST', '/auth/logout', 'Authentification', 'Ferme la session du cookie',
                function (Request $r): Response {
                    $this->auth->revoke($r->cookies[self::COOKIE] ?? '');
                    return (new Response(204))->withCookie($this->cookieLine('', 0));
                },
                public: true, responses: [204 => ['description' => 'Déconnecté']]),

            new Route('GET', '/me', 'Données', 'Personne authentifiée et ses rôles',
                fn(Request $r, ?array $user) => Response::json($user),
                responses: [200 => ['description' => 'Profil', 'schema' => 'Profile']]),
            new Route('GET', '/devices', 'Authentification', 'Mes appareils connectés',
                fn(Request $r, ?array $user) => Response::json($this->auth->devices($user['id'], $r->cookies[self::COOKIE] ?? '')),
                responses: [200 => ['description' => 'Appareils, le dernier utilisé en tête', 'schema' => 'Devices']]),
            new Route('POST', '/devices/revoke', 'Authentification', "Coupe l'accès d'un appareil",
                function (Request $r, ?array $user): Response {
                    $id = $r->json['id'] ?? null;
                    $owner = $user['isAdmin'] ? null : $user['id'];
                    return is_int($id) && $this->auth->revokeDevice($id, $owner)
                        ? new Response(204) : Response::error(404, 'Appareil inconnu');
                },
                body: 'DeviceRevoke',
                description: "Chacun révoque ses appareils ; un administrateur, ceux de n'importe qui.",
                responses: [204 => ['description' => 'Révoqué'], 404 => ['description' => "Appareil inconnu, déjà révoqué ou d'une autre personne", 'schema' => 'Error']]),
            new Route('GET', '/season', 'Saisons', 'Saison active et saison en préparation',
                fn(Request $r, ?array $user) => Response::json((new SeasonService($this->pdo))->overview($user)
                    + ['canPrepare' => (new Preparation($this->pdo))->concerns($user)]),
                responses: [200 => ['description' => 'Saisons', 'schema' => 'SeasonOverview']]),
            new Route('POST', '/season/open', 'Saisons', 'Ouvre la saison suivante en préparation',
                function (Request $r, ?array $user): Response {
                    (new SeasonService($this->pdo))->open($user, $r->json);
                    return new Response(204);
                },
                body: 'SeasonOpen', description: 'Administrateurs. Les rôles de la saison active sont recopiés ; les créneaux ne le sont pas.',
                responses: [204 => ['description' => 'Ouverte'], 400 => ['description' => 'Libellé ou dates invalides', 'schema' => 'Error'],
                    403 => ['description' => "Rôle insuffisant, ou clé d'API en lecture seule", 'schema' => 'Error'],
                    409 => ['description' => 'Déjà une saison en préparation, ou libellé pris', 'schema' => 'Error']]),
            new Route('POST', '/season/activate', 'Saisons', 'Active la saison en préparation',
                function (Request $r, ?array $user): Response {
                    (new SeasonService($this->pdo))->activate($user);
                    return new Response(204);
                },
                description: "Administrateurs. La saison active est close ; seuls les créneaux validés de la nouvelle servent. Sans retour possible.",
                responses: [204 => ['description' => 'Activée'], 403 => ['description' => "Rôle insuffisant, ou clé d'API en lecture seule", 'schema' => 'Error'],
                    409 => ['description' => 'Aucune saison en préparation, ou aucun créneau validé', 'schema' => 'Error']]),
            new Route('GET', '/season/slots', 'Saisons', 'Créneaux à préparer',
                fn(Request $r, ?array $user) => Response::json((new Preparation($this->pdo))->activities($user)),
                description: "Activités de la personne pour la saison en préparation (toutes pour un administrateur), avec les créneaux de la saison en cours et ceux de la suivante.",
                responses: [200 => ['description' => 'Activités', 'schema' => 'PreparationActivities'], 409 => ['description' => 'Aucune saison en préparation', 'schema' => 'Error']]),
            $this->preparation('/season/slot/copy', 'Reconduit un créneau de la saison en cours', 'SlotCopy',
                fn(Preparation $p, array $user, array $json) => $p->copy($user, $json['slotId'] ?? null)),
            $this->preparation('/season/slot', 'Propose ou modifie un créneau', 'SlotSave',
                fn(Preparation $p, array $user, array $json) => $p->save($user, $json)),
            $this->preparation('/season/slot/delete', 'Supprime un créneau proposé', 'SlotDelete',
                fn(Preparation $p, array $user, array $json) => $p->delete($user, $json['id'] ?? null)),
            $this->preparation('/season/slot/review', 'Accepte ou refuse un créneau (correspondant ou administrateur)', 'SlotReview',
                fn(Preparation $p, array $user, array $json) => $p->review($user, $json)),
            $this->preparation('/season/activity', 'Crée une activité pour la saison en préparation (administrateur)', 'ActivityCreate',
                fn(Preparation $p, array $user, array $json) => $p->createActivity($user, $json)),
            new Route('GET', '/season/people', 'Saisons', 'Personnes pour composer une équipe',
                fn(Request $r, ?array $user) => Response::json((new Preparation($this->pdo))->people($user)),
                description: 'Administrateurs. Nom et prénom seulement.',
                responses: [200 => ['description' => 'Personnes', 'schema' => 'People'], 403 => ['description' => 'Rôle insuffisant', 'schema' => 'Error']]),
            new Route('GET', '/sync/pull', 'Données', 'Référentiel visible par la personne',
                fn(Request $r, ?array $user) => Response::json($this->sync->pull($user)),
                description: "Activités, créneaux, inscriptions (y compris terminées), sessions et présences du périmètre de la personne : toutes pour un administrateur, celles de ses rôles sinon.",
                responses: [200 => ['description' => 'Données', 'schema' => 'SyncPull']]),
            new Route('POST', '/sync/push', 'Données', 'Crée des sessions, enregistre des présences, valide les feuilles de présence et annule des séances',
                fn(Request $r, ?array $user) => Response::json($this->sync->push($user, is_array($r->json['items'] ?? null) ? $r->json['items'] : [])),
                body: 'SyncPushRequest',
                description: "Idempotent (clé = id fourni par le client, un UUID). Écriture réservée aux animateurs et référents de l'activité (le statut d'administrateur ne suffit pas) ; les éléments refusés sont listés dans `rejected` sans faire échouer le lot.",
                responses: [200 => ['description' => 'Résultat', 'schema' => 'SyncPushResult']]),
            new Route('POST', '/activities/members.csv', 'Données', "Exporte les adhérents d'une activité (CSV)",
                function (Request $r, ?array $user): Response {
                    $export = new MemberExport($this->pdo);
                    if (!$export->canExport($user['id'], $r->str('activityId'))) {
                        return Response::error(403, "Export réservé aux animateurs et aux référents de l'activité");
                    }
                    return new Response(200, $export->csv($r->str('activityId')), contentType: 'text/csv; charset=utf-8');
                },
                body: 'MemberExportRequest',
                description: "Nom, prénom, e-mail, téléphone, personne à contacter et créneaux des inscrits actuels. Séparateur `;`, UTF-8 avec marque d'ordre. Fabriqué à la demande, jamais mis en cache.",
                responses: [200 => ['description' => 'Fichier CSV'], 403 => ['description' => "Rôle insuffisant, ou clé d'API en lecture seule", 'schema' => 'Error']]),
            new Route('POST', '/activities/holidays', 'Données', 'Règle les séances pendant les vacances et les jours fériés',
                function (Request $r, ?array $user): Response {
                    $settings = new HolidaySettings($this->pdo);
                    if (!$settings->canEdit($user['id'], $r->str('activityId'))) {
                        return Response::error(403, "Réglage réservé aux animateurs, aux référents et aux administrateurs");
                    }
                    return $settings->save($r->json) ? new Response(204) : Response::error(400, 'Réglage invalide');
                },
                body: 'HolidaySettings',
                description: "Réglage de l'activité et de ses créneaux validés de la saison active, enregistré en tout ou rien. Réservé aux animateurs et référents de l'activité et aux administrateurs.",
                responses: [
                    204 => ['description' => 'Enregistré'],
                    400 => ['description' => 'Valeur invalide, ou créneau étranger à l\'activité', 'schema' => 'Error'],
                    403 => ['description' => "Rôle insuffisant, ou clé d'API en lecture seule", 'schema' => 'Error'],
                ]),
        ];
    }

    /** Une écriture sur la saison en préparation : 204, ou le refus et son motif. */
    private function preparation(string $path, string $summary, string $body, \Closure $action): Route
    {
        return new Route('POST', $path, 'Saisons', $summary,
            function (Request $r, ?array $user) use ($action): Response {
                $action(new Preparation($this->pdo), $user, $r->json);
                return new Response(204);
            },
            body: $body,
            responses: [204 => ['description' => 'Enregistré'], 400 => ['description' => 'Valeur invalide', 'schema' => 'Error'],
                403 => ['description' => "Rôle insuffisant, ou clé d'API en lecture seule", 'schema' => 'Error'],
                404 => ['description' => 'Créneau ou activité inconnus', 'schema' => 'Error'],
                409 => ['description' => 'Aucune saison en préparation, ou nom déjà pris', 'schema' => 'Error']]);
    }

    public function handle(Request $r): Response
    {
        $path = preg_replace('#^/api#', '', $r->path) ?: '/';

        try {
            $route = null;
            foreach ($this->routes() as $candidate) {
                if ($candidate->method === $r->method && $candidate->path === $path) {
                    $route = $candidate;
                    break;
                }
            }
            if ($route === null) {
                return Response::error(404, 'Route inconnue');
            }
            $user = null;
            if (!$route->public) {
                [$user, $scope] = $this->authenticate($r);
                if ($user === null) {
                    return Response::error(401, 'Non authentifié');
                }
                if ($scope === 'read' && $r->method !== 'GET') {
                    return Response::error(403, "Clé d'API en lecture seule");
                }
            }
            return ($route->handler)($r, $user);
        } catch (Refused $e) {
            return Response::error($e->getCode(), $e->getMessage());
        } catch (\Throwable $e) {
            error_log($e::class . ': ' . $e->getMessage());
            return Response::error(500, 'Erreur interne');
        }
    }

    /**
     * Clé d'API (Bearer) si l'en-tête est présent, sinon cookie d'appareil. Un Bearer invalide n'est pas
     * rattrapé par le cookie : un agent doit voir son erreur.
     *
     * @return array{0: ?array<string,mixed>, 1: string} utilisateur (null si refusé) et portée (`write` pour un cookie)
     */
    private function authenticate(Request $r): array
    {
        $bearer = $r->bearer();
        if ($bearer !== '') {
            $key = $this->auth->authenticateApiKey($bearer);
            return $key === null ? [null, ''] : [$key['user'], $key['scope']];
        }
        return [$this->auth->authenticate($r->cookies[self::COOKIE] ?? ''), 'write'];
    }

    private function cookieLine(string $value, int $maxAge): string
    {
        return self::COOKIE . '=' . $value . '; Path=/; Max-Age=' . $maxAge . '; HttpOnly; SameSite=Strict'
            . ($this->secureCookie ? '; Secure' : '');
    }
}
