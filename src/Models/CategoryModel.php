<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Modelo POO (PDO) para CRUD y validaciones de categorías por usuario.
 */
class CategoryModel
{
    private ?PDO $connection;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Lista todas las categorías del usuario ordenadas de la más reciente a la más antigua.
     *
     * @return array<int, array{id: int, nombre: string, descripcion: string}>
     */
    public function findAllByUser(int $userId): array
    {
        $pdo = $this->resolveConnection();
        $sql = 'SELECT id_categoria AS id, nombre, descripcion FROM categorias WHERE id_usuario = ? ORDER BY id_categoria DESC';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$userId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            return array_map(static fn(array $row): array => [
                'id'          => (int) $row['id'],
                'nombre'      => (string) $row['nombre'],
                'descripcion' => (string) ($row['descripcion'] ?? ''),
            ], is_array($rows) ? $rows : []);
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return [];
        }
    }

    /**
     * Obtiene una categoría específica verificando que pertenezca al usuario.
     *
     * @return array{id: int, nombre: string, descripcion: string}|null
     */
    public function findById(int $userId, int $categoryId): ?array
    {
        $pdo = $this->resolveConnection();
        $sql = 'SELECT id_categoria AS id, nombre, descripcion FROM categorias WHERE id_categoria = ? AND id_usuario = ?';

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$categoryId, $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();

            if (!is_array($row)) {
                return null;
            }

            return [
                'id'          => (int) $row['id'],
                'nombre'      => (string) $row['nombre'],
                'descripcion' => (string) ($row['descripcion'] ?? ''),
            ];
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return null;
        }
    }

    /**
     * Crea una nueva categoría para el usuario.
     */
    public function create(int $userId, string $name, string $description): bool
    {
        $pdo = $this->resolveConnection();
        $sql = 'INSERT INTO categorias (id_usuario, nombre, descripcion) VALUES (?, ?, ?)';

        try {
            $stmt = $pdo->prepare($sql);
            $ok   = $stmt->execute([$userId, $name, $description]);
            $stmt->closeCursor();

            return $ok;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }

    /**
     * Actualiza el nombre y descripción de una categoría perteneciente al usuario.
     */
    public function update(int $userId, int $categoryId, string $name, string $description): bool
    {
        $pdo = $this->resolveConnection();
        $sql = 'UPDATE categorias SET nombre = ?, descripcion = ? WHERE id_categoria = ? AND id_usuario = ?';

        try {
            $stmt = $pdo->prepare($sql);
            $ok   = $stmt->execute([$name, $description, $categoryId, $userId]);
            $stmt->closeCursor();

            return $ok;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }

    /**
     * Elimina una categoría perteneciente al usuario.
     */
    public function delete(int $userId, int $categoryId): bool
    {
        $pdo = $this->resolveConnection();
        $sql = 'DELETE FROM categorias WHERE id_categoria = ? AND id_usuario = ?';

        try {
            $stmt = $pdo->prepare($sql);
            $ok   = $stmt->execute([$categoryId, $userId]);
            $stmt->closeCursor();

            return $ok;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            return false;
        }
    }

    /**
     * Indica si el usuario ya tiene otra categoría con ese nombre.
     */
    public function nameExists(int $userId, string $name, int $excludeId = 0): bool
    {
        $pdo  = $this->resolveConnection();
        $stmt = null;

        try {
            $stmt = $pdo->prepare('CALL sp_categoria_nombre_existe(?, ?, ?)');
            $stmt->execute([$userId, $name, $excludeId]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->clearPendingResults($stmt);

            return ((int) ($row['total'] ?? 0)) > 0;
        } catch (PDOException $e) {
            error_log($e->getMessage());
            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }
            return false;
        }
    }

    /**
     * Cuenta cuántos rubros y movimientos dependen de la categoría.
     *
     * @return array{rubros: int, movimientos: int}
     */
    public function countRelations(int $userId, int $categoryId): array
    {
        $relations = ['rubros' => 0, 'movimientos' => 0];
        $pdo       = $this->resolveConnection();
        $stmt      = null;

        try {
            $stmt = $pdo->prepare('CALL sp_contar_relaciones_categoria(?, ?)');
            $stmt->execute([$userId, $categoryId]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->clearPendingResults($stmt);

            if (is_array($row)) {
                $relations['rubros']      = (int) ($row['rubros'] ?? 0);
                $relations['movimientos'] = (int) ($row['movimientos'] ?? 0);
            }
        } catch (PDOException $e) {
            error_log($e->getMessage());
            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }
        }

        return $relations;
    }

    private function clearPendingResults(PDOStatement $stmt): void
    {
        try {
            while ($stmt->nextRowset()) {
                // Consume cualquier conjunto de resultados adicional dejado por CALL.
            }
            $stmt->closeCursor();
        } catch (Throwable $e) {
            error_log('CategoryModel (liberar resultados PDO): ' . $e->getMessage());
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
