<?php
// models/rubrosModel.php
// Adaptador de compatibilidad hacia App\Models\RubroModel y App\Services\RubroQuotaService (PDO).

require_once __DIR__ . '/../bootstrap.php';

use App\Models\RubroModel;
use App\Services\RubroQuotaService;

function obtener_modelo_rubro(): RubroModel
{
    static $model = null;

    if ($model === null) {
        $model = new RubroModel();
    }

    return $model;
}

function obtener_servicio_cupo_rubros(): RubroQuotaService
{
    static $service = null;

    if ($service === null) {
        $service = new RubroQuotaService(obtener_modelo_rubro());
    }

    return $service;
}

function obtenerRubrosPorUsuario($conn, $id_usuario): array
{
    return obtener_modelo_rubro()->findAllByUser((int) $id_usuario);
}

function obtenerRubroPorId($conn, $user_id, $rubro_id): ?array
{
    return obtener_modelo_rubro()->findById((int) $user_id, (int) $rubro_id);
}

function obtenerCategoriasParaSelect($conn, $user_id): array
{
    return obtener_modelo_rubro()->getCategoriesForSelect((int) $user_id);
}

function crearRubro($conn, $user_id, $id_categoria, $nombre, $monto_proyectado, $fecha_inicio, $fecha_fin): bool
{
    return obtener_modelo_rubro()->create(
        (int) $user_id,
        (int) $id_categoria,
        (string) $nombre,
        (float) $monto_proyectado,
        (string) $fecha_inicio,
        (string) $fecha_fin
    );
}

function actualizarRubro($conn, $user_id, $rubro_id, $id_categoria, $nombre, $monto_proyectado, $fecha_inicio, $fecha_fin): bool
{
    return obtener_modelo_rubro()->update(
        (int) $user_id,
        (int) $rubro_id,
        (int) $id_categoria,
        (string) $nombre,
        (float) $monto_proyectado,
        (string) $fecha_inicio,
        (string) $fecha_fin
    );
}

function eliminarRubro($conn, $user_id, $rubro_id): array
{
    return obtener_modelo_rubro()->delete((int) $user_id, (int) $rubro_id);
}

function rubro_indice_mes(string $fecha): ?int
{
    return obtener_servicio_cupo_rubros()->monthIndex($fecha);
}

function rubro_mes_actual(): int
{
    return obtener_servicio_cupo_rubros()->currentMonth();
}

function rubro_pesos($valor): string
{
    return obtener_servicio_cupo_rubros()->formatPesos($valor);
}

function obtenerCupoRubros($conn, int $user_id, int $excluir_id = 0): array
{
    return obtener_servicio_cupo_rubros()->getQuota($user_id, $excluir_id);
}

function rubro_disponible(array $cupo, int $ini, int $fin, ?int $desde = null): float
{
    return obtener_servicio_cupo_rubros()->available($cupo, $ini, $fin, $desde);
}

function rubro_max_asignado(array $cupo, ?int $desde = null): float
{
    return obtener_servicio_cupo_rubros()->maxAllocated($cupo, $desde);
}

function validarRubroContraPresupuesto(
    $conn,
    int $user_id,
    float $monto,
    string $fecha_inicio,
    string $fecha_fin,
    ?array $rubroActual = null
): ?string {
    return obtener_servicio_cupo_rubros()->validateAgainstBudget(
        $user_id,
        $monto,
        $fecha_inicio,
        $fecha_fin,
        $rubroActual
    );
}

function obtenerEstadoCupoRubros($conn, int $user_id): array
{
    return obtener_servicio_cupo_rubros()->getQuotaStatus($user_id);
}

function rubro_mensaje_limite(array $estado): string
{
    return obtener_servicio_cupo_rubros()->limitReachedMessage($estado);
}

function rubro_uso_porcentaje(array $rubro): float
{
    return obtener_servicio_cupo_rubros()->usagePercentage($rubro);
}
