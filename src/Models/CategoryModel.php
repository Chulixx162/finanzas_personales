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
     * Lista todas las categorías del usuario ordenadas de la más reciente a la más antigua.
     *
     * Consulta la tabla `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array<int, array{id: int, nombre: string, descripcion: string}> Listado de categorías del usuario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Consulta la tabla `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param int $categoryId Identificador de la categoría a buscar.
     * @return array{id: int, nombre: string, descripcion: string}|null Datos de la categoría o null si no existe.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     *
     * Inserta un registro en la tabla `categorias`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @param string $name Nombre de la categoría.
     * @param string $description Descripción de la categoría.
     * @return bool True si la inserción fue exitosa, false en caso contrario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     *
     * Modifica la tabla `categorias`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @param int $categoryId Identificador de la categoría a actualizar.
     * @param string $name Nuevo nombre de la categoría.
     * @param string $description Nueva descripción de la categoría.
     * @return bool True si la actualización fue exitosa, false en caso contrario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     *
     * Elimina registros en la tabla `categorias`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @param int $categoryId Identificador de la categoría a eliminar.
     * @return bool True si la eliminación fue exitosa, false en caso contrario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Indica si el usuario ya tiene otra categoría con el mismo nombre.
     *
     * Invoca el procedimiento almacenado `sp_categoria_nombre_existe`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param string $name Nombre de categoría a verificar.
     * @param int $excludeId ID de categoría a excluir en la validación (útil al editar).
     * @return bool True si ya existe otra categoría con ese nombre, false en caso contrario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Invoca el procedimiento almacenado `sp_contar_relaciones_categoria`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param int $categoryId Identificador de la categoría a evaluar.
     * @return array{rubros: int, movimientos: int} Conteo de rubros y movimientos asociados.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
            error_log('CategoryModel (liberar resultados PDO): ' . $e->getMessage());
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
