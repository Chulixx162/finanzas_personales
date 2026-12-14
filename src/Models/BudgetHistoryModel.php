<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Throwable;

/**
 * Modelo POO (PDO) para la gestión de presupuesto mensual, historial de cambios y reportes financieros.
 *
 * Opera sobre las tablas `historial_presupuesto`, `usuarios`, `categorias`, `rubros` y `movimientos`,
 * e invoca el procedimiento almacenado `sp_actualizar_presupuesto`.
 */
class BudgetHistoryModel extends BaseModel
{
    /**
     * Obtiene el historial de cambios de presupuesto del usuario, del más reciente al más antiguo.
     *
     * Consulta la tabla `historial_presupuesto`. Captura errores internamente y devuelve `[]` si falla.
     *
     * @param int $userId Identificador del usuario propietario.
     * @return array<int, array<string, mixed>> Lista de registros históricos de cambios de presupuesto.
     */
    public function getHistory(int $userId): array
    {
        $sql = '
            SELECT
                id_historial,
                presupuesto_anterior,
                presupuesto_nuevo,
                (presupuesto_nuevo - presupuesto_anterior) AS diferencia,
                fecha_cambio
            FROM historial_presupuesto
            WHERE id_usuario = ?
            ORDER BY fecha_cambio DESC, id_historial DESC
        ';

        try {
            return $this->query($sql, [$userId]);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Obtiene el presupuesto mensual vigente del usuario.
     *
     * Consulta la tabla `usuarios`.
     *
     * @param int $userId Identificador del usuario.
     * @return float|null Monto del presupuesto mensual vigente o null si no está definido o ocurre un error.
     */
    public function getCurrentBudget(int $userId): ?float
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
     * Actualiza el presupuesto mensual del usuario invocando el procedimiento almacenado `sp_actualizar_presupuesto`.
     *
     * El procedimiento actualiza la tabla `usuarios` y registra el cambio en `historial_presupuesto`.
     *
     * @param int $userId Identificador del usuario.
     * @param float $newBudget Nuevo monto de presupuesto mensual.
     * @return bool True si la actualización se ejecutó correctamente; false en caso de error.
     */
    public function updateMonthlyBudget(int $userId, float $newBudget): bool
    {
        try {
            return $this->callProcedureExecute('sp_actualizar_presupuesto', [$userId, $newBudget]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Calcula el uso del presupuesto del mes actual agrupado por categoría.
     *
     * Consulta las tablas `categorias`, `rubros` y `movimientos`.
     *
     * @param int $userId Identificador del usuario.
     * @param DateTimeImmutable|null $today Fecha de referencia opcional (por defecto el día actual).
     * @return array<int, array{id_categoria: int, categoria: string, asignado: float, gastado: float}> Resumen por categoría con monto asignado y gastado.
     */
    public function getBudgetUsage(int $userId, ?DateTimeImmutable $today = null): array
    {
        $now   = $today ?? new DateTimeImmutable('today');
        $start = $now->modify('first day of this month')->format('Y-m-d');
        $end   = $now->modify('first day of next month')->format('Y-m-d');

        $sql = "
            SELECT
                c.id_categoria,
                c.nombre AS categoria,
                SUM(r.monto_proyectado) AS asignado,
                COALESCE(SUM(g.gastado), 0) AS gastado
            FROM categorias c
            INNER JOIN rubros r ON r.id_categoria = c.id_categoria
            LEFT JOIN (
                SELECT id_rubro, SUM(monto) AS gastado
                FROM movimientos
                WHERE tipo = 'gasto' AND fecha >= ? AND fecha < ?
                GROUP BY id_rubro
            ) g ON g.id_rubro = r.id_rubro
            WHERE c.id_usuario = ?
              AND r.fecha_inicio < ?
              AND r.fecha_fin >= ?
            GROUP BY c.id_categoria, c.nombre
            ORDER BY asignado DESC, c.nombre
        ";

        try {
            $rows = $this->query($sql, [$start, $end, $userId, $end, $start]);

            return array_map(static fn(array $row): array => [
                'id_categoria' => (int) $row['id_categoria'],
                'categoria'    => (string) $row['categoria'],
                'asignado'     => (float) $row['asignado'],
                'gastado'      => (float) $row['gastado'],
            ], $rows);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Calcula el cupo máximo asignado a los rubros del usuario en algún mes desde el mes actual en adelante.
     *
     * Consulta las tablas `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario.
     * @param DateTimeImmutable|null $today Fecha de referencia opcional (por defecto el día actual).
     * @return float Monto máximo mensual comprometido entre rubros vigentes/futuros, o `0.0` si falla la consulta.
     */
    public function getMaxMonthlyAllocated(int $userId, ?DateTimeImmutable $today = null): float
    {
        $sql = '
            SELECT r.monto_proyectado, r.fecha_inicio, r.fecha_fin
            FROM rubros r
            INNER JOIN categorias c ON c.id_categoria = r.id_categoria
            WHERE c.id_usuario = ?
        ';

        $rubros = [];

        try {
            $rows = $this->query($sql, [$userId]);

            foreach ($rows as $row) {
                $ini = $this->monthIndex((string) $row['fecha_inicio']);
                $fin = $this->monthIndex((string) $row['fecha_fin']);
                if ($ini === null || $fin === null) {
                    continue;
                }

                $rubros[] = [
                    'ini'   => $ini,
                    'fin'   => $fin,
                    'monto' => (float) $row['monto_proyectado'],
                ];
            }
        } catch (Throwable $e) {
            return 0.0;
        }

        $now          = $today ?? new DateTimeImmutable('today');
        $currentMonth = ((int) $now->format('Y') * 12) + ((int) $now->format('n')) - 1;
        $max          = 0.0;

        foreach ($rubros as $a) {
            if ($a['fin'] < $currentMonth) {
                continue;
            }

            $month = max($a['ini'], $currentMonth);
            $sum   = 0.0;

            foreach ($rubros as $r) {
                if ($r['ini'] <= $month && $month <= $r['fin']) {
                    $sum += $r['monto'];
                }
            }

            $max = max($max, $sum);
        }

        return $max;
    }

    /**
     * Obtiene los periodos (`YYYY-MM`) con movimientos registrados o rubros activos del usuario.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`. Si no existen periodos o falla la consulta,
     * devuelve al menos el periodo del mes actual.
     *
     * @param int $userId Identificador del usuario.
     * @return array<int, string> Lista ordenada descendentemente de periodos en formato `YYYY-MM`.
     */
    public function getMonthsWithMovements(int $userId): array
    {
        $months = [];

        $sql = "
            SELECT DISTINCT periodo FROM (
                SELECT DATE_FORMAT(m.fecha, '%Y-%m') AS periodo
                FROM movimientos m
                INNER JOIN rubros r_mov ON m.id_rubro = r_mov.id_rubro
                INNER JOIN categorias c_mov ON r_mov.id_categoria = c_mov.id_categoria
                WHERE c_mov.id_usuario = ?

                UNION

                SELECT DATE_FORMAT(r.fecha_inicio + INTERVAL t.n MONTH, '%Y-%m') AS periodo
                FROM rubros r
                INNER JOIN categorias c ON r.id_categoria = c.id_categoria
                CROSS JOIN (
                    SELECT 0 AS n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3
                    UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7
                    UNION SELECT 8 UNION SELECT 9 UNION SELECT 10 UNION SELECT 11
                    UNION SELECT 12 UNION SELECT 13 UNION SELECT 14 UNION SELECT 15
                ) t
                WHERE c.id_usuario = ?
                  AND r.fecha_inicio + INTERVAL t.n MONTH <= r.fecha_fin
            ) AS periodos_combinados
            ORDER BY periodo DESC
        ";

        try {
            $rows = $this->query($sql, [$userId, $userId]);

            foreach ($rows as $row) {
                if (!empty($row['periodo'])) {
                    $months[] = (string) $row['periodo'];
                }
            }
        } catch (Throwable $e) {
            // Se usa el mes actual como respaldo si falla la consulta.
        }

        if ($months === []) {
            $months[] = date('Y-m');
        }

        return $months;
    }

    /**
     * Obtiene el reporte financiero mensual (ingresos, gastos, balance y detalle de transacciones).
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario.
     * @param string $period Periodo mensual en formato `YYYY-MM`.
     * @return array{transacciones: array<int, array<string, mixed>>, totalIngresos: float, totalGastos: float, balance: float} Estructura con transacciones y totales del periodo.
     */
    public function getMonthlyFinancialReport(int $userId, string $period): array
    {
        $sql = "
            SELECT m.*
            FROM movimientos m
            INNER JOIN rubros r ON m.id_rubro = r.id_rubro
            INNER JOIN categorias c ON r.id_categoria = c.id_categoria
            WHERE c.id_usuario = ? AND DATE_FORMAT(m.fecha, '%Y-%m') = ?
            ORDER BY m.fecha DESC, m.id_movimiento DESC
        ";

        $transactions  = [];
        $totalIngresos = 0.0;
        $totalGastos   = 0.0;

        try {
            $rows = $this->query($sql, [$userId, $period]);

            foreach ($rows as $row) {
                $row['monto']   = (float) $row['monto'];
                $transactions[] = $row;

                if ($row['tipo'] === 'ingreso') {
                    $totalIngresos += $row['monto'];
                } elseif ($row['tipo'] === 'gasto') {
                    $totalGastos += $row['monto'];
                }
            }
        } catch (Throwable $e) {
            // El error queda registrado en BaseModel::logError().
        }

        return [
            'transacciones' => $transactions,
            'totalIngresos' => $totalIngresos,
            'totalGastos'   => $totalGastos,
            'balance'       => $totalIngresos - $totalGastos,
        ];
    }

    /**
     * Obtiene los movimientos filtrados del usuario para exportar a CSV o PDF.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario.
     * @param array{desde?: string, hasta?: string, tipo?: string} $filters Filtros opcionales por fecha inicial (`desde`), fecha final (`hasta`) y tipo (`ingreso`|`gasto`).
     * @return array<int, array<string, mixed>> Lista de movimientos con nombre de rubro y categoría.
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
     * Convierte una fecha `YYYY-MM...` en un índice entero absoluto de mes para comparar rangos.
     *
     * @param string $date Cadena de fecha que inicia con `YYYY-MM`.
     * @return int|null Índice de mes calculado o null si el formato no coincide.
     */
    private function monthIndex(string $date): ?int
    {
        if (preg_match('/^(\d{4})-(\d{2})/', $date, $m) !== 1) {
            return null;
        }

        return ((int) $m[1] * 12) + ((int) $m[2] - 1);
    }
}
