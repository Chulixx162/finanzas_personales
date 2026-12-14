<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Generación y validación de tokens CSRF con comparación en tiempo constante.
 */
class Csrf
{
    /**
     * Clave de sesión donde se almacena el token CSRF activo.
     *
     * @var string
     */
    private const SESSION_KEY = 'csrf_token';

    /**
     * Obtiene el token CSRF de la sesión actual o genera uno nuevo si no existe.
     *
     * @return string Token CSRF en formato hexadecimal.
     * @throws \Random\RandomException Si falla la generación criptográfica de bytes aleatorios.
     */
    public static function token(): string
    {
        if (!Session::isActive() && !isset($_SESSION)) {
            Session::start();
        }

        $current = $_SESSION[self::SESSION_KEY] ?? '';

        if (!is_string($current) || $current === '') {
            $current = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $current;
        }

        return $current;
    }

    /**
     * Valida un token recibido contra el almacenado en sesión usando hash_equals.
     *
     * @param string|null $token Token CSRF enviado por el cliente.
     * @return bool True si el token coincide con el de la sesión, false en caso contrario.
     */
    public static function validate(?string $token): bool
    {
        if (!is_string($token) || $token === '') {
            return false;
        }

        $sessionToken = $_SESSION[self::SESSION_KEY] ?? '';

        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $token);
    }

    /**
     * Fuerza la regeneración del token CSRF en sesión.
     *
     * @return string Nuevo token CSRF generado en formato hexadecimal.
     * @throws \Random\RandomException Si falla la generación criptográfica de bytes aleatorios.
     */
    public static function regenerate(): string
    {
        if (!Session::isActive() && !isset($_SESSION)) {
            Session::start();
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;

        return $token;
    }

    /**
     * Genera el campo oculto HTML listo para insertar en formularios.
     *
     * @param string $fieldName Nombre del atributo `name` del input oculto.
     * @return string Etiqueta HTML `<input type="hidden">` con el token escapado.
     * @throws \Random\RandomException Si falla la generación del token CSRF.
     */
    public static function inputField(string $fieldName = 'csrf_token'): string
    {
        $escapedName  = htmlspecialchars($fieldName, ENT_QUOTES, 'UTF-8');
        $escapedToken = htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8');

        return '<input type="hidden" name="' . $escapedName . '" value="' . $escapedToken . '">';
    }
}
