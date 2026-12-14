<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para consultas de reportes por categoría, totales de periodo y exportación de movimientos.
 *
 * Opera sobre las tablas `usuarios`, `movimientos`, `rubros` y `categorias`, e invoca los procedimientos
 * almacenados `sp_reporte_por_categoria` y `sp_reporte_totales_periodo`.
 */
class CategoryReportModel extends BaseModel
{
    /**
     * Lista blanca de procedimientos almacenados permitidos para reportes por categoría.
     *
     * @var array<int, string>
     */
    private const ALLOWED_PROCEDURES = [
        'sp_reporte_por_categoria',
        'sp_reporte_totales_periodo',
    ];

    /**
     * Obtiene los movimientos del usuario agrupados por categoría para un rango de fechas.
     *
     * Invoca el procedimiento almacenado `sp_reporte_por_categoria`. Devuelve `null` si el procedimiento falla.
     *
     * @param int $userId Identificador del usuario.
     * @param string $from Fecha inicial del periodo (`YYYY-MM-DD`).
     * @param string $to Fecha final del periodo (`YYYY-MM-DD`).
     * @return array<int, array{id_categoria: int, categoria: string, total_movimientos: int, total_ingresos: float, total_gastos: float}>|null Filas del reporte o null en caso de error.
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
     * Obtiene los totales generales de ingresos, gastos y cantidad de movimientos del periodo.
     *
     * Invoca el procedimiento almacenado `sp_reporte_totales_periodo`. Devuelve `null` si falla.
     *
     * @param int $userId Identificador del usuario.
     * @param string $from Fecha inicial del periodo (`YYYY-MM-DD`).
     * @param string $to Fecha final del periodo (`YYYY-MM-DD`).
     * @return array{ingresos: float, gastos: float, movimientos: int}|null Totales del periodo o null si falla el procedimiento.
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
     * Obtiene el presupuesto mensual vigente del usuario.
     *
     * Consulta la tabla `usuarios`.
     *
     * @param int $userId Identificador del usuario.
     * @return float|null Presupuesto mensual vigente o null si no está definido o falla la consulta.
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
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario.
     * @param array{desde?: string, hasta?: string, tipo?: string} $filters Filtros opcionales por fecha (`desde`, `hasta`) y tipo (`ingreso`|`gasto`).
     * @return array<int, array<string, mixed>> Lista de movimientos filtrados con nombre de rubro y categoría.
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
     * Ejecuta de forma segura un procedimiento almacenado de reportes autorizado en `ALLOWED_PROCEDURES`.
     *
     * Invoca `sp_reporte_por_categoria` o `sp_reporte_totales_periodo`.
     *
     * @param string $procedure Nombre del procedimiento almacenado a ejecutar.
     * @param int $userId Identificador del usuario.
     * @param string $from Fecha inicial del rango (`YYYY-MM-DD`).
     * @param string $to Fecha final del rango (`YYYY-MM-DD`).
     * @return array<int, array<string, mixed>>|null Filas retornadas por el procedimiento o null si no está permitido o falla.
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
