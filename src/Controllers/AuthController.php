<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Services\AuthService;
use App\Services\PasswordResetService;

/**
 * Controlador POO para autenticación, registro, cierre de sesión, sesión activa y recuperación de contraseña.
 */
class AuthController
{
    private AuthService $authService;
    private PasswordResetService $resetService;

    public function __construct(
        ?AuthService $authService = null,
        ?PasswordResetService $resetService = null
    ) {
        $this->authService  = $authService ?? new AuthService();
        $this->resetService = $resetService ?? new PasswordResetService();
    }

    /**
     * @param array<string, mixed> $post
     * @return array{ok: bool, redirect: string}
     */
    public function login(array $post, string $method = 'POST', bool $terminate = true): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->finishRedirect('views/auth/login.php', false, $terminate);
        }

        $email    = is_string($post['email'] ?? null) ? $post['email'] : '';
        $password = is_string($post['password'] ?? null) ? $post['password'] : '';
        $remember = !empty($post['remember']);

        $result = $this->authService->login($email, $password, $remember);

        return $this->finishRedirect($result['redirect'], $result['ok'], $terminate);
    }

    /**
     * @return array{ok: bool, redirect: string}
     */
    public function logout(string $method = 'POST', bool $terminate = true): array
    {
        if (strtoupper($method) !== 'POST') {
            $dest = Auth::check() ? 'views/users/dashboard.php' : 'public/index.php';
            return $this->finishRedirect($dest, false, $terminate);
        }

        $dest = $this->authService->logout();

        if (function_exists('app_es_https') && app_es_https() && !headers_sent()) {
            header('Clear-Site-Data: "cache"');
        }

        return $this->finishRedirect($dest, true, $terminate);
    }

    /**
     * @param array<string, mixed> $post
     * @return array{ok: bool, redirect: string}
     */
    public function register(array $post, string $method = 'POST', bool $terminate = true): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->finishRedirect('views/auth/register.php', false, $terminate);
        }

        $result = $this->authService->register(
            is_string($post['name'] ?? null) ? $post['name'] : '',
            is_string($post['email'] ?? null) ? $post['email'] : '',
            is_string($post['password'] ?? null) ? $post['password'] : '',
            is_string($post['confirm'] ?? null) ? $post['confirm'] : '',
            isset($post['terms'])
        );

        return $this->finishRedirect($result['redirect'], $result['ok'], $terminate);
    }

    /**
     * @param array<string, mixed> $post
     * @return array{ok: bool, redirect: string}
     */
    public function forgotPassword(array $post, string $method = 'POST', bool $terminate = true): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->finishRedirect('views/auth/forgot-password.php', false, $terminate);
        }

        $result = $this->resetService->requestReset(
            is_string($post['email'] ?? null) ? $post['email'] : '',
            is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null
        );

        return $this->finishRedirect($result['redirect'], $result['ok'], $terminate);
    }

    /**
     * @param array<string, mixed> $post
     * @return array{ok: bool, redirect: string}
     */
    public function resetPassword(array $post, string $method = 'POST', bool $terminate = true): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->finishRedirect('views/auth/forgot-password.php', false, $terminate);
        }

        $result = $this->resetService->resetPassword(
            is_string($post['token'] ?? null) ? $post['token'] : '',
            is_string($post['password'] ?? null) ? $post['password'] : '',
            is_string($post['confirm'] ?? null) ? $post['confirm'] : '',
            is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null
        );

        return $this->finishRedirect($result['redirect'], $result['ok'], $terminate);
    }

    /**
     * @param array<string, mixed> $query
     * @return array{statusCode: int, payload: array<string, mixed>}
     */
    public function sessionEndpoint(array $query, string $method = 'GET', bool $terminate = true): array
    {
        $action   = is_string($query['action'] ?? null) ? $query['action'] : 'status';
        $response = $this->authService->sessionStatus($action, $method);

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code($response['statusCode']);
        }

        echo json_encode($response['payload']);

        if ($terminate) {
            exit;
        }

        return $response;
    }

    /**
     * @return array{ok: bool, redirect: string}
     */
    private function finishRedirect(string $destination, bool $ok, bool $terminate): array
    {
        if ($terminate) {
            if (function_exists('redirigir')) {
                redirigir($destination);
            }

            if (!headers_sent()) {
                header('Location: /' . ltrim($destination, '/'));
            }

            exit;
        }

        return ['ok' => $ok, 'redirect' => $destination];
    }
}
