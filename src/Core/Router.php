<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Enrutador HTTP ligero con soporte para métodos, parámetros dinámicos y controladores POO.
 */
class Router
{
    /**
     * @var array<string, array<int, array{pattern: string, regex: string, handler: callable|array{0: class-string, 1: string}}>>
     */
    private array $routes = [];

    /**
     * @var callable|array{0: class-string, 1: string}|null
     */
    private $notFoundHandler = null;

    public function get(string $path, callable|array $handler): self
    {
        return $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable|array $handler): self
    {
        return $this->add('POST', $path, $handler);
    }

    public function put(string $path, callable|array $handler): self
    {
        return $this->add('PUT', $path, $handler);
    }

    public function delete(string $path, callable|array $handler): self
    {
        return $this->add('DELETE', $path, $handler);
    }

    /**
     * Registra una ruta para un método HTTP específico.
     *
     * @param callable|array{0: class-string, 1: string} $handler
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
     * @param callable|array{0: class-string, 1: string} $handler
     */
    public function setNotFound(callable|array $handler): self
    {
        $this->notFoundHandler = $handler;

        return $this;
    }

    /**
     * Despacha la petición actual (o una ruta/método explícitos en pruebas).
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
     * @return array<string, array<int, string>>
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
     * @param callable|array{0: class-string, 1: string} $handler
     * @param array<int, string> $params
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

    private function normalizePath(string $path): string
    {
        $trimmed = '/' . trim($path, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }
}
