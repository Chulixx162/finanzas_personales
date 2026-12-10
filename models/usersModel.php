<?php
// models/usersModel.php
// Adaptador de compatibilidad hacia App\Models\UserModel (PDO).

require_once __DIR__ . '/../bootstrap.php';

use App\Models\UserModel;

/**
 * Instancia compartida del modelo POO de usuarios.
 */
function obtener_modelo_usuario(): UserModel
{
    static $model = null;

    if ($model === null) {
        $model = new UserModel();
    }

    return $model;
}

/**
 * Conservado por compatibilidad; PDO libera cursores en UserModel.
 */
function usuarios_liberar_resultados(): void
{
}

/** Datos del usuario para mostrar (sin la contraseña). */
function obtener_usuario_por_id(int $id): ?array
{
    return obtener_modelo_usuario()->findById($id);
}

/** Usuario con su contraseña cifrada, para el inicio de sesión. */
function obtener_usuario_por_email($email): ?array
{
    return obtener_modelo_usuario()->findByEmail((string) $email);
}

/** Id y contraseña cifrada del usuario, para confirmar su contraseña actual. */
function obtener_credenciales_usuario(int $id): ?array
{
    return obtener_modelo_usuario()->findCredentialsById($id);
}

/** Indica si el correo pertenece a otro usuario distinto de $idExcluido. */
function correo_en_uso(string $correo, int $idExcluido): bool
{
    return obtener_modelo_usuario()->isEmailInUse($correo, $idExcluido);
}

function crear_usuario($nombre, $email, $password): bool
{
    return obtener_modelo_usuario()->create((string) $nombre, (string) $email, (string) $password);
}

/**
 * Actualiza nombre, correo y opcionalmente contraseña.
 */
function actualizar_usuario(
    int $id,
    string $nombre,
    string $correo,
    string $nuevaContrasena = ''
): bool {
    return obtener_modelo_usuario()->update($id, $nombre, $correo, $nuevaContrasena);
}

/** Elimina al usuario y todos sus datos. Devuelve true si se borró la cuenta. */
function eliminar_usuario(int $id): bool
{
    return obtener_modelo_usuario()->delete($id);
}
