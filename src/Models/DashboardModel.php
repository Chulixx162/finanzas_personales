<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para consultas del dashboard y datos de gráficos.
 */
class DashboardModel extends BaseModel
{
    private const ALLOWED_PROCEDURES = [
        'sp_dashboard_resumen',
        'sp_dashboard_balance_mensual',
        'sp_dashboard_gastos_categoria',
        'sp_dashboard_presupuesto_categoria',
    ];

    /**
     * Obtiene datos básicos del usuario para validar sesión activa.
     *
     * @return array{id_usuario: int, nombre: string, correo: string, presupuesto_mensual: float}|null
     */
    public function getUserById(int $userId): ?array
    {
        $sql = 'SELECT id_usuario, nombre, correo, presupuesto_mensual FROM usuarios WHERE id_usuario = ? LIMIT 1';

        try {
            $row = $this->queryOne($sql, [$userId]);

            if ($row === null) {
                return null;
            }

            return [
                'id_usuario'          => (int) $row['id_usuario'],
                'nombre'              => (string) $row['nombre'],
                'correo'              => (string) $row['correo'],
                'presupuesto_mensual' => (float) ($row['presupuesto_mensual'] ?? 0.0),
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Resumen de ingresos y gastos del usuario (la fecha final es exclusiva).
     *
     * @return array{ingresos: float, gastos: float}
     */
    public function getMonthlySummary(int $userId, string $start, string $end): array
    {
        $rows = $this->executeProcedure('sp_dashboard_resumen', $userId, $start, $end);

        if ($rows === null || !isset($rows[0])) {
            return ['ingresos' => 0.0, 'gastos' => 0.0];
        }

        return [
            'ingresos' => (float) ($rows[0]['ingresos'] ?? 0),
            'gastos'   => (float) ($rows[0]['gastos'] ?? 0),
        ];
    }

    /**
     * Obtiene el presupuesto mensual vigente del usuario.
     */
    public function getUserBudget(int $userId): float
    {
        $sql = 'SELECT presupuesto_mensual FROM usuarios WHERE id_usuario = ?';

        try {
            return (float) ($this->queryScalar($sql, [$userId]) ?? 0.0);
        } catch (Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Movimientos recientes del usuario en el periodo indicado.
     *
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: float}>
     */
    public function getRecentMovements(int $userId, string $start, string $end): array
    {
        $sql = "
            SELECT
                DATE_FORMAT(m.fecha, '%d/%m/%Y') AS fecha,
                COALESCE(m.descripcion, r.nombre) AS descripcion,
                c.nombre AS categoria,
                m.tipo,
                m.monto
            FROM movimientos m
            INNER JOIN rubros r
                ON r.id_rubro = m.id_rubro
            INNER JOIN categorias c
                ON c.id_categoria = r.id_categoria
            WHERE c.id_usuario = ?
              AND m.fecha >= ?
              AND m.fecha < ?
            ORDER BY
                m.fecha DESC,
                m.id_movimiento DESC
        ";

        try {
            $rows = $this->query($sql, [$userId, $start, $end]);

            return array_map(static fn(array $row): array => [
                (string) $row['fecha'],
                (string) $row['descripcion'],
                (string) $row['categoria'],
                (string) $row['tipo'],
                (float) $row['monto'],
            ], $rows);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Ingresos y gastos agrupados por año y mes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMonthlyBalance(int $userId, string $start, string $end): array
    {
        return $this->executeProcedure('sp_dashboard_balance_mensual', $userId, $start, $end) ?? [];
    }

    /**
     * Gastos del periodo agrupados por categoría.
     *
     * @return array<int, array{categoria: string, total: float}>
     */
    public function getExpensesByCategory(int $userId, string $start, string $end): array
    {
        $rows = $this->executeProcedure('sp_dashboard_gastos_categoria', $userId, $start, $end) ?? [];

        return array_map(static fn(array $row): array => [
            'categoria' => (string) $row['categoria'],
            'total'     => (float) $row['total'],
        ], $rows);
    }

    /**
     * Presupuesto proyectado frente al gasto real por categoría.
     *
     * @return array<int, array{categoria: string, presupuestado: float, gastado: float}>
     */
    public function getBudgetByCategory(int $userId, string $start, string $end): array
    {
        $rows = $this->executeProcedure('sp_dashboard_presupuesto_categoria', $userId, $start, $end) ?? [];

        return array_map(static fn(array $row): array => [
            'categoria'     => (string) $row['categoria'],
            'presupuestado' => (float) $row['presupuestado'],
            'gastado'       => (float) $row['gastado'],
        ], $rows);
    }

    /**
     * Todos los movimientos del usuario para filtros en tabla.
     *
     * @return array<int, array{fecha_iso: string, fecha: string, descripcion: string, categoria: string, rubro: string, tipo: string, monto: float}>
     */
    public function getAllMovements(int $userId): array
    {
        $sql = "
            SELECT
                DATE_FORMAT(m.fecha, '%Y-%m-%d') AS fecha_iso,
                DATE_FORMAT(m.fecha, '%d/%m/%Y') AS fecha,
                COALESCE(m.descripcion, r.nombre) AS descripcion,
                c.nombre AS categoria,
                r.nombre AS rubro,
                m.tipo,
                m.monto
            FROM movimientos m
            INNER JOIN rubros r
                ON r.id_rubro = m.id_rubro
            INNER JOIN categorias c
                ON c.id_categoria = r.id_categoria
            WHERE c.id_usuario = ?
            ORDER BY m.fecha DESC, m.id_movimiento DESC
        ";

        try {
            $rows = $this->query($sql, [$userId]);

            return array_map(static fn(array $row): array => [
                'fecha_iso'   => (string) $row['fecha_iso'],
                'fecha'       => (string) $row['fecha'],
                'descripcion' => (string) $row['descripcion'],
                'categoria'   => (string) $row['categoria'],
                'rubro'       => (string) $row['rubro'],
                'tipo'        => (string) $row['tipo'],
                'monto'       => (float) $row['monto'],
            ], $rows);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function executeProcedure(string $procedure, int $userId, string $start, string $end): ?array
    {
        if (!in_array($procedure, self::ALLOWED_PROCEDURES, true)) {
            $this->logError('executeProcedure', 'Procedimiento no permitido en dashboard: ' . $procedure);
            return null;
        }

        try {
            return $this->callProcedure($procedure, [$userId, $start, $end]);
        } catch (Throwable $e) {
            return null;
        }
    }
}
