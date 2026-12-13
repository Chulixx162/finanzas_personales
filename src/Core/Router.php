<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Enrutador HTTP ligero con soporte para métodos, parámetros dinámicos y controladores POO.
 */
class Router
{
    /**
     * Mapa de rutas registradas agrupadas por método HTTP.
     *
     * @var array<string, array<int, array{pattern: string, regex: string, handler: callable|array{0: class-string, 1: string}}>>
     */
    private array $routes = [];

    /**
     * Manejador personalizado para respuestas 404 cuando ninguna ruta coincide.
     *
     * @var callable|array{0: class-string, 1: string}|null
     */
    private $notFoundHandler = null;

    /**
     * Registra una ruta para peticiones HTTP GET.
     *
     * @param string $path Patrón de la ruta.
     * @param callable|array{0: class-string, 1: string} $handler Función o par `[Controlador, método]`.
     * @return self Instancia actual del enrutador.
     */
    public function get(string $path, callable|array $handler): self
    {
        return $this->add('GET', $path, $handler);
    }

    /**
     * Registra una ruta para peticiones HTTP POST.
     *
     * @param string $path Patrón de la ruta.
     * @param callable|array{0: class-string, 1: string} $handler Función o par `[Controlador, método]`.
     * @return self Instancia actual del enrutador.
     */
    public function post(string $path, callable|array $handler): self
    {
        return $this->add('POST', $path, $handler);
    }

    /**
     * Registra una ruta para peticiones HTTP PUT.
     *
     * @param string $path Patrón de la ruta.
     * @param callable|array{0: class-string, 1: string} $handler Función o par `[Controlador, método]`.
     * @return self Instancia actual del enrutador.
     */
    public function put(string $path, callable|array $handler): self
    {
        return $this->add('PUT', $path, $handler);
    }

    /**
     * Registra una ruta para peticiones HTTP DELETE.
     *
     * @param string $path Patrón de la ruta.
     * @param callable|array{0: class-string, 1: string} $handler Función o par `[Controlador, método]`.
     * @return self Instancia actual del enrutador.
     */
    public function delete(string $path, callable|array $handler): self
    {
        return $this->add('DELETE', $path, $handler);
    }

    /**
     * Registra una ruta para un método HTTP específico.
     *
     * @param string $method Método HTTP (GET, POST, PUT, DELETE, etc.).
     * @param string $path Patrón de la ruta con parámetros opcionales `{nombre}`.
     * @param callable|array{0: class-string, 1: string} $handler Manejador de la ruta.
     * @return self Instancia actual del enrutador.
     */
    public function add(string $method, string $path, callable|array $handler): self
    {
        $httpMethod = strtoupper($method);
        $normalized = $this->normalizePath($path);

        $regex = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $normalized);
        $regex = '#^' . $regex . '$#';

        $this->routes[$httpMethod][] = [
            'pattern' => $normalized,
            'regex'   => $regex,
            'handler' => $handler,
        ];

        return $this;
    }

    /**
     * Define un manejador personalizado para rutas no encontradas (404).
     *
     * @param callable|array{0: class-string, 1: string} $handler Manejador para errores 404.
     * @return self Instancia actual del enrutador.
     */
    public function setNotFound(callable|array $handler): self
    {
        $this->notFoundHandler = $handler;

        return $this;
    }

    /**
     * Despacha la petición actual (o una ruta y método explícitos en pruebas).
     *
     * @param string|null $method Método HTTP explícito o null para usar `$_SERVER['REQUEST_METHOD']`.
     * @param string|null $uri URI explícita o null para usar `$_SERVER['REQUEST_URI']`.
     * @param string $basePath Prefijo base a recortar de la URI.
     * @return mixed Resultado devuelto por el manejador invocado o null si no hay coincidencia ni 404.
     * @throws \RuntimeException Si la clase controladora o el método de acción no existen.
     */
    public function dispatch(?string $method = null, ?string $uri = null, string $basePath = ''): mixed
    {
        $httpMethod = strtoupper($method ?? (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $rawUri     = $uri ?? (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path       = $this->extractPath($rawUri, $basePath);

        foreach ($this->routes[$httpMethod] ?? [] as $route) {
            if (preg_match($route['regex'], $path, $matches) === 1) {
                $params = array_filter(
                    $matches,
                    static fn($key): bool => is_string($key),
                    ARRAY_FILTER_USE_KEY
                );

                return $this->invokeHandler($route['handler'], array_values($params));
            }
        }

        if (!headers_sent()) {
            http_response_code(404);
        }

        if ($this->notFoundHandler !== null) {
            return $this->invokeHandler($this->notFoundHandler, [$path]);
        }

        return null;
    }

    /**
     * Devuelve las rutas registradas agrupadas por método HTTP.
     *
     * @return array<string, array<int, string>> Mapa método HTTP => lista de patrones de ruta.
     */
    public function routes(): array
    {
        $summary = [];

        foreach ($this->routes as $method => $list) {
            $summary[$method] = array_map(
                static fn(array $route): string => $route['pattern'],
                $list
            );
        }

        return $summary;
    }

    /**
     * Invoca un manejador de ruta (callable o pareja controlador/acción) con sus parámetros.
     *
     * @param callable|array{0: class-string, 1: string} $handler Manejador a ejecutar.
     * @param array<int, string> $params Parámetros capturados de la URI.
     * @return mixed Valor retornado por el manejador.
     * @throws \RuntimeException Si no existe la clase controladora o el método indicado.
     */
    private function invokeHandler(callable|array $handler, array $params): mixed
    {
        if (is_array($handler)) {
            [$class, $action] = $handler;

            if (!class_exists($class)) {
                throw new \RuntimeException("Controlador no encontrado: {$class}");
            }

            $instance = new $class();

            if (!method_exists($instance, $action)) {
                throw new \RuntimeException("Método no encontrado: {$class}::{$action}");
            }

            return $instance->$action(...$params);
        }

        return $handler(...$params);
    }

    /**
     * Extrae y normaliza la ruta de una URI eliminando la cadena de consulta y el prefijo base.
     *
     * @param string $rawUri URI completa o relativa de la solicitud.
     * @param string $basePath Prefijo base de la aplicación.
     * @return string Ruta normalizada iniciada por `/`.
     */
    private function extractPath(string $rawUri, string $basePath): string
    {
        $path = (string) parse_url($rawUri, PHP_URL_PATH);

        if ($basePath !== '') {
            $normalizedBase = '/' . trim($basePath, '/');
            if ($normalizedBase !== '/' && str_starts_with($path, $normalizedBase)) {
                $path = substr($path, strlen($normalizedBase)) ?: '/';
            }
        }

        return $this->normalizePath($path);
    }

    /**
     * Normaliza una ruta asegurando una barra inicial y sin barras finales sobrantes.
     *
     * @param string $path Ruta sin normalizar.
     * @return string Ruta normalizada.
     */
    private function normalizePath(string $path): string
    {
        $trimmed = '/' . trim($path, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }
}
