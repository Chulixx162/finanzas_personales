<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Services\AuthService;
use App\Services\PasswordResetService;

/**
 * Controlador POO para autenticación, registro, cierre de sesión, sesión activa y recuperación de contraseña.
 *
 * Atiende los adaptadores procedurales de entrada en `controllers/`:
 * `authController.php`, `logoutController.php`, `usersController.php`,
 * `forgotPasswordController.php`, `resetPasswordController.php` y `sessionController.php`.
 */
class AuthController
{
    /**
     * Servicio de autenticación, registro y control de sesión.
     *
     * @var AuthService
     */
    private AuthService $authService;

    /**
     * Servicio para solicitudes y ejecución de restablecimiento de contraseña.
     *
     * @var PasswordResetService
     */
    private PasswordResetService $resetService;

    /**
     * Inicializa el controlador con las dependencias de autenticación y recuperación.
     *
     * @param ?AuthService          $authService  Servicio de autenticación (opcional, se instancia por defecto).
     * @param ?PasswordResetService $resetService Servicio de restablecimiento de contraseña (opcional, se instancia por defecto).
     */
    public function __construct(
        ?AuthService $authService = null,
        ?PasswordResetService $resetService = null
    ) {
        $this->authService  = $authService ?? new AuthService();
        $this->resetService = $resetService ?? new PasswordResetService();
    }

