<?php
// config/routes.php
// Definición central de rutas para el enrutador POO (App\Core\Router).

use App\Controllers\PageController;
use App\Core\Router;

$router = new Router();

$router->get('/', [PageController::class, 'home']);
$router->get('/terminos', [PageController::class, 'terms']);
$router->get('/privacidad', [PageController::class, 'privacy']);

return $router;
