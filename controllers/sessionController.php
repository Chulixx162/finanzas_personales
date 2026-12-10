<?php
// controllers/sessionController.php
// Adaptador procedural hacia App\Controllers\AuthController.

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\AuthController;
use App\Core\Session;

iniciar_sesion_segura();

header('Content-Type: application/json; charset=utf-8');
Session::sendPrivateHeaders();

$controller = new AuthController();
$controller->sessionEndpoint($_GET, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
