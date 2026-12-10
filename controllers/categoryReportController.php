<?php
// controllers/categoryReportController.php
// Adaptador procedural hacia App\Controllers\CategoryReportController.
// Mantiene las variables y funciones esperadas por views/reports/category_report.php.

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/connection.php';

use App\Controllers\CategoryReportController;
use App\Models\CategoryReportModel;
use App\Services\CategoryReportService;

$idUsuario = requerir_login();

/**
 * Devuelve true si el texto es una fecha real con formato Y-m-d.
 */
function es_fecha_valida(string $texto): bool
{
    return (new CategoryReportService())->isValidDate($texto);
}

/**
 * Convierte el periodo elegido en [desde, hasta, error].
 */
function resolver_periodo(string $periodo, string $desdeTexto, string $hastaTexto): array
{
    return (new CategoryReportService())->resolvePeriod($periodo, $desdeTexto, $hastaTexto);
}

/**
 * Pesos a centavos enteros para comparar dinero sin errores de decimales.
 */
function a_centavos(float $valor): int
{
    return (new CategoryReportService())->toCents($valor);
}

$reportService    = new CategoryReportService(new CategoryReportModel($conn instanceof mysqli ? $conn : null));
$reportController = new CategoryReportController($reportService);

$accion = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';

if ($accion === 'export_csv') {
    $reportController->exportCategoryCsv($_GET, $idUsuario);
}

$datosReporte = $reportController->index($_GET, $idUsuario);

if ($accion === 'export_pdf') {
    $filtrosPdf = [
        'desde' => ($datosReporte['errorPeriodo'] === null) ? (string) $datosReporte['desde'] : '',
        'hasta' => ($datosReporte['errorPeriodo'] === null) ? (string) $datosReporte['hasta'] : '',
    ];
    $reportController->exportMovementsPdf($filtrosPdf, $idUsuario);
}

$periodos      = $datosReporte['periodos'];
$periodo       = $datosReporte['periodo'];
$desdeEntrada  = $datosReporte['desdeEntrada'];
$hastaEntrada  = $datosReporte['hastaEntrada'];
$desde         = $datosReporte['desde'];
$hasta         = $datosReporte['hasta'];
$errorPeriodo  = $datosReporte['errorPeriodo'];
$reporte       = $datosReporte['reporte'];
$totalIngresos = $datosReporte['totalIngresos'];
$totalGastos   = $datosReporte['totalGastos'];
$presupuesto   = $datosReporte['presupuesto'];
$saldo         = $datosReporte['saldo'];
$totalMovs     = $datosReporte['totalMovs'];
$segmentos     = $datosReporte['segmentos'];
$maxBarra      = $datosReporte['maxBarra'];
$verificacion  = $datosReporte['verificacion'];
$errorReporte  = $datosReporte['errorReporte'];
$directo       = $datosReporte['directo'];
$paleta        = $datosReporte['paleta'];
