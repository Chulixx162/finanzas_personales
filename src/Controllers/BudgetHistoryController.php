<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\BudgetHistoryService;

/**
 * Controlador POO para gestión de presupuesto mensual, historial presupuestario y exportaciones.
 *
 * Atiende el adaptador `controllers/budgetHistoryController.php` y las vistas de presupuestos e historial.
 */
class BudgetHistoryController
{
    /**
     * Servicio de lógica presupuestaria, historial y exportación.
     *
     * @var BudgetHistoryService
     */
    private BudgetHistoryService $service;

    /**
     * Inicializa el controlador con el servicio de historial presupuestario.
     *
     * @param ?BudgetHistoryService $service Servicio de presupuestos (opcional, se instancia por defecto).
     */
    public function __construct(?BudgetHistoryService $service = null)
    {
        $this->service = $service ?? new BudgetHistoryService();
    }

    /**
     * Prepara los datos para las vistas de presupuestos e historial presupuestario.
     *
     * Ruta/Acción: `GET views/presupuestos/index.php` y `GET views/budget_history/index.php`
     * (vía `controllers/budgetHistoryController.php`).
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}) y normaliza
     * los parámetros de consulta `aviso`, `min` y `periodo` como cadenas opcionales.
     *
     * @param array<string, mixed> $query  Parámetros de consulta (`aviso`, `min`, `periodo`).
     * @param ?int                 $userId ID del usuario autenticado (opcional; si es null se resuelve vía Auth).
     * @return array<string, mixed> Datos estructurados para renderizar las vistas de presupuesto e historial.
     *
     * @throws \RuntimeException Si falla la autenticación con callback personalizado o la conexión de datos.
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
     * Ruta/Acción: `POST controllers/budgetHistoryController.php`.
     * Validaciones: exige sesión autenticada (`$userId` o {@see Auth::requireAuth()}), extrae `presupuesto` y `csrf_token`,
     * y delega la validación CSRF, rango numérico y límite mínimo asignado a {@see BudgetHistoryService::updateBudget()}.
     * Responsabilidades: construye la URL de redirección con el aviso resultante y redirige si `$terminate` es verdadero.
     *
     * @param array<string, mixed> $post      Datos del formulario (`presupuesto`, `csrf_token`).
     * @param ?int                 $userId    ID del usuario autenticado (opcional).
     * @param string               $viewPath  Ruta base de la vista destino para la redirección.
     * @param bool                 $terminate Indica si debe redirigir y finalizar la ejecución.
     * @return array{ok: bool, notice: string, min: ?int, redirect: string} Resultado de la actualización y ruta destino.
     *
     * @throws \RuntimeException Si falla la autenticación con callback personalizado o la persistencia en base de datos.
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
     * Ruta/Acción: `GET controllers/budgetHistoryController.php?action=export_csv`.
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}) y delega la sanitización
     * de filtros de consulta a {@see BudgetHistoryService::getExportData()}.
     * Responsabilidades: envía cabeceras HTTP de descarga CSV, imprime el contenido generado y finaliza si `$terminate` es true.
     *
     * @param array<string, mixed> $query     Filtros de búsqueda aplicados a los movimientos.
     * @param ?int                 $userId    ID del usuario autenticado (opcional).
     * @param bool                 $terminate Indica si debe terminar la ejecución tras imprimir el CSV.
     * @return string Contenido CSV generado cuando `$terminate` es falso.
     *
     * @throws \RuntimeException Si no se puede inicializar el flujo temporal CSV en memoria.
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
     * Ruta/Acción: `GET controllers/budgetHistoryController.php?action=export_pdf`.
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}) y aplica los filtros de `$query`.
     * Responsabilidades: expone `$movimientos` y `$presupuestoActual` e incluye `views/reports/print_pdf.php` (o `$pdfViewPath`).
     *
     * @param array<string, mixed> $query       Filtros aplicados al reporte de movimientos.
     * @param ?int                 $userId      ID del usuario autenticado (opcional).
     * @param ?string              $pdfViewPath Ruta alternativa a la plantilla imprimible (opcional).
     * @param bool                 $terminate   Indica si debe terminar la ejecución después de cargar la vista.
     * @return void
     *
     * @throws \RuntimeException Si falla la autenticación con callback personalizado o la consulta de datos.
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