    /**
     * Procesa el inicio de sesión del usuario.
     *
     * Ruta/Acción: `POST controllers/authController.php` (si no es POST redirige al formulario de acceso).
     * Validaciones: exige método HTTP POST, normaliza `email` y `password` como cadenas,
     * interpreta `remember` y delega la validación de credenciales e inicio de sesión a {@see AuthService::login()}.
     *
     * @param array<string, mixed> $post      Datos enviados por formulario (`email`, `password`, `remember`).
     * @param string               $method    Método HTTP de la petición.
     * @param bool                 $terminate Indica si debe emitir redirección y terminar la ejecución.
     * @return array{ok: bool, redirect: string} Resultado de la operación y ruta de destino.
     */
    public function login(array $post, string $method = 'POST', bool $terminate = true): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->finishRedirect('views/auth/login.php', false, $terminate);
        }

        $csrfToken = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;
        if (!Csrf::validate($csrfToken)) {
            return $this->finishRedirect('views/auth/login.php?error=csrf_invalido', false, $terminate);
        }

        $email    = is_string($post['email'] ?? null) ? $post['email'] : '';
        $password = is_string($post['password'] ?? null) ? $post['password'] : '';
        $remember = !empty($post['remember']);

        $result = $this->authService->login($email, $password, $remember);

        return $this->finishRedirect($result['redirect'], $result['ok'], $terminate);
    }

    /**
     * Procesa el cierre de sesión seguro del usuario autenticado.
     *
     * Ruta/Acción: `POST controllers/logoutController.php`.
     * Validaciones: exige método HTTP POST y token CSRF válido; en otro caso redirige al dashboard si
     * {@see Auth::check()} es verdadero o a `public/index.php` en caso contrario.
     * Responsabilidades: delega la destrucción de sesión a {@see AuthService::logout()} y envía la cabecera
     * `Clear-Site-Data: "cache"` bajo HTTPS cuando las cabeceras aún no fueron enviadas.
     *
     * @param string               $method    Método HTTP de la petición.
     * @param bool                 $terminate Indica si debe emitir redirección y terminar la ejecución.
     * @param array<string, mixed> $post      Datos POST del formulario (`csrf_token`).
     * @return array{ok: bool, redirect: string} Resultado de la operación y ruta de destino.
     */
    public function logout(string $method = 'POST', bool $terminate = true, array $post = []): array
    {
        if (strtoupper($method) !== 'POST') {
            $dest = Auth::check() ? 'views/users/dashboard.php' : 'public/index.php';
            return $this->finishRedirect($dest, false, $terminate);
        }

        $csrfToken = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;
        if (!Csrf::validate($csrfToken)) {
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
     * Procesa el registro de una nueva cuenta de usuario.
     *
     * Ruta/Acción: `POST controllers/usersController.php`.
     * Validaciones: exige método HTTP POST, valida token CSRF, extrae como cadena `name`, `email`, `password` y `confirm`,
     * verifica presencia de `terms` y delega las reglas de negocio/unicidad a {@see AuthService::register()}.
     *
     * @param array<string, mixed> $post      Datos del formulario de registro (`name`, `email`, `password`, `confirm`, `terms`, `csrf_token`).
     * @param string               $method    Método HTTP de la petición.
     * @param bool                 $terminate Indica si debe emitir redirección y terminar la ejecución.
     * @return array{ok: bool, redirect: string} Resultado de la operación y ruta de destino.
     */
    public function register(array $post, string $method = 'POST', bool $terminate = true): array
    {
        if (strtoupper($method) !== 'POST') {
            return $this->finishRedirect('views/auth/register.php', false, $terminate);
        }

        $csrfToken = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;
        if (!Csrf::validate($csrfToken)) {
            return $this->finishRedirect('views/auth/register.php?error=csrf_invalido', false, $terminate);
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
     * Procesa la solicitud de enlace de recuperación de contraseña.
     *
     * Ruta/Acción: `POST controllers/forgotPasswordController.php`.
     * Validaciones: exige método HTTP POST, extrae `email` y `csrf_token`, y delega la validación CSRF,
     * búsqueda de usuario y envío de correo a {@see PasswordResetService::requestReset()}.
     *
     * @param array<string, mixed> $post      Datos del formulario (`email`, `csrf_token`).
     * @param string               $method    Método HTTP de la petición.
     * @param bool                 $terminate Indica si debe emitir redirección y terminar la ejecución.
     * @return array{ok: bool, redirect: string} Resultado de la operación y ruta de destino.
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
     * Procesa el restablecimiento de contraseña mediante un token de recuperación.
     *
     * Ruta/Acción: `POST controllers/resetPasswordController.php`.
     * Validaciones: exige método HTTP POST, extrae `token`, `password`, `confirm` y `csrf_token`, y delega
     * la verificación CSRF, vigencia del token y política de contraseña a {@see PasswordResetService::resetPassword()}.
     *
     * @param array<string, mixed> $post      Datos del formulario (`token`, `password`, `confirm`, `csrf_token`).
     * @param string               $method    Método HTTP de la petición.
     * @param bool                 $terminate Indica si debe emitir redirección y terminar la ejecución.
     * @return array{ok: bool, redirect: string} Resultado de la operación y ruta de destino.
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
     * Expone el endpoint JSON para consultar el estado de la sesión o renovar actividad (ping).
     *
     * Ruta/Acción: `GET|POST controllers/sessionController.php?action=status|ping`.
     * Validaciones: normaliza el parámetro `action` (por defecto `'status'`) y delega la verificación
     * de sesión activa, expiración y método HTTP a {@see AuthService::sessionStatus()}.
     * Responsabilidades: envía cabecera `Content-Type: application/json; charset=utf-8`, código HTTP e imprime el JSON.
     *
     * @param array<string, mixed> $query     Parámetros de consulta (`action`).
     * @param string               $method    Método HTTP de la petición.
     * @param bool                 $terminate Indica si debe finalizar el script tras emitir la respuesta JSON.
     * @return array{statusCode: int, payload: array<string, mixed>} Código HTTP y carga útil serializada.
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
     * Finaliza una acción de controlador ejecutando la redirección HTTP o retornando el resultado en pruebas.
     *
     * @param string $destination Ruta relativa de destino.
     * @param bool   $ok          Indica si la operación resultó exitosa.
     * @param bool   $terminate   Si es verdadero, envía la cabecera `Location` (o `redirigir()`) y termina la ejecución.
     * @return array{ok: bool, redirect: string} Resultado y ruta de destino cuando `$terminate` es falso.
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
