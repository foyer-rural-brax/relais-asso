<?php
declare(strict_types=1);

namespace RelaisAsso\Http;

/**
 * Une route de l'API : le routage et la documentation OpenAPI sortent de la même déclaration,
 * la spec ne peut donc pas se désynchroniser du code.
 */
final class Route
{
    /**
     * @param \Closure(Request, ?array<string,mixed>): Response $handler reçoit la requête et l'utilisateur (null si route publique)
     * @param string|null $body nom du schéma (components.schemas) du corps JSON attendu
     * @param array<int,array{description:string, schema?:string}> $responses réponses documentées, par code HTTP
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $tag,
        public readonly string $summary,
        public readonly \Closure $handler,
        public readonly bool $public = false,
        public readonly string $description = '',
        public readonly ?string $body = null,
        public readonly array $responses = [200 => ['description' => 'OK']],
    ) {}
}
