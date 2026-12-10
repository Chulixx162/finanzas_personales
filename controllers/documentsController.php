<?php
// controllers/documentsController.php
// Adaptador procedural hacia App\Controllers\DocumentController.

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\DocumentController;

$controller = new DocumentController();
$controller->handle();
