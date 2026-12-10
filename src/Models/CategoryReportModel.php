<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Modelo POO (PDO) para consultas de reportes por categoría y exportación de movimientos.
 */
class CategoryReportModel
{
    private const ALLOWED_PROCEDURES = [
        'sp_reporte_por_categoria',
        'sp_reporte_totales_periodo',
    ];

    private ?PDO $connection;

    public function __construct(?PDO $connection = null)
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

            $movements = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            return is_array($movements) ? $movements : [];
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [];
        }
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

        $pdo  = $this->resolveConnection();
        $sql  = "CALL {$procedure}(?, ?, ?)";
        $stmt = null;

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId, $from, $to]);

            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $this->clearPendingResults($stmt);

            return is_array($rows) ? $rows : [];
        } catch (PDOException $e) {
            error_log($procedure . ': ' . $e->getMessage());

            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }

            return null;
        }
    }

    private function clearPendingResults(PDOStatement $stmt): void
    {
        try {
            while ($stmt->nextRowset()) {
                // Consume cualquier conjunto de resultados adicional dejado por CALL.
            }
            $stmt->closeCursor();
        } catch (Throwable $e) {
            error_log('Reportes (liberar resultados PDO): ' . $e->getMessage());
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
