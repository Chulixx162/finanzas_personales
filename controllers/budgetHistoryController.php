<?php
// controllers/budgetHistoryController.php
// Adaptador procedural hacia App\Controllers\BudgetHistoryController (PDO).

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\BudgetHistoryController;

$idUsuario = requerir_login();
$vista     = 'views/presupuestos/index.php';

$budgetController = new BudgetHistoryController();

// 1. Exportación a CSV con filtros aplicados
if (isset($_GET['action']) && $_GET['action'] === 'export_csv') {
    $budgetController->exportCsv($_GET, $idUsuario);
}

// 2. Exportación a PDF
if (isset($_GET['action']) && $_GET['action'] === 'export_pdf') {
    $budgetController->exportPdf($_GET, $idUsuario);
}

// 3. Guardar un cambio de presupuesto (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $budgetController->update($_POST, $idUsuario, $vista);
}

// 4. Si acceden al controlador directamente por GET sin action, redirigir a la vista
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    redirigir($vista);
    exit;
}

// 5. Preparación explícita de variables para las vistas (views/presupuestos y views/budget_history)
$datosVista = $budgetController->index($_GET, $idUsuario);

$mensajes            = $datosVista['mensajes'];
$aviso               = $datosVista['aviso'];
$csrf                = $datosVista['csrf'];
$historial           = $datosVista['historial'];
$minAsignado         = $datosVista['minAsignado'];
$presupuestoActual   = $datosVista['presupuestoActual'];
$totalCambios        = $datosVista['totalCambios'];
$ultimoCambio        = $datosVista['ultimoCambio'];
$usoCategorias       = $datosVista['usoCategorias'];
$totalAsignado       = $datosVista['totalAsignado'];
$totalGastado        = $datosVista['totalGastado'];
$hayPresupuesto      = $datosVista['hayPresupuesto'];
$pctAsignado         = $datosVista['pctAsignado'];
$pctGastado          = $datosVista['pctGastado'];
$mesesDisponibles    = $datosVista['mesesDisponibles'];
$periodoSeleccionado = $datosVista['periodoSeleccionado'];
$reporteMensual      = $datosVista['reporteMensual'];
