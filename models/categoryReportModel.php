<?php
// models/categoryReportModel.php
// Adaptador de compatibilidad hacia App\Models\CategoryReportModel.

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/connection.php';

use App\Models\CategoryReportModel;

/**
 * Instancia compartida del modelo POO de reportes por categoría.
 */
function obtener_modelo_reporte_categoria(): CategoryReportModel
{
    global $conn;
    static $model = null;

    if ($model === null) {
        $model = new CategoryReportModel($conn instanceof mysqli ? $conn : null);
    }

    return $model;
}

/**
 * Presupuesto mensual vigente del usuario.
 */
function obtener_presupuesto_usuario(int $idUsuario): float
{
    return obtener_modelo_reporte_categoria()->getUserBudget($idUsuario) ?? 0.0;
}

/**
 * Movimientos de un usuario agrupados por categoría.
 * Devuelve null si el procedimiento falló.
 */
function obtener_reporte_por_categoria(
    int $idUsuario,
    string $desde,
    string $hasta
): ?array {
    return obtener_modelo_reporte_categoria()->getReportByCategory($idUsuario, $desde, $hasta);
}

/**
 * Totales generales de ingresos, gastos y movimientos del periodo.
 * Devuelve null si el procedimiento falló.
 */
function obtener_totales_periodo(
    int $idUsuario,
    string $desde,
    string $hasta
): ?array {
    return obtener_modelo_reporte_categoria()->getPeriodTotals($idUsuario, $desde, $hasta);
}
