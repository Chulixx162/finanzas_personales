<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CategoryReportModel;
use DateTimeImmutable;

/**
 * Lógica de negocio para reportes por categoría, verificación contable y exportación CSV/PDF.
 *
 * Resuelve y valida rangos de fechas, ejecuta cálculos monetarios en centavos enteros
 * para evitar errores de redondeo, asigna colores y segmentos porcentuales para gráficos,
 * contrasta totales agrupados frente a totales directos y genera archivos CSV en UTF-8.
 */
class CategoryReportService
{
    /**
     * Paleta de colores hexadecimales asignada de forma cíclica a las categorías del reporte.
     *
     * @var array<int, string>
     */
    public const PALETTE = [
        '#6D28D9',
        '#FBBF24',
        '#10B981',
        '#EF4444',
        '#3B82F6',
        '#EC4899',
        '#14B8A6',
        '#F97316',
        '#8B5CF6',
        '#64748B',
    ];

    /**
     * Modelo de consultas agregadas y exportación para reportes por categoría.
     *
     * @var CategoryReportModel
     */
    private CategoryReportModel $model;

    /**
     * Inicializa el servicio de reportes por categoría.
     *
     * @param CategoryReportModel|null $model Modelo de reportes por categoría (por defecto instancia nueva).
     */
    public function __construct(?CategoryReportModel $model = null)
    {
        $this->model = $model ?? new CategoryReportModel();
    }

    /**
     * Catálogo de periodos disponibles para filtrar el reporte.
     *
     * @return array<string, string> Mapa de clave de periodo a etiqueta legible en español.
     */
    public function periods(): array
    {
        return [
            'mes_actual'      => 'Este mes',
            'mes_anterior'    => 'Mes anterior',
            'ultimos_3_meses' => 'Últimos 3 meses',
            'anio_actual'     => 'Este año',
            'todo'            => 'Todo el historial',
            'personalizado'   => 'Personalizado',
        ];
    }

