<?php
// controllers/logoutController.php
// Adaptador procedural hacia App\Controllers\AuthController.

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\AuthController;

iniciar_sesion_segura();

$controller = new AuthController();
$controller->logout((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), true, $_POST);
