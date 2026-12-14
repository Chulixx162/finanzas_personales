<?php
// controllers/usersController.php
// Adaptador procedural hacia App\Controllers\AuthController (registro).

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\AuthController;

iniciar_sesion_segura();

$controller = new AuthController();
$controller->register($_POST, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
