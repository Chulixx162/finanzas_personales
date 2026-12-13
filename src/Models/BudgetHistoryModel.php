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
    /**
     * Conexión PDO inyectada o resuelta bajo demanda.
     *
     * @var PDO|null
     */
    private ?PDO $connection;

    /**
     * Inicializa el modelo con una conexión PDO opcional.
     *
     * No realiza consultas SQL ni invoca procedimientos almacenados.
     *
     * @param PDO|null $connection Conexión PDO existente o null para resolverla bajo demanda.
     */
    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Obtiene el historial de cambios de presupuesto del usuario, del más reciente al más antiguo.
     *
     * Consulta la tabla `historial_presupuesto`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array<int, array<string, mixed>> Lista de registros históricos de cambios de presupuesto.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Obtiene el presupuesto mensual vigente del usuario (null si aún no tiene uno definido).
     *
     * Consulta la tabla `usuarios`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return float|null Monto del presupuesto mensual o null si no está definido o falla la consulta.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Actualiza el presupuesto mensual del usuario.
     *
     * Invoca el procedimiento almacenado `sp_actualizar_presupuesto`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param float $newBudget Nuevo monto de presupuesto mensual.
     * @return bool True si el procedimiento se ejecutó correctamente, false en caso de error.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Calcula el uso del presupuesto del mes actual agrupado por categoría.
     *
     * Consulta las tablas `categorias`, `rubros` y `movimientos`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param DateTimeImmutable|null $today Fecha de referencia opcional para determinar el mes actual.
     * @return array<int, array{id_categoria: int, categoria: string, asignado: float, gastado: float}> Resumen de asignación y gasto por categoría.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Calcula el cupo máximo mensual asignado a los rubros del usuario en algún mes desde el mes actual.
     *
     * Consulta las tablas `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param DateTimeImmutable|null $today Fecha de referencia opcional para calcular el mes actual.
     * @return float Monto máximo asignado en un mes vigente o futuro.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Obtiene los meses (YYYY-MM) con movimientos registrados o rubros activos del usuario.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array<int, string> Lista de periodos en formato `YYYY-MM` ordenados descendentemente.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param string $period Periodo mensual en formato `YYYY-MM`.
     * @return array{transacciones: array<int, array<string, mixed>>, totalIngresos: float, totalGastos: float, balance: float} Totales y detalle de transacciones del mes.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param array{desde?: string, hasta?: string, tipo?: string} $filters Criterios opcionales de rango de fechas y tipo de movimiento.
     * @return array<int, array<string, mixed>> Lista de movimientos con nombre de rubro y categoría.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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

    /**
     * Convierte una fecha `YYYY-MM...` en un índice entero de mes absoluto para comparaciones.
     *
     * No realiza consultas a la base de datos.
     *
     * @param string $date Fecha con prefijo `YYYY-MM`.
     * @return int|null Índice numérico del mes o null si el formato no coincide.
     */
    private function monthIndex(string $date): ?int
    {
        if (preg_match('/^(\d{4})-(\d{2})/', $date, $m) !== 1) {
            return null;
        }

        return ((int) $m[1] * 12) + ((int) $m[2] - 1);
    }

    /**
     * Consume conjuntos de resultados adicionales tras ejecutar un procedimiento almacenado y cierra el cursor.
     *
     * No ejecuta consultas SQL nuevas; únicamente libera los cursores de $stmt.
     *
     * @param PDOStatement $stmt Sentencia PDO ejecutada.
     * @return void
     */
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

    /**
     * Devuelve la conexión PDO inyectada o crea una nueva usando la configuración del entorno.
     *
     * No ejecuta consultas SQL sobre tablas ni procedimientos almacenados.
     *
     * @return PDO Instancia activa de conexión PDO.
     * @throws \RuntimeException Si falla la conexión con MySQL mediante PDO.
     */
    private function resolveConnection(): PDO
    {
        if ($this->connection instanceof PDO) {
            return $this->connection;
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

    /**
     * Lee una variable de configuración desde `app_env()` o variables de entorno del sistema.
     *
     * No realiza consultas a la base de datos.
     *
     * @param string $key Nombre de la variable de entorno.
     * @param mixed $default Valor por defecto si la variable no está definida o está vacía.
     * @return mixed Valor resuelto de la variable o $default.
     */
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
