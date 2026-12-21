<?php
declare(strict_types=1);

namespace RelaisAsso\Http;

/** Page HTML de Swagger UI (chargé depuis jsDelivr, version figée et vérifiée par SRI) pour explorer /api/openapi.json. */
final class SwaggerUi
{
    private const VERSION = '5.36.0';
    private const CSS_SRI = 'sha384-z/AtSaOHGn5MJ5auAHXUypohywlIWLBZo1jeGmhdpVIbCnFhxAH92cwdV41oyINc';
    private const JS_SRI = 'sha384-fUpRgC19yPykTqzdrUbdAg8NTiu16NEKf9U12J+IJWCg8/1mEI8f2+PEIz60Wyd+';

    public static function html(string $specUrl): string
    {
        $cdn = 'https://cdn.jsdelivr.net/npm/swagger-ui-dist@' . self::VERSION;
        $css = self::CSS_SRI;
        $js = self::JS_SRI;
        $spec = json_encode($specUrl, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return <<<HTML
        <!doctype html>
        <html lang="fr">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width, initial-scale=1">
          <title>Relais Asso — API</title>
          <link rel="stylesheet" href="$cdn/swagger-ui.css" integrity="$css" crossorigin="anonymous">
        </head>
        <body>
          <div id="ui"></div>
          <script src="$cdn/swagger-ui-bundle.js" integrity="$js" crossorigin="anonymous"></script>
          <script>SwaggerUIBundle({url: $spec, dom_id: '#ui', persistAuthorization: false});</script>
        </body>
        </html>
        HTML;
    }
}
