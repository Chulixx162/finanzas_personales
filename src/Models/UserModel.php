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
     * Obtiene datos públicos del usuario por su ID (sin contraseña).
     *
     * Invoca el procedimiento almacenado `sp_obtener_usuario_por_id`.
     *
     * @param int $id Identificador del usuario.
     * @return array<string, mixed>|null Datos públicos del usuario o null si no existe.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function findById(int $id): ?array
    {
        return $this->callSingleRow('CALL sp_obtener_usuario_por_id(?)', [$id], 'consulta del perfil');
    }

    /**
     * Obtiene el usuario con su contraseña cifrada por correo para inicio de sesión.
     *
     * Invoca el procedimiento almacenado `sp_obtener_usuario_por_email`.
     *
     * @param string $email Correo electrónico del usuario.
     * @return array<string, mixed>|null Fila del usuario incluyendo hash de contraseña o null si no existe.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function findByEmail(string $email): ?array
    {
        return $this->callSingleRow('CALL sp_obtener_usuario_por_email(?)', [$email], 'consulta por correo');
    }

    /**
     * Obtiene ID y contraseña cifrada del usuario para validar credenciales.
     *
     * Invoca el procedimiento almacenado `sp_obtener_credenciales_usuario`.
     *
     * @param int $id Identificador del usuario.
     * @return array<string, mixed>|null Fila con ID y hash de contraseña o null si no existe.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function findCredentialsById(int $id): ?array
    {
        return $this->callSingleRow('CALL sp_obtener_credenciales_usuario(?)', [$id], 'consulta de credenciales');
    }

    /**
     * Indica si el correo ya pertenece a otro usuario distinto de `$excludedId`.
     *
     * Invoca el procedimiento almacenado `sp_correo_en_uso`.
     *
     * @param string $email Correo electrónico a verificar.
     * @param int $excludedId Identificador del usuario a excluir en la verificación.
     * @return bool True si el correo está en uso o falla la verificación; false si está disponible.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     *
     * Invoca el procedimiento almacenado `sp_registrar_usuario`.
     *
     * @param string $name Nombre completo del usuario.
     * @param string $email Correo electrónico único del usuario.
     * @param string $plainPassword Contraseña en texto plano a cifrar con BCrypt.
     * @return bool True si el registro se completó con éxito, false en caso de error.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Actualiza nombre, correo y opcionalmente la contraseña del usuario.
     *
     * Invoca el procedimiento almacenado `sp_actualizar_usuario`.
     *
     * @param int $id Identificador del usuario a actualizar.
     * @param string $name Nuevo nombre completo del usuario.
     * @param string $email Nuevo correo electrónico del usuario.
     * @param string $newPassword Nueva contraseña en texto plano (cadena vacía para conservar la actual).
     * @return bool True si la actualización fue exitosa, false en caso de error.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
     * Elimina al usuario y todos sus datos asociados.
     *
     * Invoca el procedimiento almacenado `sp_eliminar_usuario`.
     *
     * @param int $id Identificador del usuario a eliminar.
     * @return bool True si se eliminó exactamente un registro de usuario, false en caso contrario.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
     */
    public function delete(int $id): bool
    {
        $row = $this->callSingleRow('CALL sp_eliminar_usuario(?)', [$id], 'eliminación del usuario');

        return (int) ($row['eliminados'] ?? 0) === 1;
    }

    /**
     * Ejecuta una sentencia `CALL sp_...` que devuelve una única fila y libera los cursores pendientes.
     *
     * Invoca el procedimiento almacenado especificado en `$sql` (`sp_obtener_usuario_por_id`,
     * `sp_obtener_usuario_por_email`, `sp_obtener_credenciales_usuario`, `sp_correo_en_uso` o `sp_eliminar_usuario`).
     *
     * @param string $sql Sentencia SQL `CALL` con marcadores posicionales.
     * @param array<int, mixed> $params Parámetros posicionales a enlazar en la llamada.
     * @param string $context Descripción de la operación para registro de errores en `error_log`.
     * @return array<string, mixed>|null Primera fila obtenida o null si no existe o ocurre un error.
     * @throws \RuntimeException Si falla la conexión con la base de datos.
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
            error_log('UserModel (liberar resultados PDO): ' . $e->getMessage());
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
