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
    private ?PDO $connection;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * El token que llega por URL debe tener exactamente 64 caracteres hexadecimales.
     */
    public function hasValidFormat(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    /**
     * Guarda el hash SHA-256 del token de recuperación con tiempo de expiración.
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
     * Restablece la contraseña si el token es válido y lo invalida.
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
