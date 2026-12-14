<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Modelo POO (PDO) para la gestión del perfil y eliminación de cuenta del usuario.
 */
class ProfileModel extends BaseModel
{
    /**
     * Obtiene los datos públicos del usuario por su ID.
     *
     * Invoca el procedimiento almacenado `sp_obtener_usuario_por_id`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array<string, mixed>|null Datos públicos del usuario o null si no existe.
     * @throws \InvalidArgumentException|\PDOException|\RuntimeException Si falla la invocación al procedimiento almacenado.
     */
    public function findById(int $userId): ?array
    {
        return $this->callProcedureOne('sp_obtener_usuario_por_id', [$userId]);
    }

    /**
     * Obtiene el hash de contraseña actual del usuario.
     *
     * Invoca el procedimiento almacenado `sp_obtener_credenciales_usuario`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array<string, mixed>|null Fila con credenciales del usuario o null si no existe.
     * @throws \InvalidArgumentException|\PDOException|\RuntimeException Si falla la invocación al procedimiento almacenado.
     */
    public function getCredentials(int $userId): ?array
    {
        return $this->callProcedureOne('sp_obtener_credenciales_usuario', [$userId]);
    }

    /**
     * Actualiza nombre, correo y opcionalmente la contraseña del usuario.
     *
     * Invoca el procedimiento almacenado `sp_actualizar_usuario`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param string $nombre Nuevo nombre completo del usuario.
     * @param string $correo Nuevo correo electrónico del usuario.
     * @param string $newPassword Nueva contraseña en texto plano (cadena vacía para mantener la actual).
     * @return bool True si el procedimiento almacenado finalizó correctamente.
     * @throws \InvalidArgumentException|\PDOException|\RuntimeException Si falla la invocación al procedimiento almacenado.
     */
    public function updateProfile(
        int $userId,
        string $nombre,
        string $correo,
        string $newPassword = ''
    ): bool {
        $passwordHash = $newPassword !== ''
            ? password_hash($newPassword, PASSWORD_DEFAULT)
            : null;

        return $this->callProcedureExecute(
            'sp_actualizar_usuario',
            [$userId, $nombre, $correo, $passwordHash]
        );
    }

    /**
     * Elimina al usuario y todos sus datos asociados.
     *
     * Invoca el procedimiento almacenado `sp_eliminar_usuario`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return bool True si se eliminó al menos un registro de usuario.
     * @throws \InvalidArgumentException|\PDOException|\RuntimeException Si falla la invocación al procedimiento almacenado.
     */
    public function deleteAccount(int $userId): bool
    {
        $row = $this->callProcedureOne('sp_eliminar_usuario', [$userId]);

        return $row !== null && (int) ($row['eliminados'] ?? 0) > 0;
    }
}
