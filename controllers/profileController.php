<?php
// controllers/profileController.php
// Adaptador procedural hacia App\Controllers\ProfileController.

$accesoDirecto = basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__);

if ($accesoDirecto) {
    // Retiene cualquier texto suelto (un echo olvidado, un aviso de PHP) para que no
    // se mezcle con la respuesta JSON ni impida las redirecciones.
    ob_start();
}

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\ProfileController;

$controller = new ProfileController();
$viewData   = $controller->handleRequest($accesoDirecto);

$usuario    = $viewData['usuario'];
$csrf       = $viewData['csrf'];
$documentos = $viewData['documentos'];
$totalDocs  = $viewData['totalDocs'];
$docsListos = $viewData['docsListos'];
