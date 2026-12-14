<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DashboardModel;
use DateTimeImmutable;

/**
 * Servicio POO para preparar resumen, movimientos y series de gráficos del dashboard.
 *
 * Consolida los indicadores mensuales (ingresos, gastos, presupuesto y saldo),
 * movimientos recientes y estructuras seriadas para Chart.js.
 */
class DashboardService
{
    /**
     * Modelo de consultas agregadas para el tablero principal.
     *
     * @var DashboardModel
     */
    private DashboardModel $model;

    /**
     * Inicializa el servicio del dashboard.
     *
     * @param DashboardModel|null $model Modelo del dashboard (por defecto instancia nueva).
     */
    public function __construct(?DashboardModel $model = null)
    {
        $this->model = $model ?? new DashboardModel();
    }

    /**
     * Verifica la existencia del usuario en BD.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array{id_usuario: int, nombre: string, correo: string, presupuesto_mensual: float}|null Datos básicos del usuario o null si no existe.
     */
    public function findUser(int $userId): ?array
    {
        return $this->model->getUserById($userId);
    }

    /**
     * Construye todos los indicadores, movimientos y datos de gráficos del dashboard.
     *
     * Calcula las fronteras del mes actual y la ventana de los últimos 6 meses,
     * obtiene el resumen financiero, el saldo proyectado (presupuesto + ingresos - gastos)
     * y delega el armado de series para Chart.js.
     *
     * @param int                    $userId Identificador del usuario autenticado.
     * @param DateTimeImmutable|null $today  Fecha de referencia opcional para pruebas.
     * @return array{
     *     ingresos: float,
     *     gastos: float,
     *     presupuesto: float,
     *     saldo: float,
     *     movimientos: array<int, array{0: string, 1: string, 2: string, 3: string, 4: float}>,
     *     datosGraficos: array<string, mixed>
     * } Indicadores del mes, listado reciente y series gráficas.
     * @throws \Exception Si la fecha inicial calculada no puede procesarse con DateTimeImmutable.
     */
    public function buildDashboardData(int $userId, ?DateTimeImmutable $today = null): array
    {
        $now            = $today ?? new DateTimeImmutable('today');
        $monthStart     = $now->modify('first day of this month')->format('Y-m-d');
        $monthEnd       = $now->modify('first day of next month')->format('Y-m-d');
        $sixMonthsStart = $now->modify('first day of this month')->modify('-5 months')->format('Y-m-d');

        $summary     = $this->model->getMonthlySummary($userId, $monthStart, $monthEnd);
        $ingresos    = (float) ($summary['ingresos'] ?? 0);
        $gastos      = (float) ($summary['gastos'] ?? 0);
        $presupuesto = $this->model->getUserBudget($userId);
        // Fórmula de negocio vigente del proyecto: saldo disponible = presupuesto mensual + ingresos - gastos.
        $saldo       = $presupuesto + $ingresos - $gastos;

        $movimientos    = $this->model->getRecentMovements($userId, $monthStart, $monthEnd);
        $monthlyRows    = $this->model->getMonthlyBalance($userId, $sixMonthsStart, $monthEnd);
        $categoryRows   = $this->model->getExpensesByCategory($userId, $monthStart, $monthEnd);
        $budgetRows     = $this->model->getBudgetByCategory($userId, $monthStart, $monthEnd);
        $datosGraficos  = $this->buildChartData($monthlyRows, $categoryRows, $budgetRows, $sixMonthsStart);

        return [
            'ingresos'      => $ingresos,
            'gastos'        => $gastos,
            'presupuesto'   => $presupuesto,
            'saldo'         => $saldo,
            'movimientos'   => $movimientos,
            'datosGraficos' => $datosGraficos,
        ];
    }

    /**
     * Construye las tres estructuras de datos para Chart.js (últimos 6 meses, categorías y presupuesto).
     *
     * Rellena con cero los meses sin movimientos dentro de la ventana continua de 6 meses.
     *
     * @param array<int, array<string, mixed>>                                         $monthlyRows    Totales de ingresos y gastos agrupados por año y mes.
     * @param array<int, array{categoria: string, total: float}>                       $categoryRows   Totales de gastos por categoría en el mes.
     * @param array<int, array{categoria: string, presupuestado: float, gastado: float}> $budgetRows     Comparativo presupuestado vs gastado por categoría.
     * @param string                                                                   $sixMonthsStart Fecha inicial (Y-m-d) de la serie semestral.
     * @return array<string, mixed> Series estructuradas bajo claves 'meses', 'categorias' y 'presupuesto'.
     * @throws \Exception Si $sixMonthsStart tiene un formato inválido para DateTimeImmutable.
     */
    public function buildChartData(
        array $monthlyRows,
        array $categoryRows,
        array $budgetRows,
        string $sixMonthsStart
    ): array {
        $monthMap = [];

        foreach ($monthlyRows as $row) {
            $key = sprintf('%04d-%02d', (int) $row['anio'], (int) $row['mes']);
            $monthMap[$key] = $row;
        }

        $labels   = [];
        $ingresos = [];
        $gastos   = [];
        $cursor   = new DateTimeImmutable($sixMonthsStart);

        for ($i = 0; $i < 6; $i++) {
            $key        = $cursor->format('Y-m');
            $labels[]   = $cursor->format('M');
            $ingresos[] = (float) ($monthMap[$key]['ingresos'] ?? 0);
            $gastos[]   = (float) ($monthMap[$key]['gastos'] ?? 0);
            $cursor     = $cursor->modify('+1 month');
        }

        return [
            'meses' => [
                'labels'   => $labels,
                'ingresos' => $ingresos,
                'gastos'   => $gastos,
            ],
            'categorias' => [
                'labels'  => array_column($categoryRows, 'categoria'),
                'valores' => array_column($categoryRows, 'total'),
            ],
            'presupuesto' => [
                'labels'        => array_column($budgetRows, 'categoria'),
                'presupuestado' => array_column($budgetRows, 'presupuestado'),
                'gastado'       => array_column($budgetRows, 'gastado'),
            ],
        ];
    }
}
