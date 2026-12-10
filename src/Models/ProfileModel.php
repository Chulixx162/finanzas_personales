<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Modelo POO (PDO) para la gestión del perfil y eliminación de cuenta del usuario.
 */
class ProfileModel extends BaseModel
{
    /**
     * Obtiene los datos públicos del usuario por su ID mediante sp_obtener_usuario_por_id.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $userId): ?array
    {
        return $this->callProcedureOne('sp_obtener_usuario_por_id', [$userId]);
    }

    /**
     * Obtiene el hash de contraseña actual del usuario mediante sp_obtener_credenciales_usuario.
     *
     * @return array<string, mixed>|null
     */
    public function getCredentials(int $userId): ?array
    {
        return $this->callProcedureOne('sp_obtener_credenciales_usuario', [$userId]);
    }

    /**
     * Actualiza nombre, correo y opcionalmente la contraseña mediante sp_actualizar_usuario.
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
     * Elimina al usuario y todos sus datos asociados mediante sp_eliminar_usuario.
     */
    public function deleteAccount(int $userId): bool
    {
        $row = $this->callProcedureOne('sp_eliminar_usuario', [$userId]);

        return $row !== null && (int) ($row['eliminados'] ?? 0) > 0;
    }
}
