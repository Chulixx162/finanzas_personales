<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\AuthService;
use Throwable;

/**
 * Gestión de autenticación de usuarios y protección de rutas privadas.
 */
class Auth
{
    /**
     * Inicia la sesión autenticada del usuario y regenera el ID de sesión.
     */
    public static function login(int $userId, string $name, string $email): void
    {
        Session::start();
        Session::regenerate(true);

        Session::set('user_id', $userId);
        Session::set('user_nombre', $name);
        Session::set('user_email', $email);
        Session::remove('sesion_expirada');
        Session::touchActivity();
    }

    /**
     * Cierra la sesión del usuario actual.
     */
    public static function logout(): void
    {
        Session::destroy();
    }

    /**
     * Verifica si existe un usuario autenticado con ID válido en sesión.
     */
    public static function check(): bool
    {
        $userId = Session::get('user_id');

        if ($userId === null) {
            return false;
        }

        $validated = filter_var($userId, FILTER_VALIDATE_INT);

        return $validated !== false && (int) $validated > 0;
    }

    /**
     * Devuelve el ID del usuario autenticado o null si no hay sesión.
     */
    public static function id(): ?int
    {
        if (!self::check()) {
            return null;
        }

        return (int) Session::get('user_id');
    }

    /**
     * Devuelve los datos básicos del usuario autenticado en sesión.
     *
     * @return array{id: int, nombre: string, email: string}|null
     */
    public static function user(): ?array
    {
        $id = self::id();

        if ($id === null) {
            return null;
        }

        return [
            'id'     => $id,
            'nombre' => (string) Session::get('user_nombre', ''),
            'email'  => (string) Session::get('user_email', ''),
        ];
    }

    /**
     * Lee y limpia la bandera de expiración por inactividad.
     */
    public static function consumeExpiredFlag(): bool
    {
        $expired = (bool) Session::get('sesion_expirada', false);
        Session::remove('sesion_expirada');

        return $expired;
    }

    /**
     * Si no hay sesión activa ni acaba de expirar, intenta restaurarla con la cookie Recordarme.
     */
    public static function restoreRememberedSession(?AuthService $authService = null): bool
    {
        if (
            self::check() ||
            (bool) Session::get('sesion_expirada', false) ||
            empty($_COOKIE[AuthService::REMEMBER_COOKIE])
        ) {
            return false;
        }

        try {
            $service = $authService ?? new AuthService();
            $user    = $service->authenticateRememberCookie();
        } catch (Throwable $e) {
            return false;
        }

        if (!$user || empty($user['id_usuario'])) {
            return false;
        }

        self::login(
            (int) $user['id_usuario'],
            (string) ($user['nombre'] ?? ''),
            (string) ($user['correo'] ?? '')
        );

        return true;
    }

    /**
     * Exige un usuario autenticado; si no existe, ejecuta el callback o redirige.
     */
    public static function requireAuth(?callable $onUnauthenticated = null): int
    {
        Session::start();
        Session::sendPrivateHeaders();

        if (!self::check()) {
            self::restoreRememberedSession();
        }

        if (!self::check()) {
            $expired = self::consumeExpiredFlag();

            if ($onUnauthenticated !== null) {
                $onUnauthenticated($expired);
                throw new \RuntimeException('Usuario no autenticado.');
            }

            $destination = $expired
                ? 'views/auth/login.php?error=expirada'
                : 'public/index.php';

            if (function_exists('redirigir')) {
                redirigir($destination);
            }

            header('Location: /' . ltrim($destination, '/'));
            exit;
        }

        Session::touchActivity();

        return (int) self::id();
    }
}
