<?php
// controllers/usersController.php
// Adaptador procedural hacia App\Controllers\AuthController (registro).

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/app.php';

use App\Controllers\AuthController;

$controller = new AuthController();
$controller->register($_POST, (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
