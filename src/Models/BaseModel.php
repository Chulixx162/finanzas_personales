<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use InvalidArgumentException;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Modelo base abstracto para todos los modelos de acceso a datos con PDO.
 *
 * Centraliza:
 * - Inyección de la conexión PDO / Database por constructor (sin global $conn).
 * - Consultas preparadas seguras (SELECT, INSERT, UPDATE, DELETE).
 * - Ejecución centralizada de procedimientos almacenados (CALL sp_...)
 *   y liberación automática de conjuntos de resultados pendientes.
 * - Manejo de transacciones y registro centralizado de errores en logs.
 */
abstract class BaseModel
{
    protected Database $database;
    protected PDO $connection;
    protected ?string $lastError = null;

    /**
     * Inyecta Database y/o una instancia PDO por constructor (usa la instancia compartida si se omite).
     */
    public function __construct(?Database $database = null, ?PDO $connection = null)
    {
        $this->database   = $database ?? Database::getInstance();
        $this->connection = $connection ?? $this->database->getConnection();
    }

    /**
     * Devuelve el último mensaje de error registrado por este modelo, si existe.
     */
    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Devuelve el gestor de base de datos inyectado.
     */
    protected function getDatabase(): Database
    {
        return $this->database;
    }

    /**
     * Devuelve la conexión PDO activa del modelo.
     */
    protected function getConnection(): PDO
    {
        return $this->connection;
    }

