<?php
// models/passwordResetModel.php
// Adaptador de compatibilidad hacia App\Models\PasswordResetModel (PDO).

require_once __DIR__ . '/../bootstrap.php';

use App\Models\PasswordResetModel;

/**
 * Instancia compartida del modelo POO de recuperación de contraseña.
 */
function obtener_modelo_recuperacion(): PasswordResetModel
{
    static $model = null;

    if ($model === null) {
        $model = new PasswordResetModel();
    }

    return $model;
}

/** Conservado por compatibilidad; PDO libera cursores en el modelo. */
function recuperacion_liberar_resultados(): void
{
}

/** El token llega por URL: solo se aceptan 64 caracteres hexadecimales. */
function token_recuperacion_tiene_formato(string $token): bool
{
    return obtener_modelo_recuperacion()->hasValidFormat($token);
}

/** Guarda el hash del token. Devuelve false si falla o si superó el límite por hora. */
function crear_token_recuperacion(int $idUsuario, string $tokenHash, int $minutos = 60): bool
{
    return obtener_modelo_recuperacion()->createToken($idUsuario, $tokenHash, $minutos);
}

/** Indica si el token existe, no está usado y no ha vencido. */
function token_recuperacion_valido(string $token): bool
{
    return obtener_modelo_recuperacion()->isTokenValid($token);
}

/** Cambia la contraseña si el token es válido y lo deja inutilizable. */
function restablecer_contrasena_con_token(string $token, string $nuevaContrasena): bool
{
    return obtener_modelo_recuperacion()->resetPasswordWithToken($token, $nuevaContrasena);
}
