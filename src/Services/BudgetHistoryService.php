<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Csrf;
use App\Models\BudgetHistoryModel;

/**
 * Reglas de negocio para actualización de presupuesto mensual, historial y reportes asociados.
 */
class BudgetHistoryService
{
    private BudgetHistoryModel $model;

    public function __construct(?BudgetHistoryModel $model = null)
    {
        $this->model = $model ?? new BudgetHistoryModel();
    }

    /**
     * Catálogo de mensajes para notificaciones de presupuesto.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function messages(): array
    {
        return [
            'actualizado' => ['ok',    'Presupuesto actualizado. El cambio quedó registrado en tu historial.'],
            'sin_cambio'  => ['info',  'El valor es igual a tu presupuesto actual, no se registró ningún cambio.'],
            'vacio'       => ['error', 'Escribe el nuevo valor del presupuesto.'],
            'invalido'    => ['error', 'El presupuesto debe ser un número mayor o igual a cero.'],
            'muy_grande'  => ['error', 'El presupuesto supera el máximo permitido ($9.999.999.999).'],
            'csrf'        => ['error', 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.'],
            'error'       => ['error', 'No se pudo guardar el cambio. Inténtalo de nuevo.'],
        ];
    }

    /**
     * Resuelve el aviso a mostrar en la vista según la clave de alerta recibida por GET.
     *
     * @return array{0: string, 1: string}|null
     */
    public function resolveNotice(?string $noticeKey, ?string $minQuery = null): ?array
    {
        if ($noticeKey === 'menor_asignado') {
            $min = max(0, (int) ($minQuery ?? 0));

            return [
                'error',
                'Tus rubros ya suman $' . number_format($min, 0, ',', '.')
                . ' en un mes, así que tu presupuesto no puede ser menor. Reduce tus rubros primero o elige un valor mayor.',
            ];
        }

        $catalog = $this->messages();

        return $catalog[$noticeKey ?? ''] ?? null;
    }

    /**
     * Valida y ejecuta la actualización del presupuesto mensual del usuario.
     *
     * @return array{ok: bool, notice: string, min: ?int}
     */
    public function updateBudget(int $userId, string $rawBudget, ?string $csrfToken): array
    {
        if (!Csrf::validate($csrfToken)) {
            return ['ok' => false, 'notice' => 'csrf', 'min' => null];
        }

        $trimmed = trim($rawBudget);

        if ($trimmed === '') {
            return ['ok' => false, 'notice' => 'vacio', 'min' => null];
        }

        if (preg_match('/^\$?\s*\d[\d.\s]*$/', $trimmed) !== 1) {
            return ['ok' => false, 'notice' => 'invalido', 'min' => null];
        }

        $digits = (string) preg_replace('/\D/', '', $trimmed);

        if (strlen(ltrim($digits, '0')) > 10) {
            return ['ok' => false, 'notice' => 'muy_grande', 'min' => null];
        }

        $newBudget = (float) $digits;
        $current   = $this->model->getCurrentBudget($userId);

        if ($current !== null && abs($current - $newBudget) < 0.005) {
            return ['ok' => false, 'notice' => 'sin_cambio', 'min' => null];
        }

        $minimum = $this->model->getMaxMonthlyAllocated($userId);

        if ($newBudget + 0.005 < $minimum && ($current === null || $newBudget < $current)) {
            return ['ok' => false, 'notice' => 'menor_asignado', 'min' => (int) ceil($minimum)];
        }

        $saved = $this->model->updateMonthlyBudget($userId, $newBudget);

        return [
            'ok'     => $saved,
            'notice' => $saved ? 'actualizado' : 'error',
            'min'    => null,
        ];
    }

