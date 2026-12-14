<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Núcleo base de la aplicación orientada a objetos.
 */
class App
{
    /**
     * Construye una ruta absoluta a partir del directorio raíz del proyecto.
     *
     * @param string $path Ruta relativa opcional respecto a la raíz del proyecto.
     * @return string Ruta absoluta resultante.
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
     * Obtiene una variable de entorno cargada desde .env o del entorno del servidor.
     *
     * @param string $key Nombre de la variable de entorno.
     * @param mixed $default Valor por defecto si la variable no está definida.
     * @return mixed Valor de la variable de entorno o el valor por defecto.
     */
    public static function env(string $key, mixed $default = null): mixed
    {
        return $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }
}
