<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use InvalidArgumentException;
use mysqli;
use mysqli_result;
use mysqli_sql_exception;
use mysqli_stmt;
use RuntimeException;
use Throwable;

/**
 * Modelo base abstracto para todos los modelos de acceso a datos.
 *
 * Centraliza:
 * - Inyección de la conexión MySQL por constructor (sin global $conn).
 * - Consultas preparadas seguras (SELECT, INSERT, UPDATE, DELETE).
 * - Ejecución centralizada de procedimientos almacenados (CALL sp_...)
 *   y liberación automática de resultados pendientes.
 * - Manejo y registro centralizado de errores en logs.
 */
abstract class BaseModel
{
    protected Database $database;
    protected mysqli $connection;
    protected ?string $lastError = null;

    /**
     * Inyecta la instancia de Database por constructor (usa la instancia compartida si se omite).
     */
    public function __construct(?Database $database = null)
    {
        $this->database   = $database ?? Database::getInstance();
        $this->connection = $this->database->getConnection();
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
     * Devuelve la conexión mysqli activa del modelo.
     */
    protected function getConnection(): mysqli
    {
        return $this->connection;
    }

    /**
     * Ejecuta una consulta preparada SELECT y devuelve todas las filas como arreglos asociativos.
     *
     * @param array<int, mixed> $params
     * @return array<int, array<string, mixed>>
     * @throws mysqli_sql_exception|RuntimeException
     */
    protected function query(string $sql, array $params = [], string $types = ''): array
    {
        $stmt = null;

        try {
            $stmt   = $this->prepareAndExecute($sql, $params, $types);
            $result = $stmt->get_result();

            if (!$result instanceof mysqli_result) {
                return [];
            }

            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $result->free();

            return $rows;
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
     * @param array<int, mixed> $params
     * @return array<string, mixed>|null
     * @throws mysqli_sql_exception|RuntimeException
     */
    protected function queryOne(string $sql, array $params = [], string $types = ''): ?array
    {
        $rows = $this->query($sql, $params, $types);

        return $rows[0] ?? null;
    }

    /**
     * Ejecuta una consulta preparada SELECT y devuelve el valor de la primera columna de la primera fila.
     *
     * @param array<int, mixed> $params
     * @throws mysqli_sql_exception|RuntimeException
     */
    protected function queryScalar(string $sql, array $params = [], string $types = ''): mixed
    {
        $row = $this->queryOne($sql, $params, $types);

        if ($row === null || $row === []) {
            return null;
        }

        return reset($row);
    }

    /**
     * Ejecuta una sentencia preparada de escritura (INSERT, UPDATE, DELETE).
     *
     * @param array<int, mixed> $params
     * @throws mysqli_sql_exception|RuntimeException
     */
    protected function execute(string $sql, array $params = [], string $types = ''): bool
    {
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, $params, $types);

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
     * @param array<int, mixed> $params
     * @throws mysqli_sql_exception|RuntimeException
     */
    protected function executeAffected(string $sql, array $params = [], string $types = ''): int
    {
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, $params, $types);

            return (int) $stmt->affected_rows;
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
        return (int) $this->connection->insert_id;
    }

    /**
     * Ejecuta un procedimiento almacenado (CALL sp_...) y devuelve todas sus filas,
     * liberando automáticamente los resultados pendientes en la conexión.
     *
     * @param array<int, mixed> $params
     * @return array<int, array<string, mixed>>
     * @throws InvalidArgumentException|mysqli_sql_exception|RuntimeException
     */
    protected function callProcedure(string $procedureName, array $params = [], string $types = ''): array
    {
        $sql  = $this->buildProcedureCallSql($procedureName, count($params));
        $stmt = null;

        try {
            $stmt   = $this->prepareAndExecute($sql, $params, $types);
            $result = $stmt->get_result();

            if (!$result instanceof mysqli_result) {
                return [];
            }

            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $result->free();

            return $rows;
        } catch (Throwable $e) {
            $this->logError('callProcedure:' . $procedureName, $e);
            throw $e;
        } finally {
            $this->closeStatement($stmt);
            $this->clearPendingResults();
        }
    }

    /**
     * Ejecuta un procedimiento almacenado (CALL sp_...) y devuelve la primera fila o null.
     *
     * @param array<int, mixed> $params
     * @return array<string, mixed>|null
     * @throws InvalidArgumentException|mysqli_sql_exception|RuntimeException
     */
    protected function callProcedureOne(string $procedureName, array $params = [], string $types = ''): ?array
    {
        $rows = $this->callProcedure($procedureName, $params, $types);

        return $rows[0] ?? null;
    }

    /**
     * Ejecuta un procedimiento almacenado (CALL sp_...) sin conjunto de resultados de lectura,
     * liberando automáticamente los resultados pendientes en la conexión.
     *
     * @param array<int, mixed> $params
     * @throws InvalidArgumentException|mysqli_sql_exception|RuntimeException
     */
    protected function callProcedureExecute(string $procedureName, array $params = [], string $types = ''): bool
    {
        $sql  = $this->buildProcedureCallSql($procedureName, count($params));
        $stmt = null;

        try {
            $stmt = $this->prepareAndExecute($sql, $params, $types);

            return true;
        } catch (Throwable $e) {
            $this->logError('callProcedureExecute:' . $procedureName, $e);
            throw $e;
        } finally {
            $this->closeStatement($stmt);
            $this->clearPendingResults();
        }
    }

    /**
     * Consume y libera todos los conjuntos de resultados pendientes dejados por un CALL,
     * evitando el error "Commands out of sync" en consultas posteriores sobre la misma conexión.
     */
    protected function clearPendingResults(): void
    {
        try {
            while ($this->connection->more_results() && $this->connection->next_result()) {
                $extraResult = $this->connection->store_result();

                if ($extraResult instanceof mysqli_result) {
                    $extraResult->free();
                }
            }
        } catch (mysqli_sql_exception $e) {
            $this->logError('clearPendingResults', $e);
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
        $this->database->beginTransaction();

        try {
            $result = $callback();
            $this->database->commit();

            return $result;
        } catch (Throwable $e) {
            $this->database->rollback();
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
     * Prepara, enlaza parámetros y ejecuta una sentencia SQL.
     *
     * @param array<int, mixed> $params
     * @throws mysqli_sql_exception|RuntimeException
     */
    private function prepareAndExecute(string $sql, array $params = [], string $types = ''): mysqli_stmt
    {
        $this->lastError = null;
        $stmt = $this->connection->prepare($sql);

        if (!$stmt instanceof mysqli_stmt) {
            throw new RuntimeException('No se pudo preparar la consulta SQL: ' . $this->connection->error);
        }

        try {
            if ($params !== []) {
                $values     = array_map(static fn (mixed $v): mixed => is_bool($v) ? (int) $v : $v, array_values($params));
                $paramTypes = $types !== '' ? $types : $this->inferParamTypes($values);

                if (strlen($paramTypes) !== count($values)) {
                    throw new InvalidArgumentException(
                        'La cantidad de tipos no coincide con la cantidad de parámetros enviados.'
                    );
                }

                $stmt->bind_param($paramTypes, ...$values);
            }

            if (!$stmt->execute()) {
                $error = $stmt->error ?: $this->connection->error;
                throw new RuntimeException('Error al ejecutar la consulta preparada: ' . $error);
            }

            return $stmt;
        } catch (Throwable $e) {
            $this->closeStatement($stmt);
            throw $e;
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
     * Infiere la cadena de tipos de mysqli::bind_param a partir de los valores.
     *
     * @param array<int, mixed> $values
     */
    private function inferParamTypes(array $values): string
    {
        $types = '';

        foreach ($values as $value) {
            if (is_int($value) || is_bool($value)) {
                $types .= 'i';
            } elseif (is_float($value)) {
                $types .= 'd';
            } else {
                $types .= 's';
            }
        }

        return $types;
    }

    /**
     * Cierra de forma segura una sentencia preparada evitando excepciones secundarias.
     */
    private function closeStatement(?mysqli_stmt $stmt): void
    {
        if (!$stmt instanceof mysqli_stmt) {
            return;
        }

        try {
            $stmt->close();
        } catch (Throwable $e) {
            // La sentencia ya fue cerrada o la conexión no permite cerrarla.
        }
    }
}
