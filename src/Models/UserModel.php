<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para autenticación, registro y gestión integral de usuarios.
 *
 * Opera sobre la tabla `usuarios` (y datos relacionados en cascada) invocando los procedimientos
 * almacenados `sp_obtener_usuario_por_id`, `sp_obtener_usuario_por_email`,
 * `sp_obtener_credenciales_usuario`, `sp_correo_en_uso`, `sp_registrar_usuario`,
 * `sp_actualizar_usuario` y `sp_eliminar_usuario`.
 */
class UserModel extends BaseModel
{
    /**
     * Obtiene los datos públicos del usuario por su ID (sin contraseña).
     *
     * Invoca el procedimiento almacenado `sp_obtener_usuario_por_id`.
     *
     * @param int $id Identificador único del usuario.
     * @return array<string, mixed>|null Datos del usuario o null si no existe o falla la consulta.
     */
    public function findById(int $id): ?array
    {
        return $this->safeCallProcedureOne('sp_obtener_usuario_por_id', [$id]);
    }

    /**
     * Obtiene el usuario con su contraseña cifrada por correo electrónico para inicio de sesión.
     *
     * Invoca el procedimiento almacenado `sp_obtener_usuario_por_email`.
     *
     * @param string $email Correo electrónico del usuario.
     * @return array<string, mixed>|null Datos del usuario incluyendo su hash de contraseña o null si no existe o falla.
     */
    public function findByEmail(string $email): ?array
    {
        return $this->safeCallProcedureOne('sp_obtener_usuario_por_email', [$email]);
    }

    /**
     * Obtiene el ID y la contraseña cifrada del usuario para validar sus credenciales actuales.
     *
     * Invoca el procedimiento almacenado `sp_obtener_credenciales_usuario`.
     *
     * @param int $id Identificador único del usuario.
     * @return array<string, mixed>|null Credenciales del usuario o null si no existe o falla.
     */
    public function findCredentialsById(int $id): ?array
    {
        return $this->safeCallProcedureOne('sp_obtener_credenciales_usuario', [$id]);
    }

    /**
     * Indica si el correo electrónico ya pertenece a otro usuario distinto de `$excludedId`.
     *
     * Invoca el procedimiento almacenado `sp_correo_en_uso`. Por seguridad, ante fallo retorna `true`.
     *
     * @param string $email Correo electrónico a verificar.
     * @param int $excludedId ID del usuario que se excluye de la comprobación (0 para registros nuevos).
     * @return bool True si el correo está en uso o ocurre un error; false si está disponible.
     */
    public function isEmailInUse(string $email, int $excludedId): bool
    {
        $row = $this->safeCallProcedureOne('sp_correo_en_uso', [$email, $excludedId]);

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
     * @param string $name Nombre del nuevo usuario.
     * @param string $email Correo electrónico del nuevo usuario.
     * @param string $plainPassword Contraseña en texto plano a cifrar.
     * @return bool True si el registro se completó correctamente; false en caso de error.
     */
    public function create(string $name, string $email, string $plainPassword): bool
    {
        $hash = password_hash($plainPassword, PASSWORD_BCRYPT);

        try {
            return $this->callProcedureExecute('sp_registrar_usuario', [$name, $email, $hash]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Actualiza nombre, correo y opcionalmente la contraseña del usuario.
     *
     * Si `$newPassword` no está vacío la cifra con BCrypt; invoca `sp_actualizar_usuario`.
     *
     * @param int $id Identificador del usuario a actualizar.
     * @param string $name Nuevo nombre del usuario.
     * @param string $email Nuevo correo electrónico del usuario.
     * @param string $newPassword Nueva contraseña en texto plano (vacía para conservar la actual).
     * @return bool True si la actualización se ejecutó correctamente; false en caso de error.
     */
    public function update(int $id, string $name, string $email, string $newPassword = ''): bool
    {
        $hash = $newPassword !== ''
            ? password_hash($newPassword, PASSWORD_BCRYPT)
            : null;

        try {
            return $this->callProcedureExecute('sp_actualizar_usuario', [$id, $name, $email, $hash]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Elimina al usuario y todos sus datos asociados.
     *
     * Invoca el procedimiento almacenado `sp_eliminar_usuario`.
     *
     * @param int $id Identificador del usuario a eliminar.
     * @return bool True si se eliminó exactamente un usuario; false en caso contrario o error.
     */
    public function delete(int $id): bool
    {
        $row = $this->safeCallProcedureOne('sp_eliminar_usuario', [$id]);

        return (int) ($row['eliminados'] ?? 0) === 1;
    }

    /**
     * Ejecuta un procedimiento almacenado que devuelve una fila y retorna null si ocurre un error.
     *
     * @param string $procedureName Nombre del procedimiento almacenado (`sp_*`) a ejecutar.
     * @param array<int, mixed> $params Parámetros posicionales del procedimiento.
     * @return array<string, mixed>|null Primera fila devuelta o null si no hay resultados o ocurre una excepción.
     */
    private function safeCallProcedureOne(string $procedureName, array $params): ?array
    {
        try {
            return $this->callProcedureOne($procedureName, $params);
        } catch (Throwable $e) {
            return null;
        }
    }
}
