<?php
// controllers/clientErrorController.php
// Adaptador procedural hacia App\Controllers\ClientErrorController.

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Controllers\ClientErrorController;

const CLIENTE_MAX_BYTES = ClientErrorController::MAX_BYTES;

$controller = new ClientErrorController();
$controller->handle();
