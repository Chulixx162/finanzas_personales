<?php
// controllers/transactionsController.php
// Adaptador procedural hacia App\Controllers\TransactionController.

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\TransactionController;

$base       = '../';
$controller = new TransactionController();
$data       = $controller->handle();

extract($data, EXTR_SKIP);
