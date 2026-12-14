<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\BudgetHistoryService;

/**
 * Controlador POO para gestión de presupuesto mensual, historial presupuestario y exportaciones.
 */
class BudgetHistoryController
{
    private BudgetHistoryService $service;

    public function __construct(?BudgetHistoryService $service = null)
    {
        $this->service = $service ?? new BudgetHistoryService();
    }

    /**
     * Prepara los datos para las vistas de presupuestos e historial.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function index(array $query = [], ?int $userId = null): array
    {
        $resolvedUserId = $userId ?? Auth::requireAuth();

        $noticeKey      = is_string($query['aviso'] ?? null) ? $query['aviso'] : null;
        $minQuery       = is_string($query['min'] ?? null) ? $query['min'] : null;
        $selectedPeriod = is_string($query['periodo'] ?? null) ? $query['periodo'] : null;

        return $this->service->buildViewData($resolvedUserId, $noticeKey, $minQuery, $selectedPeriod);
    }

    /**
     * Procesa la actualización del presupuesto mensual enviada por POST.
     *
     * @param array<string, mixed> $post
     * @return array{ok: bool, notice: string, min: ?int, redirect: string}
     */
    public function update(
        array $post = [],
        ?int $userId = null,
        string $viewPath = 'views/presupuestos/index.php',
        bool $terminate = true
    ): array {
        $resolvedUserId = $userId ?? Auth::requireAuth();
        $rawBudget      = is_string($post['presupuesto'] ?? null) ? $post['presupuesto'] : '';
        $csrfToken      = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;

        $result = $this->service->updateBudget($resolvedUserId, $rawBudget, $csrfToken);

        $redirect = $viewPath . '?aviso=' . $result['notice'];
        if ($result['notice'] === 'menor_asignado' && $result['min'] !== null) {
            $redirect .= '&min=' . $result['min'];
        }

        if ($terminate) {
            if (function_exists('redirigir')) {
                redirigir($redirect);
            }

            if (!headers_sent()) {
                header('Location: /' . ltrim($redirect, '/'));
            }

            exit;
        }

        return $result + ['redirect' => $redirect];
    }

    /**
     * Exporta movimientos filtrados a CSV con BOM UTF-8.
     *
     * @param array<string, mixed> $query
     */
    public function exportCsv(array $query = [], ?int $userId = null, bool $terminate = true): string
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
    public function exportPdf(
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