    /**
     * Valida si un texto representa una fecha real en formato Y-m-d.
     *
     * @param string $text Cadena de fecha a validar.
     * @return bool True si corresponde a una fecha válida en formato exacto YYYY-MM-DD.
     */
    public function isValidDate(string $text): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);

        return $date !== false && $date->format('Y-m-d') === $text;
    }

    /**
     * Convierte un periodo seleccionado en [desde, hasta, error].
     *
     * Para el modo 'personalizado', valida que ambas fechas estén presentes,
     * tengan formato Y-m-d válido y que la fecha inicial no sea posterior a la final.
     *
     * @param string                 $period    Clave del periodo seleccionado.
     * @param string                 $fromInput Fecha inicial ingresada para periodo personalizado.
     * @param string                 $toInput   Fecha final ingresada para periodo personalizado.
     * @param DateTimeImmutable|null $today     Fecha de referencia opcional para pruebas.
     * @return array{0: string, 1: string, 2: ?string} Tupla [desde, hasta, mensajeError].
     * @throws \Exception Si la fecha de referencia no puede procesarse con DateTimeImmutable.
     */
    public function resolvePeriod(string $period, string $fromInput = '', string $toInput = '', ?DateTimeImmutable $today = null): array
    {
        $now = $today ?? new DateTimeImmutable('today');

        switch ($period) {
            case 'mes_anterior':
                $start = $now->modify('first day of last month');
                return [$start->format('Y-m-d'), $start->format('Y-m-t'), null];

            case 'ultimos_3_meses':
                $start = $now->modify('first day of this month')->modify('-2 months');
                return [$start->format('Y-m-d'), $now->format('Y-m-d'), null];

            case 'anio_actual':
                return [$now->format('Y-01-01'), $now->format('Y-m-d'), null];

            case 'todo':
                return ['2000-01-01', '2100-12-31', null];

            case 'personalizado':
                if ($fromInput === '' || $toInput === '') {
                    return [$fromInput, $toInput, 'Elige la fecha inicial y la fecha final del periodo.'];
                }
                if (!$this->isValidDate($fromInput) || !$this->isValidDate($toInput)) {
                    return [$fromInput, $toInput, 'Las fechas no son válidas.'];
                }
                if ($fromInput > $toInput) {
                    return [$fromInput, $toInput, 'La fecha inicial no puede ser posterior a la fecha final.'];
                }
                return [$fromInput, $toInput, null];

            default:
                return [$now->format('Y-m-01'), $now->format('Y-m-t'), null];
        }
    }

    /**
     * Convierte pesos a centavos enteros para evitar imprecisiones de punto flotante.
     *
     * @param float $amount Monto decimal en pesos.
     * @return int Equivalente redondeado en centavos enteros.
     */
    public function toCents(float $amount): int
    {
        return (int) round($amount * 100);
    }

    /**
     * Construye todos los datos, totales, segmentos gráficos y verificación contable del reporte.
     *
     * Valida la clave de periodo y rango de fechas, consulta totales agrupados por categoría
     * y totales directos, calcula saldo proyectado (presupuesto + ingresos - gastos),
     * porcentajes de gasto, segmentos angulares para gráficos y la tabla de cuadre contable.
     *
     * @param int                    $userId      Identificador del usuario autenticado.
     * @param string                 $periodInput Clave de periodo solicitada (por defecto 'anio_actual').
     * @param string                 $fromInput   Fecha inicial en formato Y-m-d para rango personalizado.
     * @param string                 $toInput     Fecha final en formato Y-m-d para rango personalizado.
     * @param DateTimeImmutable|null $today       Fecha de referencia opcional para pruebas.
     * @return array<string, mixed> Estructura completa del reporte lista para las vistas y exportaciones.
     * @throws \Exception Si resolvePeriod() no logra procesar la fecha de referencia.
     */
    public function buildReport(
        int $userId,
        string $periodInput = 'anio_actual',
        string $fromInput = '',
        string $toInput = '',
        ?DateTimeImmutable $today = null
    ): array {
        $periods = $this->periods();
        $period  = array_key_exists($periodInput, $periods) ? $periodInput : 'anio_actual';

        [$from, $to, $periodError] = $this->resolvePeriod($period, $fromInput, $toInput, $today);

        $report        = [];
        $totalIngresos = 0.0;
        $totalGastos   = 0.0;
        $presupuesto   = 0.0;
        $saldo         = 0.0;
        $totalMovs     = 0;
        $segmentos     = [];
        $maxBarra      = 0.0;
        $verificacion  = null;
        $errorReporte  = null;
        $directo       = null;

        if ($periodError === null) {
            $report      = $this->model->getReportByCategory($userId, $from, $to);
            $directo     = $this->model->getPeriodTotals($userId, $from, $to);
            $presupuesto = $this->model->getUserBudget($userId) ?? 0.0;

            if ($report === null || $directo === null) {
                $errorReporte = 'No se pudo generar el reporte en este momento. Inténtalo de nuevo; si el problema continúa, avisa al equipo de desarrollo.';
                $report       = [];
            }
        }

        if ($periodError === null && $errorReporte === null && is_array($report) && is_array($directo)) {
            $centIngresos = 0;
            $centGastos   = 0;
            $centMovs     = 0;

            foreach ($report as $row) {
                $centIngresos += $this->toCents((float) $row['total_ingresos']);
                $centGastos   += $this->toCents((float) $row['total_gastos']);
                $centMovs     += (int) $row['total_movimientos'];
            }

            $totalIngresos = (float) $directo['ingresos'];
            $totalGastos   = (float) $directo['gastos'];
            // Fórmula de negocio vigente del proyecto: saldo proyectado = presupuesto mensual + ingresos - gastos.
            $saldo         = $presupuesto + $totalIngresos - $totalGastos;
            $totalMovs     = (int) $directo['movimientos'];

            $accumulated = 0.0;
            $paletteSize = count(self::PALETTE);

            foreach ($report as $i => $row) {
                $rowIngresosCents = $this->toCents((float) $row['total_ingresos']);
                $rowGastosCents   = $this->toCents((float) $row['total_gastos']);

                $report[$i]['saldo'] = ($rowIngresosCents - $rowGastosCents) / 100;
                $report[$i]['pct_gastos'] = $centGastos > 0
                    ? ($rowGastosCents / $centGastos) * 100
                    : 0.0;
                $report[$i]['color'] = self::PALETTE[$i % $paletteSize];

                $maxBarra = max($maxBarra, (float) $row['total_ingresos'], (float) $row['total_gastos']);

                if ((float) $row['total_gastos'] > 0) {
                    $start        = $accumulated;
                    $accumulated += $report[$i]['pct_gastos'];
                    $segmentos[]  = [
                        'color'  => $report[$i]['color'],
                        'inicio' => round($start, 4),
                        'fin'    => round($accumulated, 4),
                    ];
                }
            }

            $comparisons = [
                ['Ingresos',    $centIngresos, $this->toCents($totalIngresos), true],
                ['Gastos',      $centGastos,   $this->toCents($totalGastos),   true],
                ['Movimientos', $centMovs,     $totalMovs,                      false],
            ];

            $verificacion = ['coincide' => true, 'filas' => []];

            foreach ($comparisons as [$name, $groupSum, $directTotal, $isMoney]) {
                $ok = $groupSum === $directTotal;
                $verificacion['coincide'] = $verificacion['coincide'] && $ok;
                $verificacion['filas'][] = [
                    'nombre'  => $name,
                    'grupos'  => $isMoney ? $groupSum / 100 : $groupSum,
                    'directo' => $isMoney ? $directTotal / 100 : $directTotal,
                    'dinero'  => $isMoney,
                    'ok'      => $ok,
                ];
            }
        }

        return [
            'idUsuario'     => $userId,
            'periodos'      => $periods,
            'periodo'       => $period,
            'desdeEntrada'  => $fromInput,
            'hastaEntrada'  => $toInput,
            'desde'         => $from,
            'hasta'         => $to,
            'errorPeriodo'  => $periodError,
            'reporte'       => $report,
            'totalIngresos' => $totalIngresos,
            'totalGastos'   => $totalGastos,
            'presupuesto'   => $presupuesto,
            'saldo'         => $saldo,
            'totalMovs'     => $totalMovs,
            'segmentos'     => $segmentos,
            'maxBarra'      => $maxBarra,
            'verificacion'  => $verificacion,
            'errorReporte'  => $errorReporte,
            'directo'       => $directo,
            'paleta'        => self::PALETTE,
        ];
    }

    /**
     * Prepara los movimientos filtrados y el presupuesto vigente para exportación CSV o PDF.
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
            'presupuestoActual' => $this->model->getUserBudget($userId),
            'filtros'           => $filters,
        ];
    }

    /**
     * Genera el contenido CSV (UTF-8 con BOM y separador ;) de movimientos filtrados.
     *
     * @param array<int, array<string, mixed>> $movements Listado de movimientos a exportar.
     * @return string Contenido completo del archivo CSV listo para descarga.
     * @throws \RuntimeException Si no se puede inicializar el flujo temporal php://temp en memoria.
     */
    public function generateMovementsCsv(array $movements): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('No se pudo inicializar el flujo CSV en memoria.');
        }

        // BOM UTF-8 para visualización correcta de tildes y ñ en Excel.
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['ID', 'Tipo', 'Monto ($)', 'Fecha y Hora', 'Rubro', 'Categoría', 'Descripción'], ';');

        foreach ($movements as $m) {
            fputcsv($handle, [
                $m['id_movimiento'] ?? '',
                self::sanitizeCsvCell(ucfirst((string) ($m['tipo'] ?? ''))),
                number_format((float) ($m['monto'] ?? 0), 2, ',', '.'),
                !empty($m['fecha']) ? date('d/m/Y H:i', strtotime((string) $m['fecha'])) : '',
                self::sanitizeCsvCell($m['rubro_nombre'] ?? ''),
                self::sanitizeCsvCell($m['categoria_nombre'] ?? ''),
                self::sanitizeCsvCell($m['descripcion'] ?? ''),
            ], ';');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Genera el contenido CSV (UTF-8 con BOM y separador ;) del resumen agrupado por categoría.
     *
     * @param array<int, array<string, mixed>> $reportRows Filas procesadas del reporte por categoría.
     * @return string Contenido completo del archivo CSV listo para descarga.
     * @throws \RuntimeException Si no se puede inicializar el flujo temporal php://temp en memoria.
     */
    public function generateCategoryReportCsv(array $reportRows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('No se pudo inicializar el flujo CSV en memoria.');
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Categoría', 'Movimientos', 'Ingresos ($)', 'Gastos ($)', 'Saldo ($)', '% de los gastos'], ';');

        foreach ($reportRows as $row) {
            fputcsv($handle, [
                self::sanitizeCsvCell($row['categoria'] ?? ''),
                (int) ($row['total_movimientos'] ?? 0),
                number_format((float) ($row['total_ingresos'] ?? 0), 2, ',', '.'),
                number_format((float) ($row['total_gastos'] ?? 0), 2, ',', '.'),
                number_format((float) ($row['saldo'] ?? 0), 2, ',', '.'),
                number_format((float) ($row['pct_gastos'] ?? 0), 1, ',', '.') . '%',
            ], ';');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Neutraliza celdas de texto que comiencen por caracteres de fórmula (=, +, -, @, TAB, CR)
     * para prevenir CSV/Formula Injection al abrir exportaciones en hojas de cálculo.
     *
     * @param mixed $value Valor crudo de la celda.
     * @return string Cadena segura para escribir en CSV.
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        if ($text !== '' && preg_match('/^[\t\r]*[=+\-@]|^[\t\r]/', $text) === 1) {
            return "'" . $text;
        }

        return $text;
    }
}
