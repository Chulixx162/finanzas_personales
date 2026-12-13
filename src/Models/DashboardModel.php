<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Modelo POO (PDO) para consultas del dashboard y datos de gráficos.
 */
class DashboardModel
{
    /**
     * Lista blanca de procedimientos almacenados permitidos para métricas del dashboard.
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
     * Obtiene datos básicos del usuario para validar la sesión activa.
     *
     * Consulta la tabla `usuarios`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array{id_usuario: int, nombre: string, correo: string, presupuesto_mensual: float}|null Datos básicos del usuario o null si no existe.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function getUserById(int $userId): ?array
    {
        $pdo = $this->resolveConnection();
        $sql = 'SELECT id_usuario, nombre, correo, presupuesto_mensual FROM usuarios WHERE id_usuario = ? LIMIT 1';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!$row) {
                return null;
            }

            return [
                'id_usuario'          => (int) $row['id_usuario'],
                'nombre'              => (string) $row['nombre'],
                'correo'              => (string) $row['correo'],
                'presupuesto_mensual' => (float) ($row['presupuesto_mensual'] ?? 0.0),
            ];
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return null;
        }
    }

    /**
     * Obtiene el resumen de ingresos y gastos del usuario en el rango indicado (fecha final exclusiva).
     *
     * Invoca el procedimiento almacenado `sp_dashboard_resumen`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param string $start Fecha/hora inicial inclusiva (`YYYY-MM-DD` o `YYYY-MM-DD HH:MM:SS`).
     * @param string $end Fecha/hora final exclusiva.
     * @return array{ingresos: float, gastos: float} Totales acumulados de ingresos y gastos.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * @param int $userId Identificador del usuario autenticado.
     * @return float Presupuesto mensual configurado (0.0 si no está definido o falla la consulta).
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function getUserBudget(int $userId): float
    {
        $pdo = $this->resolveConnection();
        $sql = 'SELECT presupuesto_mensual FROM usuarios WHERE id_usuario = ?';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            return (float) ($row['presupuesto_mensual'] ?? 0.0);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return 0.0;
        }
    }

    /**
     * Obtiene los movimientos recientes del usuario en el periodo indicado.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param string $start Fecha/hora inicial inclusiva.
     * @param string $end Fecha/hora final exclusiva.
     * @return array<int, array{0: string, 1: string, 2: string, 3: string, 4: float}> Lista indexada con fecha, descripción, categoría, tipo y monto.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function getRecentMovements(int $userId, string $start, string $end): array
    {
        $pdo = $this->resolveConnection();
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
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId, $start, $end]);

            $rows = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $rows[] = [
                    (string) $row['fecha'],
                    (string) $row['descripcion'],
                    (string) $row['categoria'],
                    (string) $row['tipo'],
                    (float) $row['monto'],
                ];
            }
            $stmt->closeCursor();

            return $rows;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [];
        }
    }

    /**
     * Obtiene los ingresos y gastos agrupados por año y mes para gráficos de balance.
     *
     * Invoca el procedimiento almacenado `sp_dashboard_balance_mensual`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param string $start Fecha/hora inicial del rango.
     * @param string $end Fecha/hora final exclusiva del rango.
     * @return array<int, array<string, mixed>> Filas mensuales devueltas por el procedimiento almacenado.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * @param int $userId Identificador del usuario autenticado.
     * @param string $start Fecha/hora inicial del rango.
     * @param string $end Fecha/hora final exclusiva del rango.
     * @return array<int, array{categoria: string, total: float}> Totales de gasto por categoría.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function getExpensesByCategory(int $userId, string $start, string $end): array
    {
        $rows = $this->executeProcedure('sp_dashboard_gastos_categoria', $userId, $start, $end) ?? [];

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'categoria' => (string) $row['categoria'],
                'total'     => (float) $row['total'],
            ];
        }

        return $result;
    }

    /**
     * Obtiene el presupuesto proyectado frente al gasto real por categoría.
     *
     * Invoca el procedimiento almacenado `sp_dashboard_presupuesto_categoria`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param string $start Fecha/hora inicial del rango.
     * @param string $end Fecha/hora final exclusiva del rango.
     * @return array<int, array{categoria: string, presupuestado: float, gastado: float}> Comparativo de presupuesto vs. gasto real por categoría.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function getBudgetByCategory(int $userId, string $start, string $end): array
    {
        $rows = $this->executeProcedure('sp_dashboard_presupuesto_categoria', $userId, $start, $end) ?? [];

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'categoria'     => (string) $row['categoria'],
                'presupuestado' => (float) $row['presupuestado'],
                'gastado'       => (float) $row['gastado'],
            ];
        }

        return $result;
    }

    /**
     * Obtiene todos los movimientos del usuario para filtros en tabla del dashboard.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array<int, array{fecha_iso: string, fecha: string, descripcion: string, categoria: string, rubro: string, tipo: string, monto: float}> Listado completo de movimientos del usuario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function getAllMovements(int $userId): array
    {
        $pdo = $this->resolveConnection();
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
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);

            $movements = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $movements[] = [
                    'fecha_iso'   => (string) $row['fecha_iso'],
                    'fecha'       => (string) $row['fecha'],
                    'descripcion' => (string) $row['descripcion'],
                    'categoria'   => (string) $row['categoria'],
                    'rubro'       => (string) $row['rubro'],
                    'tipo'        => (string) $row['tipo'],
                    'monto'       => (float) $row['monto'],
                ];
            }
            $stmt->closeCursor();

            return $movements;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [];
        }
    }

    /**
     * Ejecuta uno de los procedimientos almacenados permitidos para el dashboard
     * (`sp_dashboard_resumen`, `sp_dashboard_balance_mensual`, `sp_dashboard_gastos_categoria`
     * o `sp_dashboard_presupuesto_categoria`).
     *
     * @param string $procedure Nombre del procedimiento almacenado (validado contra `self::ALLOWED_PROCEDURES`).
     * @param int $userId Identificador del usuario autenticado.
     * @param string $start Fecha/hora inicial del rango.
     * @param string $end Fecha/hora final exclusiva del rango.
     * @return array<int, array<string, mixed>>|null Filas obtenidas o null si el procedimiento no está permitido o falla.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    private function executeProcedure(string $procedure, int $userId, string $start, string $end): ?array
    {
        if (!in_array($procedure, self::ALLOWED_PROCEDURES, true)) {
            error_log('Procedimiento no permitido en dashboard: ' . $procedure);
            return null;
        }

        $pdo  = $this->resolveConnection();
        $sql  = "CALL {$procedure}(?, ?, ?)";
        $stmt = null;

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId, $start, $end]);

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
            error_log('Dashboard (liberar resultados PDO): ' . $e->getMessage());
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
