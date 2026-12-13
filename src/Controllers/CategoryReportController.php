<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\CategoryReportService;

/**
 * Controlador POO para reportes por categoría y exportación a CSV / PDF.
 */
class CategoryReportController
{
    private CategoryReportService $service;

    public function __construct(?CategoryReportService $service = null)
    {
        $this->service = $service ?? new CategoryReportService();
    }

    /**
     * Prepara los datos del reporte por categoría para la vista.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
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
     * @param array<string, mixed> $query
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
     * @param array<string, mixed> $query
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
     * @param array<string, mixed> $query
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
