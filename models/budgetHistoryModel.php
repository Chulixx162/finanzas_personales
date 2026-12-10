<?php
// models/budgetHistoryModel.php
// Adaptador de compatibilidad hacia App\Models\BudgetHistoryModel (PDO).

require_once __DIR__ . '/../bootstrap.php';

use App\Models\BudgetHistoryModel;

/**
 * Instancia compartida del modelo POO de presupuesto e historial.
 */
function obtener_modelo_historial_presupuesto(): BudgetHistoryModel
{
    static $model = null;

    if ($model === null) {
        $model = new BudgetHistoryModel();
    }

    return $model;
}

/**
 * Historial de cambios de presupuesto de UN usuario, del más reciente al más antiguo.
 */
function obtener_historial_presupuesto(int $idUsuario): array
{
    return obtener_modelo_historial_presupuesto()->getHistory($idUsuario);
}

/**
 * Presupuesto mensual vigente del usuario (null si aún no tiene uno definido).
 */
function obtener_presupuesto_actual(int $idUsuario): ?float
{
    return obtener_modelo_historial_presupuesto()->getCurrentBudget($idUsuario);
}

/**
 * Cambia el presupuesto mensual del usuario mediante sp_actualizar_presupuesto.
 */
function actualizar_presupuesto_mensual(int $idUsuario, float $nuevoPresupuesto): bool
{
    return obtener_modelo_historial_presupuesto()->updateMonthlyBudget($idUsuario, $nuevoPresupuesto);
}

/**
 * Uso del presupuesto del mes actual, por categoría.
 */
function obtener_uso_presupuesto(int $idUsuario): array
{
    return obtener_modelo_historial_presupuesto()->getBudgetUsage($idUsuario);
}

/**
 * Cupo máximo asignado a los rubros en algún mes desde el mes actual.
 */
function obtener_max_asignado_mensual(int $idUsuario): float
{
    return obtener_modelo_historial_presupuesto()->getMaxMonthlyAllocated($idUsuario);
}

/**
 * Meses (YYYY-MM) con movimientos o rubros activos.
 */
function obtener_meses_con_movimientos(int $idUsuario): array
{
    return obtener_modelo_historial_presupuesto()->getMonthsWithMovements($idUsuario);
}

/**
 * Reporte financiero de ingresos y gastos de un mes específico.
 */
function obtener_reporte_financiero_mensual(int $idUsuario, string $periodo): array
{
    return obtener_modelo_historial_presupuesto()->getMonthlyFinancialReport($idUsuario, $periodo);
}

/**
 * Obtiene los movimientos del usuario con sus rubros y categorías para exportar a reporte.
 */
function obtener_movimientos_reporte(int $idUsuario, array $filtros = []): array
{
    return obtener_modelo_historial_presupuesto()->getMovementsForExport($idUsuario, $filtros);
}
