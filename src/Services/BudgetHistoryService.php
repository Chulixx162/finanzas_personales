<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Csrf;
use App\Models\BudgetHistoryModel;

/**
 * Reglas de negocio para actualización de presupuesto mensual, historial y reportes asociados.
 *
 * Valida tokens CSRF, formato y límites de montos de presupuesto, controla que no se reduzca
 * por debajo del máximo mensual ya asignado en rubros, consolida datos para vistas
 * y genera exportaciones CSV de movimientos filtrados.
 */
class BudgetHistoryService
{
    /**
     * Modelo de persistencia para presupuesto mensual, historial y reportes.
     *
     * @var BudgetHistoryModel
     */
    private BudgetHistoryModel $model;

    /**
     * Inicializa el servicio de historial y presupuesto.
     *
     * @param BudgetHistoryModel|null $model Modelo de historial de presupuesto (por defecto instancia nueva).
     */
    public function __construct(?BudgetHistoryModel $model = null)
    {
        $this->model = $model ?? new BudgetHistoryModel();
    }

    /**
     * Catálogo de mensajes para notificaciones de presupuesto.
     *
     * @return array<string, array{0: string, 1: string}> Mapa de código de aviso a par [tipo, mensaje].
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
     * Trata de forma especial el código 'menor_asignado' interpolando el mínimo requerido
     * formateado con separadores de miles.
     *
     * @param string|null $noticeKey Clave de aviso recibida por query string.
     * @param string|null $minQuery  Monto mínimo mensual asignado en rubros (query param opcional).
     * @return array{0: string, 1: string}|null Par [tipo, mensaje] o null si la clave no existe.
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
     * Verifica el token CSRF con Csrf::validate(), comprueba valor no vacío,
     * formato numérico válido, tope máximo de 10 dígitos significativos, diferencia
     * respecto al presupuesto vigente y consistencia frente al máximo asignado en rubros.
     *
     * @param int         $userId    Identificador del usuario autenticado.
     * @param string      $rawBudget Valor crudo ingresado en el formulario.
     * @param string|null $csrfToken Token CSRF enviado en la petición POST.
     * @return array{ok: bool, notice: string, min: ?int} Resultado de la operación, código de aviso y mínimo requerido si aplica.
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
     * Consolida el catálogo de mensajes, aviso activo, token CSRF, historial de cambios,
     * uso porcentual por categorías, meses con movimientos y reporte mensual del periodo activo.
     *
     * @param int         $userId         Identificador del usuario autenticado.
     * @param string|null $noticeKey      Clave de aviso recibida por GET.
     * @param string|null $minQuery       Monto mínimo recibido por GET para avisos de restricción.
     * @param string|null $selectedPeriod Periodo seleccionado en formato YYYY-MM (por defecto el más reciente).
     * @return array<string, mixed> Estructura completa de datos para renderizar las vistas.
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

        $ultimoMesConMovs    = $this->model->getLatestMonthWithMovements($userId);
        $periodoPorDefecto   = ($ultimoMesConMovs !== null && in_array($ultimoMesConMovs, $mesesDisponibles, true))
            ? $ultimoMesConMovs
            : $mesesDisponibles[0];

        $periodoSeleccionado = ($selectedPeriod !== null && $selectedPeriod !== '' && in_array($selectedPeriod, $mesesDisponibles, true))
            ? $selectedPeriod
            : $periodoPorDefecto;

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
     * Sanitiza los filtros recibidos ('desde', 'hasta', 'tipo') y consulta el modelo.
     *
     * @param int                  $userId     Identificador del usuario autenticado.
     * @param array<string, mixed> $rawFilters Filtros sin sanitizar provenientes de la petición.
     * @return array{movimientos: array<int, array<string, mixed>>, presupuestoActual: ?float, filtros: array{desde: string, hasta: string, tipo: string}} Movimientos filtrados, presupuesto vigente y filtros normalizados.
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
     * @param array<int, array<string, mixed>> $movements Listado de movimientos a serializar.
     * @return string Contenido completo del archivo CSV listo para descarga.
     * @throws \RuntimeException Si no se puede inicializar el flujo temporal php://temp en memoria.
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
                CategoryReportService::sanitizeCsvCell(ucfirst((string) ($m['tipo'] ?? ''))),
                number_format((float) ($m['monto'] ?? 0), 2, ',', '.'),
                !empty($m['fecha']) ? date('d/m/Y H:i', strtotime((string) $m['fecha'])) : '',
                CategoryReportService::sanitizeCsvCell($m['rubro_nombre'] ?? ''),
                CategoryReportService::sanitizeCsvCell($m['categoria_nombre'] ?? ''),
                CategoryReportService::sanitizeCsvCell($m['descripcion'] ?? ''),
            ], ';');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
