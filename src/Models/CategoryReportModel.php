<?php

declare(strict_types=1);

namespace App\Models;

use mysqli;
use mysqli_result;
use mysqli_sql_exception;
use mysqli_stmt;
use Throwable;

/**
 * Modelo POO para consultas de reportes por categoría y exportación de movimientos.
 */
class CategoryReportModel
{
    private const ALLOWED_PROCEDURES = [
        'sp_reporte_por_categoria',
        'sp_reporte_totales_periodo',
    ];

    private ?mysqli $connection;

    public function __construct(?mysqli $connection = null)
    {
        $this->connection = $connection;
    }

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

        $report = [];

        foreach ($rows as $row) {
            $report[] = [
                'id_categoria'      => (int) $row['id_categoria'],
                'categoria'         => (string) $row['categoria'],
                'total_movimientos' => (int) $row['total_movimientos'],
                'total_ingresos'    => (float) $row['total_ingresos'],
                'total_gastos'      => (float) $row['total_gastos'],
            ];
        }

        return $report;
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
        $conn = $this->resolveConnection();
        $sql  = 'SELECT presupuesto_mensual FROM usuarios WHERE id_usuario = ?';

        try {
            $stmt = $conn->prepare($sql);
            if (!$stmt instanceof mysqli_stmt) {
                error_log($conn->error);
                return null;
            }

            $stmt->bind_param('i', $userId);
            $stmt->execute();

            $result = $stmt->get_result();
            $row    = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (!$row || $row['presupuesto_mensual'] === null) {
                return null;
            }

            return (float) $row['presupuesto_mensual'];
        } catch (mysqli_sql_exception $e) {
            error_log($e->getMessage());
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
        $conn       = $this->resolveConnection();
        $movements  = [];
        $conditions = ['c.id_usuario = ?'];
        $types      = 'i';
        $params     = [$userId];

        if (!empty($filters['desde'])) {
            $conditions[] = 'm.fecha >= ?';
            $types       .= 's';
            $params[]     = $filters['desde'] . ' 00:00:00';
        }

        if (!empty($filters['hasta'])) {
            $conditions[] = 'm.fecha <= ?';
            $types       .= 's';
            $params[]     = $filters['hasta'] . ' 23:59:59';
        }

        if (!empty($filters['tipo']) && in_array($filters['tipo'], ['ingreso', 'gasto'], true)) {
            $conditions[] = 'm.tipo = ?';
            $types       .= 's';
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
            $stmt = $conn->prepare($sql);
            if ($stmt instanceof mysqli_stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();

                $result = $stmt->get_result();
                while ($result instanceof mysqli_result && ($row = $result->fetch_assoc())) {
                    $movements[] = $row;
                }

                $stmt->close();
            }
        } catch (mysqli_sql_exception $e) {
            error_log($e->getMessage());
        }

        return $movements;
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function executeReportProcedure(string $procedure, int $userId, string $from, string $to): ?array
    {
        if (!in_array($procedure, self::ALLOWED_PROCEDURES, true)) {
            error_log('Procedimiento no permitido en reportes: ' . $procedure);
            return null;
        }

        $conn = $this->resolveConnection();
        $sql  = "CALL {$procedure}(?, ?, ?)";
        $stmt = null;

        try {
            $stmt = $conn->prepare($sql);
            if (!$stmt instanceof mysqli_stmt) {
                error_log($procedure . ' (prepare): ' . $conn->error);
                return null;
            }

            $stmt->bind_param('iss', $userId, $from, $to);

            if (!$stmt->execute()) {
                error_log($procedure . ' (execute): ' . $stmt->error);
                $stmt->close();
                $this->clearPendingResults($conn);
                return null;
            }

            $rows   = [];
            $result = $stmt->get_result();

            if ($result instanceof mysqli_result) {
                while ($row = $result->fetch_assoc()) {
                    $rows[] = $row;
                }
                $result->free();
            }

            $stmt->close();
            $this->clearPendingResults($conn);

            return $rows;
        } catch (mysqli_sql_exception $e) {
            error_log($procedure . ': ' . $e->getMessage());

            if ($stmt instanceof mysqli_stmt) {
                try {
                    $stmt->close();
                } catch (Throwable) {
                    // La sentencia ya no puede cerrarse.
                }
            }

            $this->clearPendingResults($conn);
            return null;
        }
    }

    private function clearPendingResults(mysqli $conn): void
    {
        try {
            while ($conn->more_results() && $conn->next_result()) {
                $extra = $conn->store_result();
                if ($extra instanceof mysqli_result) {
                    $extra->free();
                }
            }
        } catch (mysqli_sql_exception $e) {
            error_log('Reportes (liberar resultados): ' . $e->getMessage());
        }
    }

    private function resolveConnection(): mysqli
    {
        if ($this->connection instanceof mysqli) {
            return $this->connection;
        }

        if (class_exists(\App\Core\Database::class)) {
            $this->connection = \App\Core\Database::getInstance()->getConnection();
            return $this->connection;
        }

        global $conn;
        if (!$conn instanceof mysqli) {
            require dirname(__DIR__, 2) . '/config/connection.php';
        }

        if (!$conn instanceof mysqli) {
            throw new \RuntimeException('No se pudo obtener la conexión MySQL.');
        }

        $this->connection = $conn;
        return $this->connection;
    }
}
