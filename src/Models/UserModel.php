<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Modelo POO (PDO) para autenticación, registro y gestión de usuarios.
 */
class UserModel
{
    private ?PDO $connection;

    public function __construct(?PDO $connection = null)
    {
        $this->connection = $connection;
    }

    /**
     * Obtiene datos públicos del usuario por su ID (sin contraseña).
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->callSingleRow('CALL sp_obtener_usuario_por_id(?)', [$id], 'consulta del perfil');
    }

    /**
     * Obtiene usuario con su contraseña cifrada por correo para inicio de sesión.
     *
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        return $this->callSingleRow('CALL sp_obtener_usuario_por_email(?)', [$email], 'consulta por correo');
    }

    /**
     * Obtiene ID y contraseña cifrada del usuario para validar credenciales.
     *
     * @return array<string, mixed>|null
     */
    public function findCredentialsById(int $id): ?array
    {
        return $this->callSingleRow('CALL sp_obtener_credenciales_usuario(?)', [$id], 'consulta de credenciales');
    }

    /**
     * Indica si el correo ya pertenece a otro usuario distinto de $excludedId.
     */
    public function isEmailInUse(string $email, int $excludedId): bool
    {
        $row = $this->callSingleRow('CALL sp_correo_en_uso(?, ?)', [$email, $excludedId], 'verificación de correo');

        if ($row === null) {
            return true;
        }

        return (bool) ($row['en_uso'] ?? 1);
    }

    /**
     * Registra un usuario nuevo cifrando su contraseña con BCrypt.
     */
    public function create(string $name, string $email, string $plainPassword): bool
    {
        $hash = password_hash($plainPassword, PASSWORD_BCRYPT);
        $pdo  = $this->resolveConnection();
        $stmt = null;

        try {
            $stmt = $pdo->prepare('CALL sp_registrar_usuario(?, ?, ?)');
            $ok   = $stmt->execute([$name, $email, $hash]);
            $this->clearPendingResults($stmt);

            return $ok;
        } catch (PDOException $e) {
            error_log('No se pudo registrar el usuario: ' . $e->getMessage());
            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }
            return false;
        }
    }

    /**
     * Actualiza nombre, correo y opcionalmente contraseña.
     */
    public function update(int $id, string $name, string $email, string $newPassword = ''): bool
    {
        $hash = $newPassword !== ''
            ? password_hash($newPassword, PASSWORD_BCRYPT)
            : null;

        $pdo  = $this->resolveConnection();
        $stmt = null;

        try {
            $stmt = $pdo->prepare('CALL sp_actualizar_usuario(?, ?, ?, ?)');
            $ok   = $stmt->execute([$id, $name, $email, $hash]);
            $this->clearPendingResults($stmt);

            return $ok;
        } catch (PDOException $e) {
            error_log('No se pudo actualizar el usuario: ' . $e->getMessage());
            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }
            return false;
        }
    }

    /**
     * Elimina al usuario y todos sus datos.
     */
    public function delete(int $id): bool
    {
        $row = $this->callSingleRow('CALL sp_eliminar_usuario(?)', [$id], 'eliminación del usuario');

        return (int) ($row['eliminados'] ?? 0) === 1;
    }

    /**
     * @param array<int, mixed> $params
     * @return array<string, mixed>|null
     */
    private function callSingleRow(string $sql, array $params, string $context): ?array
    {
        $pdo  = $this->resolveConnection();
        $stmt = null;

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->clearPendingResults($stmt);

            return is_array($row) ? $row : null;
        } catch (PDOException $e) {
            error_log("Error en {$context}: " . $e->getMessage());
            if ($stmt instanceof PDOStatement) {
                $this->clearPendingResults($stmt);
            }
            return null;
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
            error_log('UserModel (liberar resultados PDO): ' . $e->getMessage());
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
