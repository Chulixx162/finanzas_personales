<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para autenticación, registro y gestión de usuarios.
 */
class UserModel extends BaseModel
{
    /**
     * Obtiene datos públicos del usuario por su ID (sin contraseña).
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->safeCallProcedureOne('sp_obtener_usuario_por_id', [$id]);
    }

    /**
     * Obtiene usuario con su contraseña cifrada por correo para inicio de sesión.
     *
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        return $this->safeCallProcedureOne('sp_obtener_usuario_por_email', [$email]);
    }

    /**
     * Obtiene ID y contraseña cifrada del usuario para validar credenciales.
     *
     * @return array<string, mixed>|null
     */
    public function findCredentialsById(int $id): ?array
    {
        return $this->safeCallProcedureOne('sp_obtener_credenciales_usuario', [$id]);
    }

    /**
     * Indica si el correo ya pertenece a otro usuario distinto de $excludedId.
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
     * Actualiza nombre, correo y opcionalmente contraseña.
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
     * Elimina al usuario y todos sus datos.
     */
    public function delete(int $id): bool
    {
        $row = $this->safeCallProcedureOne('sp_eliminar_usuario', [$id]);

        return (int) ($row['eliminados'] ?? 0) === 1;
    }

    /**
     * Ejecuta un procedimiento almacenado que devuelve una fila y retorna null si ocurre un error.
     *
     * @param array<int, mixed> $params
     * @return array<string, mixed>|null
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
