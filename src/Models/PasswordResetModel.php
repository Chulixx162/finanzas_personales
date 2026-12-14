<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para la generación, validación y consumo de tokens de restablecimiento de contraseña.
 *
 * Invoca los procedimientos almacenados `sp_crear_token_recuperacion`,
 * `sp_validar_token_recuperacion` y `sp_restablecer_contrasena` (tablas `tokens_recuperacion` y `usuarios`).
 */
class PasswordResetModel extends BaseModel
{
    /**
     * Valida que el token recibido por URL tenga exactamente 64 caracteres hexadecimales en minúscula.
     *
     * No ejecuta consultas SQL ni procedimientos almacenados.
     *
     * @param string $token Token en texto plano a validar.
     * @return bool True si cumple con el formato SHA-256 hexadecimal de 64 caracteres; false en caso contrario.
     */
    public function hasValidFormat(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    /**
     * Guarda el hash SHA-256 del token de recuperación con su tiempo de expiración.
     *
     * Invoca el procedimiento almacenado `sp_crear_token_recuperacion`.
     *
     * @param int $userId Identificador del usuario solicitante.
     * @param string $tokenHash Hash SHA-256 del token generado.
     * @param int $minutes Minutos de vigencia del token (por defecto 60).
     * @return bool True si el token se almacenó correctamente; false en caso de error.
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
     * Verifica si el token tiene formato válido, existe, no ha sido usado y no ha expirado.
     *
     * Invoca el procedimiento almacenado `sp_validar_token_recuperacion` con el hash SHA-256 del token.
     *
     * @param string $token Token en texto plano recibido en la solicitud.
     * @return bool True si el token es válido y vigente; false en caso contrario o error.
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
     * Restablece la contraseña del usuario si el token es válido e invalida dicho token.
     *
     * Cifra la nueva contraseña con BCrypt e invoca el procedimiento almacenado `sp_restablecer_contrasena`.
     *
     * @param string $token Token de recuperación en texto plano.
     * @param string $newPassword Nueva contraseña en texto plano.
     * @return bool True si la contraseña se actualizó y el token fue consumido; false en caso contrario o error.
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
