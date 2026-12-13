<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para tokens y restablecimiento de contraseña.
 */
class PasswordResetModel extends BaseModel
{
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
        try {
            $row = $this->callProcedureOne('sp_crear_token_recuperacion', [$userId, $tokenHash, $minutes]);

            return (int) ($row['creado'] ?? 0) === 1;
        } catch (Throwable $e) {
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

        try {
            $row = $this->callProcedureOne('sp_validar_token_recuperacion', [$tokenHash]);

            return $row !== null;
        } catch (Throwable $e) {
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

        try {
            $row = $this->callProcedureOne('sp_restablecer_contrasena', [$tokenHash, $hash]);

            return (int) ($row['restablecido'] ?? 0) === 1;
        } catch (Throwable $e) {
            return false;
        }
    }
}
