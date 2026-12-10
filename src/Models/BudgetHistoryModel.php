<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Modelo POO (PDO) para presupuesto mensual, historial de cambios y uso por categoría.
 */
class BudgetHistoryModel
{
    private ?PDO $connection;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Historial de cambios de presupuesto del usuario, del más reciente al más antiguo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getHistory(int $userId): array
    {
        $pdo = $this->resolveConnection();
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
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            return is_array($rows) ? $rows : [];
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [];
        }
    }

    /**
     * Presupuesto mensual vigente del usuario (null si aún no tiene uno definido).
     */
    public function getCurrentBudget(int $userId): ?float
    {
        $pdo = $this->resolveConnection();
        $sql = 'SELECT presupuesto_mensual FROM usuarios WHERE id_usuario = ?';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!$row || $row['presupuesto_mensual'] === null) {
                return null;
            }

            return (float) $row['presupuesto_mensual'];
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return null;
        }
    }

    /**
     * Actualiza el presupuesto mensual mediante el procedimiento almacenado sp_actualizar_presupuesto.
     */
    public function updateMonthlyBudget(int $userId, float $newBudget): bool
    {
        $pdo  = $this->resolveConnection();
        $stmt = null;

        try {
            $stmt = $pdo->prepare('CALL sp_actualizar_presupuesto(?, ?)');
            $ok   = $stmt->execute([$userId, $newBudget]);
            $this->clearPendingResults($stmt);

            return $ok;
        } catch (PDOException $e) {
            error_log($e->getMessage());

            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }

            return false;
        }
    }

    /**
     * Uso del presupuesto del mes actual agrupado por categoría.
     *
     * @return array<int, array{id_categoria: int, categoria: string, asignado: float, gastado: float}>
     */
    public function getBudgetUsage(int $userId, ?DateTimeImmutable $today = null): array
    {
        $pdo   = $this->resolveConnection();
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
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$start, $end, $userId, $end, $start]);

            $usage = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $usage[] = [
                    'id_categoria' => (int) $row['id_categoria'],
                    'categoria'    => (string) $row['categoria'],
                    'asignado'     => (float) $row['asignado'],
                    'gastado'      => (float) $row['gastado'],
                ];
            }
            $stmt->closeCursor();

            return $usage;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [];
        }
    }

    /**
     * Cupo máximo asignado a los rubros del usuario en algún mes desde el mes actual.
     */
    public function getMaxMonthlyAllocated(int $userId, ?DateTimeImmutable $today = null): float
    {
        $pdo = $this->resolveConnection();
        $sql = '
            SELECT r.monto_proyectado, r.fecha_inicio, r.fecha_fin
            FROM rubros r
            INNER JOIN categorias c ON c.id_categoria = r.id_categoria
            WHERE c.id_usuario = ?
        ';

        $rubros = [];

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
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
            $stmt->closeCursor();
        } catch (PDOException $e) {
            error_log($e->getMessage());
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
     * Obtiene los meses (YYYY-MM) con movimientos registrados o rubros activos.
     *
     * @return array<int, string>
     */
    public function getMonthsWithMovements(int $userId): array
    {
        $pdo    = $this->resolveConnection();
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
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId, $userId]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($row['periodo'])) {
                    $months[] = (string) $row['periodo'];
                }
            }
            $stmt->closeCursor();
        } catch (PDOException $e) {
            error_log($e->getMessage());
        }

        if ($months === []) {
            $months[] = date('Y-m');
        }

        return $months;
    }

    /**
     * Obtiene el reporte financiero mensual (ingresos, gastos, balance y transacciones).
     *
     * @return array{transacciones: array<int, array<string, mixed>>, totalIngresos: float, totalGastos: float, balance: float}
     */
    public function getMonthlyFinancialReport(int $userId, string $period): array
    {
        $pdo = $this->resolveConnection();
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
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId, $period]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $row['monto']   = (float) $row['monto'];
                $transactions[] = $row;

                if ($row['tipo'] === 'ingreso') {
                    $totalIngresos += $row['monto'];
                } elseif ($row['tipo'] === 'gasto') {
                    $totalGastos += $row['monto'];
                }
            }
            $stmt->closeCursor();
        } catch (PDOException $e) {
            error_log($e->getMessage());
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
     * @param array{desde?: string, hasta?: string, tipo?: string} $filters
     * @return array<int, array<string, mixed>>
     */
    public function getMovementsForExport(int $userId, array $filters = []): array
    {
        $pdo        = $this->resolveConnection();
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
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            return is_array($rows) ? $rows : [];
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [];
        }
    }

    private function monthIndex(string $date): ?int
    {
        if (preg_match('/^(\d{4})-(\d{2})/', $date, $m) !== 1) {
            return null;
        }

        return ((int) $m[1] * 12) + ((int) $m[2] - 1);
    }

    private function clearPendingResults(PDOStatement $stmt): void
    {
        try {
            while ($stmt->nextRowset()) {
                // Consume cualquier conjunto de resultados adicional dejado por CALL.
            }
            $stmt->closeCursor();
        } catch (Throwable $e) {
            error_log('BudgetHistory (liberar resultados PDO): ' . $e->getMessage());
        }
    }

    private function resolveConnection(): PDO
    {
        if ($this->connection instanceof PDO) {
            return $this->connection;
        }

        if (class_exists(\App\Core\Database::class)) {
            $db = \App\Core\Database::getInstance();
            if (method_exists($db, 'getConnection')) {
                $conn = $db->getConnection();
                if ($conn instanceof PDO) {
                    $this->connection = $conn;
                    return $this->connection;
                }
            }
        }

        $envFile = dirname(__DIR__, 2) . '/config/env.php';
        if (!function_exists('app_env') && is_file($envFile)) {
            require_once $envFile;
        }

        $host     = (string) self::readEnv('DB_HOST', '127.0.0.1');
        $port     = (int) self::readEnv('DB_PORT', 3306);
        $user     = (string) self::readEnv('DB_USER', 'root');
        $password = (string) self::readEnv('DB_PASS', '');
        $database = (string) self::readEnv('DB_NAME', 'finanzas_personales');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database);

        try {
            $this->connection = new PDO($dsn, $user, $password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);

            return $this->connection;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            throw new \RuntimeException('Error al conectar con la base de datos mediante PDO.', (int) $e->getCode(), $e);
        }
    }

    private static function readEnv(string $key, mixed $default = null): mixed
    {
        if (function_exists('app_env')) {
            return app_env($key, $default);
        }

        $value = getenv($key);
        if ($value === false) {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? false;
        }

        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return $value;
    }
}
