<?php
// controllers/errorController.php
// Adaptador procedural hacia App\Controllers\ErrorController.

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Controllers\ErrorController;

const ERRORES_HTTP = ErrorController::HTTP_ERRORS;

function obtener_controlador_errores(): ErrorController
{
    static $controller = null;

    if ($controller === null) {
        $controller = new ErrorController();
    }

    return $controller;
}

function peticion_espera_json(): bool
{
    return obtener_controlador_errores()->expectsJson();
}

function mostrar_error(int $codigo = 500, string $referencia = '', ?string $detalle = null): void
{
    obtener_controlador_errores()->show($codigo, $referencia, $detalle);
}

function mostrar_error_desde_peticion(): void
{
    obtener_controlador_errores()->showFromRequest();
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    mostrar_error_desde_peticion();
    exit;
}
