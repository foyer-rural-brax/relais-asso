<?php
declare(strict_types=1);

// Routeur du serveur PHP intégré (développement uniquement) :
//   DIST_DIR=../app/dist php -S 0.0.0.0:8080 -t public bin/dev-router.php
// /api/* -> API ; le reste -> fichiers de la PWA construite (repli sur index.html).
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_starts_with($path, '/api/')) {
    require __DIR__ . '/../public/index.php';
    return true;
}
$dist = realpath(getenv('DIST_DIR') ?: __DIR__ . '/../../app/dist');
$file = $dist ? realpath($dist . $path) : false;
if (!$file || !str_starts_with($file, $dist . '/') || !is_file($file)) {
    $file = $dist . '/index.html';
}
$types = ['js' => 'text/javascript', 'css' => 'text/css', 'html' => 'text/html', 'svg' => 'image/svg+xml',
    'webmanifest' => 'application/manifest+json', 'json' => 'application/json', 'png' => 'image/png'];
header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
readfile($file);
return true;
