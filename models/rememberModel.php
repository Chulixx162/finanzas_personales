<?php
// models/rememberModel.php
// Adaptador de compatibilidad hacia App\Services\AuthService.

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/usersModel.php';

use App\Services\AuthService;

const RECORDARME_COOKIE = AuthService::REMEMBER_COOKIE;
const RECORDARME_DIAS   = AuthService::REMEMBER_DAYS;

function obtener_servicio_recordarme(): AuthService
{
    static $service = null;

    if ($service === null) {
        $service = new AuthService(obtener_modelo_usuario());
    }

    return $service;
}

function recordarme_clave(): string
{
    return obtener_servicio_recordarme()->rememberKey();
}

function recordarme_firmar(int $idUsuario, int $expira, string $hashContrasena): string
{
    return obtener_servicio_recordarme()->signRememberCookie($idUsuario, $expira, $hashContrasena);
}

function recordarme_poner_cookie(string $valor, int $expira): void
{
    if (headers_sent()) {
        return;
    }

    setcookie(RECORDARME_COOKIE, $valor, [
        'expires'  => $expira,
        'path'     => '/',
        'secure'   => app_es_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function recordarme_crear(int $idUsuario, string $hashContrasena): void
{
    obtener_servicio_recordarme()->createRememberCookie($idUsuario, $hashContrasena);
}

function recordarme_autenticar(): ?array
{
    return obtener_servicio_recordarme()->authenticateRememberCookie();
}

function recordarme_olvidar(): void
{
    obtener_servicio_recordarme()->forgetRememberCookie();
}
