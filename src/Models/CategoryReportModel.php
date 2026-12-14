<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para consultas de reportes por categoría y exportación de movimientos.
 */
class CategoryReportModel extends BaseModel
{
    private const ALLOWED_PROCEDURES = [
        'sp_reporte_por_categoria',
        'sp_reporte_totales_periodo',
    ];

    /**
     * Movimientos del usuario agrupados por categoría para un rango de fechas.
     * Devuelve null si el procedimiento almacenado falla.
     *
     * @return array<int, array{id_categoria: int, categoria: string, total_movimientos: int, total_ingresos: float, total_gastos: float}>|null
     */
    public function getReportByCategory(int $userId, string $from, string $to): ?array
    {
        $rows = $this->executeReportProcedure('sp_reporte_por_categoria', $userId, $from, $to);

        if ($rows === null) {
            return null;
        }

        return array_map(static fn(array $row): array => [
            'id_categoria'      => (int) $row['id_categoria'],
            'categoria'         => (string) $row['categoria'],
            'total_movimientos' => (int) $row['total_movimientos'],
            'total_ingresos'    => (float) $row['total_ingresos'],
            'total_gastos'      => (float) $row['total_gastos'],
        ], $rows);
    }

    /**
     * Totales generales de ingresos, gastos y cantidad de movimientos del periodo.
     * Devuelve null si el procedimiento almacenado falla.
     *
     * @return array{ingresos: float, gastos: float, movimientos: int}|null
     */
    public function getPeriodTotals(int $userId, string $from, string $to): ?array
    {
        $totals = [
            'ingresos'    => 0.0,
            'gastos'      => 0.0,
            'movimientos' => 0,
        ];

        $rows = $this->executeReportProcedure('sp_reporte_totales_periodo', $userId, $from, $to);

        if ($rows === null) {
            return null;
        }

        if (isset($rows[0])) {
            $totals = [
                'ingresos'    => (float) $rows[0]['ingresos'],
                'gastos'      => (float) $rows[0]['gastos'],
                'movimientos' => (int) $rows[0]['movimientos'],
            ];
        }

        return $totals;
    }

    /**
     * Obtiene el presupuesto mensual vigente del usuario (null si no está definido).
     */
    public function getUserBudget(int $userId): ?float
    {
        $sql = 'SELECT presupuesto_mensual FROM usuarios WHERE id_usuario = ?';

        try {
            $value = $this->queryScalar($sql, [$userId]);

            return $value !== null ? (float) $value : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Obtiene los movimientos filtrados del usuario para exportar a CSV o PDF.
     *
     * @param array{desde?: string, hasta?: string, tipo?: string} $filters
     * @return array<int, array<string, mixed>>
     */
    public function getMovementsForExport(int $userId, array $filters = []): array
    {
        $conditions = ['c.id_usuario = ?'];
        $params     = [$userId];

        if (!empty($filters['desde'])) {
            $conditions[] = 'm.fecha >= ?';
            $params[]     = $filters['desde'] . ' 00:00:00';
        }

        if (!empty($filters['hasta'])) {
            $conditions[] = 'm.fecha <= ?';
            $params[]     = $filters['hasta'] . ' 23:59:59';
        }

        if (!empty($filters['tipo']) && in_array($filters['tipo'], ['ingreso', 'gasto'], true)) {
            $conditions[] = 'm.tipo = ?';
            $params[]     = $filters['tipo'];
        }

        $whereSql = implode(' AND ', $conditions);

        $sql = "
            SELECT
                m.id_movimiento,
                m.tipo,
                m.monto,
                m.fecha,
                m.descripcion,
                r.nombre AS rubro_nombre,
                c.nombre AS categoria_nombre
            FROM movimientos m
            INNER JOIN rubros r ON m.id_rubro = r.id_rubro
            INNER JOIN categorias c ON r.id_categoria = c.id_categoria
            WHERE {$whereSql}
            ORDER BY m.fecha DESC, m.id_movimiento DESC
        ";

        try {
            return $this->query($sql, $params);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function executeReportProcedure(string $procedure, int $userId, string $from, string $to): ?array
    {
        if (!in_array($procedure, self::ALLOWED_PROCEDURES, true)) {
            $this->logError('executeReportProcedure', 'Procedimiento no permitido en reportes: ' . $procedure);
            return null;
        }

        try {
            return $this->callProcedure($procedure, [$userId, $from, $to]);
        } catch (Throwable $e) {
            return null;
        }
    }
}