    /**
     * Ejecuta una consulta preparada SELECT y devuelve todas las filas como arreglos asociativos.
     *
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     * @throws PDOException|RuntimeException
     */
    protected function query(string $sql, array $params = []): array
    {
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, $params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            $this->logError('query', $e);
            throw $e;
        } finally {
            $this->closeStatement($stmt);
        }
    }

    /**
     * Ejecuta una consulta preparada SELECT y devuelve únicamente la primera fila o null.
     *
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     * @throws PDOException|RuntimeException
     */
    protected function queryOne(string $sql, array $params = []): ?array
    {
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, $params);
            $row  = $stmt->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            $this->logError('queryOne', $e);
            throw $e;
        } finally {
            $this->closeStatement($stmt);
        }
    }

    /**
     * Ejecuta una consulta preparada SELECT y devuelve el valor de la primera columna de la primera fila.
     *
     * @param array<int|string, mixed> $params
     * @throws PDOException|RuntimeException
     */
    protected function queryScalar(string $sql, array $params = []): mixed
    {
        $row = $this->queryOne($sql, $params);

        if ($row === null || $row === []) {
            return null;
        }

        return reset($row);
    }

    /**
     * Ejecuta una sentencia preparada de escritura (INSERT, UPDATE, DELETE).
     *
     * @param array<int|string, mixed> $params
     * @throws PDOException|RuntimeException
     */
    protected function execute(string $sql, array $params = []): bool
    {
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, $params);

            return true;
        } catch (Throwable $e) {
            $this->logError('execute', $e);
            throw $e;
        } finally {
            $this->closeStatement($stmt);
        }
    }

    /**
     * Ejecuta una sentencia preparada de escritura y devuelve el número de filas afectadas.
     *
     * @param array<int|string, mixed> $params
     * @throws PDOException|RuntimeException
     */
    protected function executeAffected(string $sql, array $params = []): int
    {
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, $params);

            return $stmt->rowCount();
        } catch (Throwable $e) {
            $this->logError('executeAffected', $e);
            throw $e;
        } finally {
            $this->closeStatement($stmt);
        }
    }

    /**
     * Devuelve el último ID autoincremental insertado en la conexión actual.
     */
    protected function lastInsertId(): int
    {
        return (int) $this->connection->lastInsertId();
    }

    /**
     * Ejecuta un procedimiento almacenado (CALL sp_...) y devuelve todas sus filas,
     * liberando automáticamente los conjuntos de resultados pendientes.
     *
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     * @throws InvalidArgumentException|PDOException|RuntimeException
     */
    protected function callProcedure(string $procedureName, array $params = []): array
    {
        $sql  = $this->buildProcedureCallSql($procedureName, count($params));
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, array_values($params));
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            $this->logError('callProcedure:' . $procedureName, $e);
            throw $e;
        } finally {
            $this->clearPendingResults($stmt);
        }
    }

    /**
     * Ejecuta un procedimiento almacenado (CALL sp_...) y devuelve la primera fila o null.
     *
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     * @throws InvalidArgumentException|PDOException|RuntimeException
     */
    protected function callProcedureOne(string $procedureName, array $params = []): ?array
    {
        $rows = $this->callProcedure($procedureName, $params);

        return $rows[0] ?? null;
    }

    /**
     * Ejecuta un procedimiento almacenado (CALL sp_...) sin conjunto de resultados de lectura,
     * liberando automáticamente los conjuntos de resultados pendientes.
     *
     * @param array<int|string, mixed> $params
     * @throws InvalidArgumentException|PDOException|RuntimeException
     */
    protected function callProcedureExecute(string $procedureName, array $params = []): bool
    {
        $sql  = $this->buildProcedureCallSql($procedureName, count($params));
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, array_values($params));

            return true;
        } catch (Throwable $e) {
            $this->logError('callProcedureExecute:' . $procedureName, $e);
            throw $e;
        } finally {
            $this->clearPendingResults($stmt);
        }
    }

    /**
     * Consume y libera todos los conjuntos de resultados pendientes dejados por un CALL,
     * evitando errores de cursores pendientes en consultas posteriores sobre la misma conexión.
     */
    protected function clearPendingResults(?PDOStatement $stmt = null): void
    {
        if (!$stmt instanceof PDOStatement) {
            return;
        }

        try {
            while ($stmt->nextRowset()) {
                // Drenar conjuntos de resultados adicionales del procedimiento almacenado.
            }
        } catch (PDOException $e) {
            // Algunos drivers o sentencias sin múltiples conjuntos lanzan excepción al llamar nextRowset().
        } finally {
            $this->closeStatement($stmt);
        }
    }

    /**
     * Ejecuta un bloque de operaciones dentro de una transacción con commit/rollback automático.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     * @throws Throwable
     */
    protected function transaction(callable $callback): mixed
    {
        $this->connection->beginTransaction();

        try {
            $result = $callback();

            if ($this->connection->inTransaction()) {
                $this->connection->commit();
            }

            return $result;
        } catch (Throwable $e) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            $this->logError('transaction', $e);
            throw $e;
        }
    }

    /**
     * Registra un error del modelo en error_log y en ManejadorErrores (si está disponible).
     */
    protected function logError(string $context, Throwable|string $error): void
    {
        $message = $error instanceof Throwable
            ? sprintf('[%s::%s] (%s) %s', static::class, $context, (string) $error->getCode(), $error->getMessage())
            : sprintf('[%s::%s] %s', static::class, $context, $error);

        $this->lastError = $message;
        error_log($message);

        if ($error instanceof Throwable && class_exists(\ManejadorErrores::class)) {
            \ManejadorErrores::registrarExcepcion($error, 'Error en modelo ' . static::class . '::' . $context);
        }
    }

    /**
     * Prepara, enlaza parámetros con sus tipos PDO y ejecuta una sentencia SQL.
     *
     * @param array<int|string, mixed> $params
     * @throws PDOException|RuntimeException
     */
    private function prepareAndExecute(string $sql, array $params = []): PDOStatement
    {
        $this->lastError = null;
        $stmt = $this->connection->prepare($sql);

        if (!$stmt instanceof PDOStatement) {
            throw new RuntimeException('No se pudo preparar la consulta SQL.');
        }

        try {
            $this->bindValues($stmt, $params);

            if (!$stmt->execute()) {
                $errorInfo = $stmt->errorInfo();
                throw new RuntimeException('Error al ejecutar la consulta preparada: ' . ($errorInfo[2] ?? 'Error desconocido'));
            }

            return $stmt;
        } catch (Throwable $e) {
            $this->closeStatement($stmt);
            throw $e;
        }
    }

    /**
     * Enlaza parámetros posicionales o nombrados preservando tipos nativos en PDO.
     *
     * @param array<int|string, mixed> $params
     */
    private function bindValues(PDOStatement $stmt, array $params): void
    {
        if ($params === []) {
            return;
        }

        $isList = array_is_list($params);

        foreach ($params as $key => $value) {
            $param = $isList ? ((int) $key + 1) : (str_starts_with((string) $key, ':') ? (string) $key : ':' . $key);
            $type  = match (true) {
                is_int($value)  => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default         => PDO::PARAM_STR,
            };

            $stmt->bindValue($param, $value, $type);
        }
    }

    /**
     * Valida el nombre del procedimiento almacenado (sp_...) y construye la sentencia CALL.
     */
    private function buildProcedureCallSql(string $procedureName, int $paramCount): string
    {
        if (!preg_match('/^sp_[a-zA-Z0-9_]+$/', $procedureName)) {
            $this->logError('buildProcedureCallSql', 'Nombre de procedimiento no permitido: ' . $procedureName);
            throw new InvalidArgumentException('Nombre de procedimiento almacenado no válido: ' . $procedureName);
        }

        $placeholders = $paramCount > 0
            ? implode(', ', array_fill(0, $paramCount, '?'))
            : '';

        return sprintf('CALL %s(%s)', $procedureName, $placeholders);
    }

    /**
     * Cierra el cursor de la sentencia preparada evitando excepciones secundarias.
     */
    private function closeStatement(?PDOStatement $stmt): void
    {
        if (!$stmt instanceof PDOStatement) {
            return;
        }

        try {
            $stmt->closeCursor();
        } catch (Throwable $e) {
            // El cursor ya fue cerrado o la conexión no permite cerrarlo.
        }
    }
}
