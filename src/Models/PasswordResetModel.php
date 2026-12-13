<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Modelo POO (PDO) para tokens y restablecimiento de contraseña.
 */
class PasswordResetModel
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
     * Valida que el token recibido por URL tenga exactamente 64 caracteres hexadecimales.
     *
     * No realiza consultas a la base de datos.
     *
     * @param string $token Token en texto plano recibido en la solicitud.
     * @return bool True si cumple el formato hexadecimal de 64 caracteres.
     */
    public function hasValidFormat(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    /**
     * Guarda el hash SHA-256 del token de recuperación con tiempo de expiración.
     *
     * Invoca el procedimiento almacenado `sp_crear_token_recuperacion`.
     *
     * @param int $userId Identificador del usuario solicitante.
     * @param string $tokenHash Hash SHA-256 del token generado.
     * @param int $minutes Minutos de vigencia del token (por defecto 60).
     * @return bool True si el token fue registrado correctamente, false en caso de error.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function createToken(int $userId, string $tokenHash, int $minutes = 60): bool
    {
        $pdo  = $this->resolveConnection();
        $stmt = null;

        try {
            $stmt = $pdo->prepare('CALL sp_crear_token_recuperacion(?, ?, ?)');
            $stmt->execute([$userId, $tokenHash, $minutes]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->clearPendingResults($stmt);

            return (int) ($row['creado'] ?? 0) === 1;
        } catch (PDOException $e) {
            error_log('No se pudo crear el token: ' . $e->getMessage());
            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }
            return false;
        }
    }

    /**
     * Indica si el token existe, no ha sido usado y no ha expirado.
     *
     * Invoca el procedimiento almacenado `sp_validar_token_recuperacion`.
     *
     * @param string $token Token en texto plano (64 caracteres hexadecimales).
     * @return bool True si el token es válido y vigente, false en caso contrario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function isTokenValid(string $token): bool
    {
        if (!$this->hasValidFormat($token)) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $pdo       = $this->resolveConnection();
        $stmt      = null;

        try {
            $stmt = $pdo->prepare('CALL sp_validar_token_recuperacion(?)');
            $stmt->execute([$tokenHash]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->clearPendingResults($stmt);

            return is_array($row);
        } catch (PDOException $e) {
            error_log('No se pudo validar el token: ' . $e->getMessage());
            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }
            return false;
        }
    }

    /**
     * Restablece la contraseña del usuario si el token es válido y lo invalida.
     *
     * Invoca el procedimiento almacenado `sp_restablecer_contrasena`.
     *
     * @param string $token Token en texto plano (64 caracteres hexadecimales).
     * @param string $newPassword Nueva contraseña en texto plano a cifrar con BCrypt.
     * @return bool True si la contraseña se restableció correctamente, false en caso contrario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function resetPasswordWithToken(string $token, string $newPassword): bool
    {
        if (!$this->hasValidFormat($token)) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $hash      = password_hash($newPassword, PASSWORD_BCRYPT);
        $pdo       = $this->resolveConnection();
        $stmt      = null;

        try {
            $stmt = $pdo->prepare('CALL sp_restablecer_contrasena(?, ?)');
            $stmt->execute([$tokenHash, $hash]);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->clearPendingResults($stmt);

            return (int) ($row['restablecido'] ?? 0) === 1;
        } catch (PDOException $e) {
            error_log('No se pudo restablecer la contraseña: ' . $e->getMessage());
            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }
            return false;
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
            error_log('PasswordResetModel (liberar resultados PDO): ' . $e->getMessage());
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
