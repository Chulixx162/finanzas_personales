<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\AuthService;
use Throwable;

/**
 * Gestión estática de autenticación de usuarios, sesión activa y protección de rutas privadas.
 *
 * Coordina el ciclo de vida de la sesión autenticada mediante {@see Session} y la
 * restauración automática desde cookies persistentes "Recordarme" a través de {@see AuthService}.
 */
class Auth
{
    /**
     * Inicia la sesión autenticada del usuario, regenera el identificador y limpia banderas de expiración.
     *
     * @param int $userId Identificador único del usuario autenticado.
     * @param string $name Nombre completo o visible del usuario.
     * @param string $email Correo electrónico del usuario.
     * @return void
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
     * Cierra y destruye por completo la sesión del usuario actual.
     *
     * @return void
     */
    public static function logout(): void
    {
        Session::destroy();
    }

    /**
     * Verifica si existe un usuario autenticado con un identificador entero positivo válido en sesión.
     *
     * @return bool True si existe una sesión autenticada válida; false en caso contrario.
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
     * Devuelve el ID del usuario autenticado en sesión o null si no hay sesión válida.
     *
     * @return int|null Identificador del usuario autenticado o null.
     */
    public static function id(): ?int
    {
        if (!self::check()) {
            return null;
        }

        return (int) Session::get('user_id');
    }

    /**
     * Devuelve los datos básicos del usuario autenticado almacenados en sesión.
     *
     * @return array{id: int, nombre: string, email: string}|null Arreglo con los datos básicos del usuario o null si no está autenticado.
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
     * Lee y elimina de la sesión la bandera de expiración por inactividad.
     *
     * @return bool True si la sesión había sido marcada como expirada; false en caso contrario.
     */
    public static function consumeExpiredFlag(): bool
    {
        $expired = (bool) Session::get('sesion_expirada', false);
        Session::remove('sesion_expirada');

        return $expired;
    }

    /**
     * Intenta restaurar la sesión usando la cookie persistente "Recordarme" si no hay sesión activa ni expirada.
     *
     * Captura internamente cualquier excepción lanzada por {@see AuthService} al validar la cookie.
     *
     * @param AuthService|null $authService Instancia opcional de servicio de autenticación (útil para inyección o pruebas).
     * @return bool True si se restauró e inició la sesión correctamente; false en caso contrario.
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
     * Exige un usuario autenticado para acceder a una ruta privada.
     *
     * Inicia la sesión con cabeceras privadas, intenta restaurar sesión por cookie si aplica y,
     * si continúa sin autenticación, invoca el callback o redirige al login/inicio.
     *
     * @param callable|null $onUnauthenticated Callback opcional invocado con `bool $expired` cuando no hay sesión válida.
     * @return int Identificador del usuario autenticado.
     * @throws \RuntimeException Si el usuario no está autenticado y `$onUnauthenticated` retorna sin finalizar la ejecución.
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