    /**
     * Prepara todos los datos requeridos por las vistas de presupuestos e historial.
     *
     * @return array<string, mixed>
     */
    public function buildViewData(
        int $userId,
        ?string $noticeKey = null,
        ?string $minQuery = null,
        ?string $selectedPeriod = null
    ): array {
        $aviso = $this->resolveNotice($noticeKey, $minQuery);
        $csrf  = Csrf::token();

        $historial         = $this->model->getHistory($userId);
        $minAsignado       = $this->model->getMaxMonthlyAllocated($userId);
        $presupuestoActual = $this->model->getCurrentBudget($userId);

        $totalCambios = count($historial);
        $ultimoCambio = $historial[0]['fecha_cambio'] ?? null;

        $usoCategorias = $this->model->getBudgetUsage($userId);
        $totalAsignado = (float) array_sum(array_column($usoCategorias, 'asignado'));
        $totalGastado  = (float) array_sum(array_column($usoCategorias, 'gastado'));

        $hayPresupuesto = $presupuestoActual !== null && $presupuestoActual > 0;
        $pctAsignado    = $hayPresupuesto ? round(($totalAsignado / $presupuestoActual) * 100, 1) : null;
        $pctGastado     = $hayPresupuesto ? round(($totalGastado / $presupuestoActual) * 100, 1) : null;

        $mesesDisponibles = $this->model->getMonthsWithMovements($userId);
        if ($mesesDisponibles === []) {
            $mesesDisponibles[] = date('Y-m');
        }

        $periodoSeleccionado = ($selectedPeriod !== null && $selectedPeriod !== '')
            ? $selectedPeriod
            : $mesesDisponibles[0];

        $reporteMensual = $this->model->getMonthlyFinancialReport($userId, $periodoSeleccionado);

        return [
            'mensajes'            => $this->messages(),
            'aviso'               => $aviso,
            'csrf'                => $csrf,
            'historial'           => $historial,
            'minAsignado'         => $minAsignado,
            'presupuestoActual'   => $presupuestoActual,
            'totalCambios'        => $totalCambios,
            'ultimoCambio'        => $ultimoCambio,
            'usoCategorias'       => $usoCategorias,
            'totalAsignado'       => $totalAsignado,
            'totalGastado'        => $totalGastado,
            'hayPresupuesto'      => $hayPresupuesto,
            'pctAsignado'         => $pctAsignado,
            'pctGastado'          => $pctGastado,
            'mesesDisponibles'    => $mesesDisponibles,
            'periodoSeleccionado' => $periodoSeleccionado,
            'reporteMensual'      => $reporteMensual,
        ];
    }

    /**
     * Prepara movimientos filtrados y presupuesto vigente para exportación.
     *
     * @param array<string, mixed> $rawFilters
     * @return array{movimientos: array<int, array<string, mixed>>, presupuestoActual: ?float, filtros: array{desde: string, hasta: string, tipo: string}}
     */
    public function getExportData(int $userId, array $rawFilters = []): array
    {
        $filters = [
            'desde' => is_string($rawFilters['desde'] ?? null) ? trim($rawFilters['desde']) : '',
            'hasta' => is_string($rawFilters['hasta'] ?? null) ? trim($rawFilters['hasta']) : '',
            'tipo'  => is_string($rawFilters['tipo'] ?? null) ? trim($rawFilters['tipo']) : '',
        ];

        return [
            'movimientos'       => $this->model->getMovementsForExport($userId, $filters),
            'presupuestoActual' => $this->model->getCurrentBudget($userId),
            'filtros'           => $filters,
        ];
    }

    /**
     * Genera el contenido CSV (UTF-8 con BOM y separador ;) de movimientos filtrados.
     *
     * @param array<int, array<string, mixed>> $movements
     */
    public function generateMovementsCsv(array $movements): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('No se pudo inicializar el flujo CSV en memoria.');
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['ID', 'Tipo', 'Monto ($)', 'Fecha y Hora', 'Rubro', 'Categoría', 'Descripción'], ';');

        foreach ($movements as $m) {
            fputcsv($handle, [
                $m['id_movimiento'] ?? '',
                ucfirst((string) ($m['tipo'] ?? '')),
                number_format((float) ($m['monto'] ?? 0), 2, ',', '.'),
                !empty($m['fecha']) ? date('d/m/Y H:i', strtotime((string) $m['fecha'])) : '',
                $m['rubro_nombre'] ?? '',
                $m['categoria_nombre'] ?? '',
                $m['descripcion'] ?? '',
            ], ';');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
