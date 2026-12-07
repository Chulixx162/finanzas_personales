<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Núcleo base de la aplicación orientada a objetos.
 */
class App
{
    /**
     * Ruta raíz del proyecto.
     */
    public static function basePath(string $path = ''): string
    {
        $root = dirname(__DIR__, 2);

        if ($path === '') {
            return $root;
        }

        return $root . DIRECTORY_SEPARATOR . ltrim($path, '\\/');
    }

    /**
     * Obtiene una variable de entorno cargada desde .env.
     */
    public static function env(string $key, mixed $default = null): mixed
    {
        return $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }
}
