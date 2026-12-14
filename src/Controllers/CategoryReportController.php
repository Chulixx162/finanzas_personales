<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\CategoryReportService;

/**
 * Controlador POO para reportes por categoría y exportación a CSV / PDF.
 *
 * Atiende el adaptador `controllers/categoryReportController.php` y la vista `views/reports/category_report.php`.
 */
class CategoryReportController extends Controller
{
    /**
     * Servicio de agregación y exportación de reportes por categoría.
     *
     * @var CategoryReportService
     */
    private CategoryReportService $service;

    /**
     * Inicializa el controlador con el servicio de reportes por categoría.
     *
     * @param ?CategoryReportService $service Servicio de reportes (opcional, se instancia por defecto).
     */
    public function __construct(?CategoryReportService $service = null)
    {
        $this->service = $service ?? new CategoryReportService();
    }

    /**
     * Prepara los datos del reporte por categoría para la vista.
     *
     * Ruta/Acción: `GET views/reports/category_report.php` (vía `controllers/categoryReportController.php`).
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}), normaliza `periodo`,
     * `desde` y `hasta` y delega la validación de fechas y rangos a {@see CategoryReportService::buildReport()}.
     *
     * @param array<string, mixed> $query  Parámetros de filtro (`periodo`, `desde`, `hasta`).
     * @param ?int                 $userId ID del usuario autenticado (opcional).
     * @return array<string, mixed> Datos agregados, totales, segmentos gráficos y posibles errores de periodo.
     *
     * @throws \RuntimeException Si falla la autenticación con callback personalizado o la consulta de datos.
     */
    public function index(array $query = [], ?int $userId = null): array
    {
        $resolvedUserId = $userId ?? Auth::requireAuth();

        $periodInput = is_string($query['periodo'] ?? null) ? $query['periodo'] : 'anio_actual';
        $fromInput   = is_string($query['desde'] ?? null) ? trim($query['desde']) : '';
        $toInput     = is_string($query['hasta'] ?? null) ? trim($query['hasta']) : '';

        return $this->service->buildReport($resolvedUserId, $periodInput, $fromInput, $toInput);
    }

    /**
     * Genera y descarga el CSV del reporte agrupado por categoría.
     *
     * Ruta/Acción: `GET controllers/categoryReportController.php?action=export_csv`.
     * Validaciones: reutiliza {@see index()} para autenticar al usuario y validar los parámetros de periodo.
     * Responsabilidades: emite cabeceras de descarga CSV UTF-8, imprime el reporte y termina si `$terminate` es true.
     *
     * @param array<string, mixed> $query     Parámetros de periodo del reporte (`periodo`, `desde`, `hasta`).
     * @param ?int                 $userId    ID del usuario autenticado (opcional).
     * @param bool                 $terminate Indica si debe finalizar la ejecución tras emitir el CSV.
     * @return string Contenido CSV generado cuando `$terminate` es falso.
     *
     * @throws \RuntimeException Si no se puede inicializar el flujo CSV en memoria.
     */
    public function exportCategoryCsv(array $query = [], ?int $userId = null, bool $terminate = true): string
    {
        $data = $this->index($query, $userId);
        $csv  = $this->service->generateCategoryReportCsv($data['reporte'] ?? []);

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=reporte_categorias_' . date('Y-m-d') . '.csv');
        }

        echo $csv;

        if ($terminate) {
            exit;
        }

        return $csv;
    }

    /**
     * Genera y descarga el CSV de movimientos filtrados (compatible con historial y reportes).
     *
     * Ruta/Acción: exportación de detalle de movimientos desde reportes.
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}) y normaliza filtros en
     * {@see CategoryReportService::getExportData()}.
     * Responsabilidades: envía cabeceras CSV de descarga, imprime la salida y termina si `$terminate` es verdadero.
     *
     * @param array<string, mixed> $query     Filtros aplicables a la consulta de movimientos.
     * @param ?int                 $userId    ID del usuario autenticado (opcional).
     * @param bool                 $terminate Indica si debe finalizar la ejecución tras emitir el CSV.
     * @return string Contenido CSV generado cuando `$terminate` es falso.
     *
     * @throws \RuntimeException Si no se puede inicializar el flujo CSV en memoria.
     */
    public function exportMovementsCsv(array $query = [], ?int $userId = null, bool $terminate = true): string
    {
        $resolvedUserId = $userId ?? Auth::requireAuth();
        $exportData     = $this->service->getExportData($resolvedUserId, $query);
        $csv            = $this->service->generateMovementsCsv($exportData['movimientos']);

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename=reporte_movimientos_' . date('Y-m-d') . '.csv');
        }

        echo $csv;

        if ($terminate) {
            exit;
        }

        return $csv;
    }

    /**
     * Prepara los datos y carga la vista imprimible de exportación a PDF.
     *
     * Ruta/Acción: `GET controllers/categoryReportController.php?action=export_pdf`.
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}) y valida filtros en `$query`.
     * Responsabilidades: define `$movimientos` y `$presupuestoActual` para la plantilla `views/reports/print_pdf.php`
     * (o `$pdfViewPath`) y finaliza si `$terminate` es verdadero.
     *
     * @param array<string, mixed> $query       Filtros del rango de movimientos a imprimir.
     * @param ?int                 $userId      ID del usuario autenticado (opcional).
     * @param ?string              $pdfViewPath Ruta personalizada de la vista imprimible (opcional).
     * @param bool                 $terminate   Indica si debe terminar la ejecución tras cargar la vista.
     * @return void
     *
     * @throws \RuntimeException Si falla la autenticación con callback personalizado o la consulta de datos.
     */
    public function exportMovementsPdf(
        array $query = [],
        ?int $userId = null,
        ?string $pdfViewPath = null,
        bool $terminate = true
    ): void {
        $resolvedUserId    = $userId ?? Auth::requireAuth();
        $exportData        = $this->service->getExportData($resolvedUserId, $query);
        $movimientos       = $exportData['movimientos'];
        $presupuestoActual = $exportData['presupuestoActual'];
        $filtros           = $exportData['filtros'];

        $view = $pdfViewPath ?? dirname(__DIR__, 2) . '/views/reports/print_pdf.php';
        require $view;

        if ($terminate) {
            exit;
        }
    }
}
