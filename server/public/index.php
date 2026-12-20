<?php
declare(strict_types=1);

// Point d'entrée unique de l'API : toutes les requêtes /api/* arrivent ici (voir public/.htaccess).
require __DIR__ . '/../vendor/autoload.php';

use RelaisAsso\Bootstrap;
use RelaisAsso\Http\Request;

Bootstrap::kernel(dirname(__DIR__))->handle(Request::fromGlobals())->send();
