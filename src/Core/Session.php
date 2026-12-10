<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Gestión segura de la sesión PHP (cookies HttpOnly/SameSite, expiración por inactividad y cabeceras privadas).
 */
class Session
{
    /**
     * Tiempo máximo de inactividad permitido en segundos (30 minutos).
     */
    public const INACTIVITY_TIMEOUT = 1800;

    /**
     * Inicia la sesión con parámetros seguros (una sola vez) y verifica expiración por inactividad.
     */
    public static function start(int $inactivityTimeout = self::INACTIVITY_TIMEOUT): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            self::expireIfInactive($inactivityTimeout);
            return;
        }

        if (!headers_sent()) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.gc_maxlifetime', (string) $inactivityTimeout);

            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => self::isHttps(),
            ]);

            session_start();
        }

        self::expireIfInactive($inactivityTimeout);
    }

    /**
     * Indica si la sesión PHP está activa.
     */
    public static function isActive(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * Regenera el identificador de sesión para prevenir fijación de sesión.
     */
    public static function regenerate(bool $deleteOldSession = true): void
    {
        if (self::isActive() && !headers_sent()) {
            session_regenerate_id($deleteOldSession);
        }
    }

    /**
     * Obtiene un valor almacenado en la sesión.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    /**
     * Almacena un valor en la sesión.
     */
    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    /**
     * Verifica si existe una clave en la sesión.
     */
    public static function has(string $key): bool
    {
        return isset($_SESSION) && array_key_exists($key, $_SESSION);
    }

    /**
     * Elimina una clave de la sesión.
     */
    public static function remove(string $key): void
    {
        if (isset($_SESSION)) {
            unset($_SESSION[$key]);
        }
    }

    /**
     * Registra la marca de tiempo de la última actividad del usuario.
     */
    public static function touchActivity(?int $timestamp = null): void
    {
        $_SESSION['ultima_actividad'] = $timestamp ?? time();
    }

    /**
     * Segundos restantes antes de que la sesión expire por inactividad.
     */
    public static function remainingSeconds(int $inactivityTimeout = self::INACTIVITY_TIMEOUT, ?int $now = null): int
    {
        if (!isset($_SESSION['user_id'])) {
            return 0;
        }

        $currentTime  = $now ?? time();
        $lastActivity = (int) ($_SESSION['ultima_actividad'] ?? $currentTime);

        return max(0, $inactivityTimeout - ($currentTime - $lastActivity));
    }

    /**
     * Limpia los datos de usuario si superó el tiempo máximo de inactividad.
     */
    public static function expireIfInactive(int $inactivityTimeout = self::INACTIVITY_TIMEOUT, ?int $now = null): bool
    {
        if (!isset($_SESSION['user_id'])) {
            return false;
        }

        $currentTime  = $now ?? time();
        $lastActivity = (int) ($_SESSION['ultima_actividad'] ?? 0);

        if ($lastActivity > 0 && ($currentTime - $lastActivity) > $inactivityTimeout) {
            $_SESSION = [];
            self::regenerate(true);
            $_SESSION['sesion_expirada'] = true;

            return true;
        }

        return false;
    }

    /**
     * Envía cabeceras HTTP para evitar caché en páginas privadas.
     */
    public static function sendPrivateHeaders(): void
    {
        if (headers_sent()) {
            return;
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
        header('Pragma: no-cache');
        header('Expires: 0');
    }

    /**
     * Cierra y destruye por completo la sesión actual junto con su cookie.
     */
    public static function destroy(): void
    {
        $_SESSION = [];

        if (!headers_sent() && ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?? '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }

        if (self::isActive()) {
            session_destroy();
        }
    }

    /**
     * Determina si la petición actual se realiza sobre HTTPS (incluyendo proxy inverso).
     */
    private static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }

        if (($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }

        $forwardedProto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));

        return $forwardedProto === 'https';
    }
}
