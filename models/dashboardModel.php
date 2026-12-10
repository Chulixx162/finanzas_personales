<?php
// models/dashboardModel.php
// Adaptador de compatibilidad hacia App\Models\DashboardModel (PDO).

require_once __DIR__ . '/../bootstrap.php';

use App\Models\DashboardModel;

/**
 * Instancia compartida del modelo POO del dashboard.
 */
function obtener_modelo_dashboard(): DashboardModel
{
    static $model = null;

    if ($model === null) {
        $model = new DashboardModel();
    }

    return $model;
}

/**
 * Conservado por compatibilidad; PDO libera los cursores dentro del modelo.
 */
function dashboard_liberar_resultados(): void
{
}

/**
 * Resumen de ingresos y gastos del usuario (la fecha final es exclusiva).
 */
function dashboard_resumen_mensual(
    int $idUsuario,
    string $inicio,
    string $fin
): array {
    return obtener_modelo_dashboard()->getMonthlySummary($idUsuario, $inicio, $fin);
}

if (!function_exists('obtener_presupuesto_usuario')) {
    /**
     * Presupuesto mensual vigente del usuario.
     */
    function obtener_presupuesto_usuario(int $idUsuario): float
    {
        return obtener_modelo_dashboard()->getUserBudget($idUsuario);
    }
}

/**
 * Movimientos recientes del usuario durante el periodo consultado.
 */
function dashboard_movimientos_recientes(
    int $idUsuario,
    string $inicio,
    string $fin
): array {
    return obtener_modelo_dashboard()->getRecentMovements($idUsuario, $inicio, $fin);
}

/** Ingresos y gastos agrupados por mes. */
function dashboard_balance_mensual(
    int $idUsuario,
    string $inicio,
    string $fin
): array {
    return obtener_modelo_dashboard()->getMonthlyBalance($idUsuario, $inicio, $fin);
}

/** Gastos del periodo agrupados por categoría. */
function dashboard_gastos_por_categoria(
    int $idUsuario,
    string $inicio,
    string $fin
): array {
    return obtener_modelo_dashboard()->getExpensesByCategory($idUsuario, $inicio, $fin);
}

/** Presupuesto proyectado frente al gasto real por categoría. */
function dashboard_presupuesto_por_categoria(
    int $idUsuario,
    string $inicio,
    string $fin
): array {
    return obtener_modelo_dashboard()->getBudgetByCategory($idUsuario, $inicio, $fin);
}

/**
 * Obtener todos los movimientos del usuario para aplicar filtros.
 */
function dashboard_todos_movimientos(int $idUsuario): array
{
    return obtener_modelo_dashboard()->getAllMovements($idUsuario);
}
