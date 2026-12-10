<?php
// controllers/rubrosController.php
// Adaptador procedural hacia App\Controllers\RubroController (PDO).

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../models/rubrosModel.php';

use App\Controllers\RubroController;
use App\Services\RubroService;

$idUsuario = requerir_login();
$user_id   = $_SESSION['user_id'];
$MAX_MONTO = RubroService::MAX_AMOUNT;

$rubroController = new RubroController();
$resultado       = $rubroController->handle(
    $_GET,
    $_POST,
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    (int) $idUsuario
);

$action     = $resultado['action'];
$rubros     = $resultado['rubros'];
$estadoCupo = $resultado['estadoCupo'];
$categorias = $resultado['categorias'];
$rubroEdit  = $resultado['rubroEdit'];
$cupoJson   = $resultado['cupoJson'];
