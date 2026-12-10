<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Controlador base para los controladores POO de la aplicación.
 */
abstract class Controller
{
    /**
     * Renderiza una vista ubicada dentro de views/ pasándole variables y helpers comunes.
     *
     * @param array<string, mixed> $data
     */
    protected function render(string $view, array $data = []): void
    {
        $normalized = ltrim(str_replace(['\\', '.php'], ['/', ''], $view), '/');
        $viewPath   = App::basePath('views/' . $normalized . '.php');

        if (!is_file($viewPath)) {
            throw new \RuntimeException("Vista no encontrada: {$normalized}");
        }

        $defaults = [
            'base'      => function_exists('app_base') ? app_base() : '/',
            'h'         => static fn($text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'),
            'csrfToken' => Csrf::token(),
            'csrfField' => Csrf::inputField(),
        ];

        $variables = $data + $defaults;
        extract($variables, EXTR_SKIP);

        require $viewPath;
    }

    /**
     * Renderiza una vista y devuelve su HTML como cadena.
     *
     * @param array<string, mixed> $data
     */
    protected function renderToString(string $view, array $data = []): string
    {
        ob_start();

        try {
            $this->render($view, $data);
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    /**
     * Redirige a una ruta interna de la aplicación.
     *
     * @param array<string, scalar> $query
     */
    protected function redirect(string $path, array $query = [], int $statusCode = 302): void
    {
        if (function_exists('redirigir')) {
            redirigir($path, $query, $statusCode);
        }

        $target = '/' . ltrim($path, '/');
        if ($query !== []) {
            $target .= (str_contains($target, '?') ? '&' : '?') . http_build_query($query);
        }

        if (!headers_sent()) {
            header('Location: ' . $target, true, $statusCode);
        }

        exit;
    }

    /**
     * Envía una respuesta JSON con el código HTTP indicado.
     */
    protected function json(mixed $payload, int $statusCode = 200): void
    {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Exige que exista un usuario autenticado en sesión y devuelve su ID.
     */
    protected function requireAuth(): int
    {
        return Auth::requireAuth();
    }

    /**
     * Valida el token CSRF recibido (o el enviado por POST['csrf_token']).
     */
    protected function verifyCsrf(?string $token = null): bool
    {
        $candidate = $token ?? (is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null);

        return Csrf::validate($candidate);
    }

    /**
     * Indica si la petición actual usa el método POST.
     */
    protected function isPost(): bool
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
    }

    /**
     * Obtiene un parámetro de entrada desde POST o GET.
     */
    protected function input(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $_GET[$key] ?? $default;
    }
}
