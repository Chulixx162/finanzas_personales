<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;

/**
 * Modelo POO (PDO) para CRUD de rubros, totales de movimientos y consulta de cupo presupuestal.
 */
class RubroModel
{
    private ?PDO $connection;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Lista todos los rubros del usuario con su categoría y totales de ingresos/gastos.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAllByUser(int $userId): array
    {
        $pdo = $this->resolveConnection();
        $sql = "
            SELECT
                r.id_rubro,
                r.nombre AS rubro,
                r.monto_proyectado,
                r.fecha_inicio,
                r.fecha_fin,
                c.id_categoria,
                c.nombre AS categoria,
                COALESCE(SUM(CASE WHEN m.tipo = 'ingreso' THEN m.monto ELSE 0 END), 0) AS total_ingresos,
                COALESCE(SUM(CASE WHEN m.tipo = 'gasto' THEN m.monto ELSE 0 END), 0) AS total_gastos
            FROM rubros r
            INNER JOIN categorias c ON c.id_categoria = r.id_categoria
            LEFT JOIN movimientos m ON m.id_rubro = r.id_rubro
            WHERE c.id_usuario = ?
            GROUP BY
                r.id_rubro,
                r.nombre,
                r.monto_proyectado,
                r.fecha_inicio,
                r.fecha_fin,
                c.id_categoria,
                c.nombre
            ORDER BY c.nombre, r.nombre
        ";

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
     * Obtiene un rubro por su ID verificando pertenencia al usuario.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $userId, int $rubroId): ?array
    {
        $pdo = $this->resolveConnection();
        $sql = '
            SELECT r.id_rubro, r.id_categoria, r.nombre, r.monto_proyectado, r.fecha_inicio, r.fecha_fin
            FROM rubros r
            INNER JOIN categorias c ON r.id_categoria = c.id_categoria
            WHERE r.id_rubro = ? AND c.id_usuario = ?
        ';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$rubroId, $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            return is_array($row) ? $row : null;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return null;
        }
    }

    /**
     * Obtiene las categorías del usuario para poblar selectores.
     *
     * @return array<int, array{id_categoria: int|string, nombre: string}>
     */
    public function getCategoriesForSelect(int $userId): array
    {
        $pdo = $this->resolveConnection();
        $sql = 'SELECT id_categoria, nombre FROM categorias WHERE id_usuario = ? ORDER BY nombre ASC';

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
     * Crea un nuevo rubro validando que la categoría pertenezca al usuario.
     */
    public function create(
        int $userId,
        int $categoryId,
        string $name,
        float $projectedAmount,
        string $startDate,
        string $endDate
    ): bool {
        $pdo = $this->resolveConnection();
        $sql = '
            INSERT INTO rubros (id_categoria, nombre, monto_proyectado, fecha_inicio, fecha_fin)
            SELECT c.id_categoria, ?, ?, ?, ?
            FROM categorias c
            WHERE c.id_categoria = ? AND c.id_usuario = ?
        ';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$name, $projectedAmount, $startDate, $endDate, $categoryId, $userId]);
            $affected = $stmt->rowCount();
            $stmt->closeCursor();

            return $affected === 1;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }

    /**
     * Actualiza un rubro existente perteneciente al usuario.
     */
    public function update(
        int $userId,
        int $rubroId,
        int $categoryId,
        string $name,
        float $projectedAmount,
        string $startDate,
        string $endDate
    ): bool {
        $existing = $this->findById($userId, $rubroId);
        if ($existing === null) {
            return false;
        }

        $pdo = $this->resolveConnection();

        // Verifica también que la nueva categoría pertenezca al usuario.
        $catStmt = $pdo->prepare('SELECT 1 FROM categorias WHERE id_categoria = ? AND id_usuario = ? LIMIT 1');
        $catStmt->execute([$categoryId, $userId]);
        $ownsCategory = $catStmt->fetchColumn();
        $catStmt->closeCursor();

        if ($ownsCategory === false) {
            return false;
        }

        $sql = '
            UPDATE rubros
            SET id_categoria = ?, nombre = ?, monto_proyectado = ?, fecha_inicio = ?, fecha_fin = ?
            WHERE id_rubro = ?
        ';

        try {
            $stmt = $pdo->prepare($sql);
            $ok   = $stmt->execute([$categoryId, $name, $projectedAmount, $startDate, $endDate, $rubroId]);
            $stmt->closeCursor();

            return $ok;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }

    /**
     * Elimina un rubro verificando previamente que no tenga movimientos asociados.
     *
     * @return array{success: bool, message?: string}
     */
    public function delete(int $userId, int $rubroId): array
    {
        $existing = $this->findById($userId, $rubroId);
        if ($existing === null) {
            return ['success' => false, 'message' => 'El rubro no existe o no tienes permisos.'];
        }

        $pdo = $this->resolveConnection();

        try {
            $checkStmt = $pdo->prepare('SELECT COUNT(*) AS total FROM movimientos WHERE id_rubro = ?');
            $checkStmt->execute([$rubroId]);
            $totalMovs = (int) $checkStmt->fetchColumn();
            $checkStmt->closeCursor();

            if ($totalMovs > 0) {
                return [
                    'success' => false,
                    'message' => 'No se puede eliminar un rubro con movimientos asociados.',
                ];
            }

            $delStmt = $pdo->prepare('DELETE FROM rubros WHERE id_rubro = ?');
            $ok      = $delStmt->execute([$rubroId]);
            $delStmt->closeCursor();

            if ($ok) {
                return ['success' => true];
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
        }

        return ['success' => false, 'message' => 'Error al procesar la eliminación en la base de datos.'];
    }

    /**
     * Obtiene el presupuesto mensual del usuario y la lista cruda de sus rubros activos (excluyendo uno opcional).
     *
     * @return array{presupuesto: ?float, rawRubros: array<int, array<string, mixed>>}
     */
    public function getBudgetAndRubrosRaw(int $userId, int $excludeRubroId = 0): array
    {
        $pdo        = $this->resolveConnection();
        $budget     = null;
        $rawRubros  = [];

        try {
            $bStmt = $pdo->prepare('SELECT presupuesto_mensual FROM usuarios WHERE id_usuario = ?');
            $bStmt->execute([$userId]);
            $bRow = $bStmt->fetch(PDO::FETCH_ASSOC);
            $bStmt->closeCursor();

            if (is_array($bRow) && $bRow['presupuesto_mensual'] !== null) {
                $budget = (float) $bRow['presupuesto_mensual'];
            }

            $rStmt = $pdo->prepare('
                SELECT r.monto_proyectado, r.fecha_inicio, r.fecha_fin
                FROM rubros r
                INNER JOIN categorias c ON c.id_categoria = r.id_categoria
                WHERE c.id_usuario = ? AND r.id_rubro <> ?
            ');
            $rStmt->execute([$userId, $excludeRubroId]);
            $rows = $rStmt->fetchAll(PDO::FETCH_ASSOC);
            $rStmt->closeCursor();

            $rawRubros = is_array($rows) ? $rows : [];
        } catch (PDOException $e) {
            error_log($e->getMessage());
        }

        return [
            'presupuesto' => $budget,
            'rawRubros'   => $rawRubros,
        ];
    }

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
