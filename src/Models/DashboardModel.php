<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para consultas del dashboard principal y generación de datos para gráficos.
 *
 * Opera sobre las tablas `usuarios`, `movimientos`, `rubros` y `categorias`, e invoca los
 * procedimientos almacenados `sp_dashboard_resumen`, `sp_dashboard_balance_mensual`,
 * `sp_dashboard_gastos_categoria` y `sp_dashboard_presupuesto_categoria`.
 */
class DashboardModel extends BaseModel
{
    /**
     * Lista blanca de procedimientos almacenados permitidos para el dashboard.
     *
     * @var array<int, string>
     */
    private const ALLOWED_PROCEDURES = [
        'sp_dashboard_resumen',
        'sp_dashboard_balance_mensual',
        'sp_dashboard_gastos_categoria',
        'sp_dashboard_presupuesto_categoria',
    ];

    /**
     * Obtiene datos básicos del usuario para validar la sesión activa y mostrar su perfil.
     *
     * Consulta la tabla `usuarios`.
     *
     * @param int $userId Identificador del usuario.
     * @return array{id_usuario: int, nombre: string, correo: string, presupuesto_mensual: float}|null Datos del usuario o null si no existe o falla la consulta.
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
     * Obtiene el resumen de ingresos y gastos del usuario en el rango indicado (fecha final exclusiva).
     *
     * Invoca el procedimiento almacenado `sp_dashboard_resumen`.
     *
     * @param int $userId Identificador del usuario.
     * @param string $start Fecha de inicio inclusiva (`YYYY-MM-DD`).
     * @param string $end Fecha de fin exclusiva (`YYYY-MM-DD`).
     * @return array{ingresos: float, gastos: float} Totales acumulados de ingresos y gastos.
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
     *
     * Consulta la tabla `usuarios`.
     *
     * @param int $userId Identificador del usuario.
     * @return float Monto del presupuesto mensual vigente o `0.0` si no está definido o falla la consulta.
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
     * Obtiene los movimientos recientes del usuario en el periodo indicado (fecha final exclusiva).
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario.
     * @param string $start Fecha de inicio inclusiva (`YYYY-MM-DD`).
     * @param string $end Fecha de fin exclusiva (`YYYY-MM-DD`).
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: float}> Lista indexada de movimientos `[fecha, descripcion, categoria, tipo, monto]`.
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
     * Obtiene los ingresos y gastos agrupados por año y mes dentro del periodo.
     *
     * Invoca el procedimiento almacenado `sp_dashboard_balance_mensual`.
     *
     * @param int $userId Identificador del usuario.
     * @param string $start Fecha de inicio inclusiva (`YYYY-MM-DD`).
     * @param string $end Fecha de fin exclusiva (`YYYY-MM-DD`).
     * @return array<int, array<string, mixed>> Serie mensual de balances.
     */
    public function getMonthlyBalance(int $userId, string $start, string $end): array
    {
        return $this->executeProcedure('sp_dashboard_balance_mensual', $userId, $start, $end) ?? [];
    }

    /**
     * Obtiene los gastos del periodo agrupados por categoría.
     *
     * Invoca el procedimiento almacenado `sp_dashboard_gastos_categoria`.
     *
     * @param int $userId Identificador del usuario.
     * @param string $start Fecha de inicio inclusiva (`YYYY-MM-DD`).
     * @param string $end Fecha de fin exclusiva (`YYYY-MM-DD`).
     * @return array<int, array{categoria: string, total: float}> Gastos agrupados por categoría.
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
     * Compara el presupuesto proyectado frente al gasto real por categoría en el periodo.
     *
     * Invoca el procedimiento almacenado `sp_dashboard_presupuesto_categoria`.
     *
     * @param int $userId Identificador del usuario.
     * @param string $start Fecha de inicio inclusiva (`YYYY-MM-DD`).
     * @param string $end Fecha de fin exclusiva (`YYYY-MM-DD`).
     * @return array<int, array{categoria: string, presupuestado: float, gastado: float}> Comparativo presupuestado vs. gastado por categoría.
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
     * Obtiene todos los movimientos históricos del usuario para filtros en tabla.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario.
     * @return array<int, array{fecha_iso: string, fecha: string, descripcion: string, categoria: string, rubro: string, tipo: string, monto: float}> Lista completa de movimientos del usuario.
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
     * Ejecuta un procedimiento almacenado permitido del dashboard validado contra `ALLOWED_PROCEDURES`.
     *
     * Puede invocar `sp_dashboard_resumen`, `sp_dashboard_balance_mensual`,
     * `sp_dashboard_gastos_categoria` o `sp_dashboard_presupuesto_categoria`.
     *
     * @param string $procedure Nombre del procedimiento almacenado a ejecutar.
     * @param int $userId Identificador del usuario.
     * @param string $start Fecha de inicio inclusiva (`YYYY-MM-DD`).
     * @param string $end Fecha de fin exclusiva (`YYYY-MM-DD`).
     * @return array<int, array<string, mixed>>|null Filas retornadas o null si el procedimiento no está permitido o falla.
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
