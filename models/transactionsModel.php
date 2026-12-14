<?php
// models/transactionsModel.php
// Adaptador procedural hacia App\Models\TransactionModel (PDO + Ingreso/Gasto).

require_once __DIR__ . '/../bootstrap.php';

use App\Entities\Movimiento;
use App\Models\TransactionModel;

const PERIODOS_MOVIMIENTOS = TransactionModel::PERIODOS_VALIDOS;
const UMBRAL_ALERTA_PRESUPUESTO = TransactionModel::UMBRAL_ALERTA_PRESUPUESTO;

function obtener_modelo_transacciones(): TransactionModel
{
    static $model = null;

    if ($model === null) {
        $model = new TransactionModel();
    }

    return $model;
}

function obtenerCategoriasParaFiltro($conn, $user_id): array
{
    return obtener_modelo_transacciones()->getCategoriesForFilter((int) $user_id);
}

function validarFechaFiltro($valor): string
{
    return obtener_modelo_transacciones()->validateFilterDate($valor);
}

function normalizarFiltrosMovimientos(array $entrada, array $categorias = []): array
{
    return obtener_modelo_transacciones()->normalizeFilters($entrada, $categorias);
}

function hayFiltrosActivos(array $filtros): bool
{
    return obtener_modelo_transacciones()->hasActiveFilters($filtros);
}

function obtenerMovimientosFiltrados($conn, $user_id, array $filtros = []): array
{
    return obtener_modelo_transacciones()->getFiltered((int) $user_id, $filtros);
}

function obtenerMovimientosPorUsuario($conn, $user_id): array
{
    return obtener_modelo_transacciones()->getFiltered((int) $user_id, []);
}

function resumirMovimientos(array $movimientos): array
{
    return obtener_modelo_transacciones()->summarize($movimientos);
}

function obtenerRubrosParaSelect($conn, $user_id): array
{
    return obtener_modelo_transacciones()->getRubrosForSelect((int) $user_id);
}

function crearMovimiento($conn, $user_id, $id_rubro, $tipo, $monto, $fecha, $descripcion): bool
{
    try {
        $movimiento = Movimiento::crearDesdeTipo(
            tipo: (string) $tipo,
            idRubro: (int) $id_rubro,
            monto: (float) $monto,
            fecha: !empty($fecha) ? (string) $fecha : null,
            descripcion: (string) $descripcion
        );
    } catch (InvalidArgumentException $e) {
        return false;
    }

    return obtener_modelo_transacciones()->create((int) $user_id, $movimiento);
}

function normalizarFechaMovimiento($valor): ?string
{
    return obtener_modelo_transacciones()->normalizeMovementDate($valor);
}

function obtenerMovimientoPorId($conn, $user_id, $id_movimiento): ?array
{
    return obtener_modelo_transacciones()->findById((int) $user_id, (int) $id_movimiento);
}

function actualizarMovimiento($conn, $user_id, $id_movimiento, $id_rubro, $tipo, $monto, $fecha, $descripcion): bool
{
    try {
        $movimiento = Movimiento::crearDesdeTipo(
            tipo: (string) $tipo,
            idRubro: (int) $id_rubro,
            monto: (float) $monto,
            fecha: (string) $fecha,
            descripcion: (string) $descripcion,
            idMovimiento: (int) $id_movimiento
        );
    } catch (InvalidArgumentException $e) {
        return false;
    }

    return obtener_modelo_transacciones()->update((int) $user_id, $movimiento);
}

function evaluarAlertaPresupuesto(int $user_id): array
{
    return obtener_modelo_transacciones()->evaluateBudgetAlert($user_id);
}

function parametrosAlertaPresupuesto(int $user_id, string $tipo, string $fecha): string
{
    if (!in_array($tipo, [Movimiento::TIPO_INGRESO, Movimiento::TIPO_GASTO], true)) {
        return '';
    }

    try {
        $movimiento = Movimiento::crearDesdeTipo($tipo, 1, 1.0, $fecha);
    } catch (InvalidArgumentException $e) {
        return '';
    }

    return obtener_modelo_transacciones()->budgetAlertQueryParams($user_id, $movimiento);
}
