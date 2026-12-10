<?php

declare(strict_types=1);

namespace App\Core;

use Dotenv\Dotenv;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Encapsula la conexión orientada a objetos (PDO) a MySQL usando variables de .env.
 *
 * Permite inyección de dependencias por constructor o acceso compartido mediante getInstance().
 */
class Database
{
    private static ?self $instance = null;
    private static bool $envLoaded = false;

    private ?PDO $connection = null;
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
     * Obtiene la conexión PDO activa (la abre de forma diferida si aún no está conectada).
     *
     * @throws RuntimeException Si falla la conexión o la configuración de PDO.
     */
    public function getConnection(): PDO
    {
        if ($this->connection instanceof PDO) {
            return $this->connection;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $this->host,
            $this->port,
            $this->database,
            $this->charset
        );

        try {
            $this->connection = new PDO(
                $dsn,
                $this->user,
                $this->password,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );

            return $this->connection;
        } catch (PDOException $e) {
            $this->logConnectionError($e);
            throw new RuntimeException('Error al conectar con la base de datos.', (int) $e->getCode(), $e);
        }
    }

    /**
     * Indica si la conexión PDO ya está abierta.
     */
    public function isConnected(): bool
    {
        return $this->connection instanceof PDO;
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
        $this->getConnection()->beginTransaction();
    }

    /**
     * Confirma la transacción SQL activa.
     */
    public function commit(): void
    {
        if ($this->connection instanceof PDO && $this->connection->inTransaction()) {
            $this->connection->commit();
        }
    }

    /**
     * Revierte la transacción SQL activa.
     */
    public function rollback(): void
    {
        if ($this->connection instanceof PDO && $this->connection->inTransaction()) {
            $this->connection->rollBack();
        }
    }

    /**
     * Cierra la conexión PDO activa liberando la referencia.
     */
    public function close(): void
    {
        $this->connection = null;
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
    private function logConnectionError(PDOException $e): void
    {
        error_log('[Database::getConnection] Error de conexión MySQL (' . (string) $e->getCode() . '): ' . $e->getMessage());

        if (class_exists(\ManejadorErrores::class)) {
            \ManejadorErrores::registrarExcepcion($e, 'Error de conexión a MySQL');
        }
    }
}
