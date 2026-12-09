<?php

declare(strict_types=1);

namespace App\Core;

use Dotenv\Dotenv;
use mysqli;
use mysqli_sql_exception;
use RuntimeException;

/**
 * Encapsula la conexión orientada a objetos (mysqli) a MySQL usando variables de .env.
 *
 * Reemplaza el uso de la variable global $conn permitiendo inyección de dependencias
 * por constructor o acceso compartido mediante getInstance().
 */
class Database
{
    private static ?self $instance = null;
    private static bool $envLoaded = false;

    private ?mysqli $connection = null;
    private string $host;
    private int $port;
    private string $user;
    private string $password;
    private string $database;
    private string $charset;

    /**
     * Crea una configuración de conexión tomando los valores de .env si no se indican.
     */
    public function __construct(
        ?string $host = null,
        ?string $user = null,
        ?string $password = null,
        ?string $database = null,
        ?int $port = null,
        string $charset = 'utf8mb4'
    ) {
        self::ensureEnvLoaded();

        $this->host     = $host ?? (string) self::envValue('DB_HOST', '127.0.0.1');
        $this->port     = $port ?? (int) self::envValue('DB_PORT', 3306);
        $this->user     = $user ?? (string) self::envValue('DB_USER', 'root');
        $this->password = $password ?? (string) self::envValue('DB_PASS', '', true);
        $this->database = $database ?? (string) self::envValue('DB_NAME', 'finanzas_personales');
        $this->charset  = $charset !== '' ? $charset : 'utf8mb4';
    }

    /**
     * Devuelve la instancia compartida de Database para evitar abrir múltiples conexiones por petición.
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Cierra y reinicia la instancia compartida (útil en pruebas o cambio de configuración).
     */
    public static function resetInstance(): void
    {
        if (self::$instance !== null) {
            self::$instance->close();
            self::$instance = null;
        }
    }

    /**
     * Obtiene la conexión mysqli activa (la abre de forma diferida si aún no está conectada).
     *
     * @throws RuntimeException Si falla la conexión o la configuración de utf8mb4.
     */
    public function getConnection(): mysqli
    {
        if ($this->connection instanceof mysqli) {
            return $this->connection;
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        try {
            $connection = new mysqli(
                $this->host,
                $this->user,
                $this->password,
                $this->database,
                $this->port
            );

            $connection->set_charset($this->charset);
            $this->connection = $connection;

            return $this->connection;
        } catch (mysqli_sql_exception $e) {
            $this->logConnectionError($e);
            throw new RuntimeException('Error al conectar con la base de datos.', (int) $e->getCode(), $e);
        }
    }

    /**
     * Indica si la conexión mysqli ya está abierta.
     */
    public function isConnected(): bool
    {
        return $this->connection instanceof mysqli;
    }

    /**
     * Devuelve el conjunto de caracteres configurado (por defecto utf8mb4).
     */
    public function getCharset(): string
    {
        return $this->charset;
    }

    /**
     * Inicia una transacción SQL en la conexión activa.
     */
    public function beginTransaction(): void
    {
        $this->getConnection()->begin_transaction();
    }

    /**
     * Confirma la transacción SQL activa.
     */
    public function commit(): void
    {
        $this->getConnection()->commit();
    }

    /**
     * Revierte la transacción SQL activa.
     */
    public function rollback(): void
    {
        if ($this->connection instanceof mysqli) {
            $this->connection->rollback();
        }
    }

    /**
     * Cierra la conexión activa si se encuentra abierta.
     */
    public function close(): void
    {
        if ($this->connection instanceof mysqli) {
            try {
                $this->connection->close();
            } catch (mysqli_sql_exception $e) {
                error_log('[Database::close] ' . $e->getMessage());
            }

            $this->connection = null;
        }
    }

    /**
     * Carga el archivo .env del proyecto una sola vez cuando aún no está cargado.
     */
    private static function ensureEnvLoaded(): void
    {
        if (self::$envLoaded) {
            return;
        }

        self::$envLoaded = true;

        if (class_exists(Dotenv::class)) {
            Dotenv::createImmutable(App::basePath())->safeLoad();
        }
    }

    /**
     * Lee una variable de entorno respetando prioridad: proceso (Docker) > .env > valor por defecto.
     */
    private static function envValue(string $key, mixed $default = null, bool $allowEmpty = false): mixed
    {
        $value = getenv($key);

        if ($value === false) {
            $value = App::env($key);
        }

        if ($value === null || $value === false) {
            return $default;
        }

        if (!$allowEmpty && $value === '') {
            return $default;
        }

        return $value;
    }

    /**
     * Registra fallos de conexión en el log sin exponer credenciales al usuario final.
     */
    private function logConnectionError(mysqli_sql_exception $e): void
    {
        error_log('[Database::getConnection] Error de conexión MySQL (' . $e->getCode() . '): ' . $e->getMessage());

        if (class_exists(\ManejadorErrores::class)) {
            \ManejadorErrores::registrarExcepcion($e, 'Error de conexión a MySQL');
        }
    }
}
