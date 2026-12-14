<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Csrf;
use App\Core\Session;
use App\Models\PasswordResetModel;
use App\Models\UserModel;
use Throwable;

/**
 * Servicio POO para solicitud y ejecución de restablecimiento de contraseña.
 *
 * Orquesta la validación CSRF, verificación de correo sin enumeración de usuarios,
 * generación de tokens seguros con expiración de 60 minutos, despacho de correo de
 * recuperación y actualización de credenciales con invalidación de sesión.
 */
class PasswordResetService
{
    /**
     * Modelo de usuarios para consultar la existencia de cuentas por correo.
     *
     * @var UserModel
     */
    private UserModel $users;

    /**
     * Modelo de tokens de restablecimiento de contraseña.
     *
     * @var PasswordResetModel
     */
    private PasswordResetModel $resets;

    /**
     * Servicio de correo electrónico para envío de enlaces de recuperación.
     *
     * @var MailService|null
     */
    private ?MailService $mailService;

    /**
     * Callback opcional para reemplazar el envío de correo en pruebas o integraciones.
     *
     * @var callable|null
     */
    private $mailer;

    /**
     * Inicializa el servicio de recuperación de contraseña con sus dependencias.
     *
     * @param UserModel|null          $users       Modelo de usuarios (por defecto instancia nueva).
     * @param PasswordResetModel|null $resets      Modelo de tokens de recuperación (por defecto instancia nueva).
     * @param callable|null           $mailer      Callback alternativo para envío del enlace de recuperación.
     * @param MailService|null        $mailService Servicio de correo SMTP (se instancia bajo demanda si es null).
     */
    public function __construct(
        ?UserModel $users = null,
        ?PasswordResetModel $resets = null,
        ?callable $mailer = null,
        ?MailService $mailService = null
    ) {
        $this->users       = $users ?? new UserModel();
        $this->resets      = $resets ?? new PasswordResetModel();
        $this->mailer      = $mailer;
        $this->mailService = $mailService;
    }

    /**
     * Solicita un enlace de recuperación de contraseña (no revela si el correo existe).
     *
     * Valida token CSRF y formato de correo electrónico. Si el usuario existe y APP_URL está
     * configurada, genera un token de 64 caracteres hexadecimales (almacenado como hash SHA-256
     * con vigencia de 60 minutos) y despacha el correo de recuperación devolviendo siempre una
     * respuesta genérica para prevenir enumeración de cuentas.
     *
     * @param string      $emailInput Correo electrónico ingresado por el solicitante.
     * @param string|null $csrfToken  Token CSRF del formulario.
     * @return array{ok: bool, redirect: string, token: ?string} Estado de solicitud, redirección y token generado (si aplica).
     */
    public function requestReset(string $emailInput, ?string $csrfToken): array
    {
        if (!Csrf::validate($csrfToken)) {
            return ['ok' => false, 'redirect' => 'views/auth/forgot-password.php?error=csrf', 'token' => null];
        }

        $email = strtolower(trim($emailInput));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'redirect' => 'views/auth/forgot-password.php?error=email', 'token' => null];
        }

        $genericRedirect = 'views/auth/forgot-password.php?status=solicitado';
        $user            = $this->users->findByEmail($email);

        if (!$user || empty($user['id_usuario'])) {
            return ['ok' => true, 'redirect' => $genericRedirect, 'token' => null];
        }

        try {
            $appUrl = rtrim((string) $this->env('APP_URL', ''), '/');
            $appEnv = (string) $this->env('APP_ENV', 'production');

            if ($appUrl === '') {
                error_log('Recuperación: falta APP_URL en .env.');
                return ['ok' => true, 'redirect' => $genericRedirect, 'token' => null];
            }

            $token     = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);

            if (!$this->resets->createToken((int) $user['id_usuario'], $tokenHash, 60)) {
                error_log('Recuperación: no se creó el token (error o límite por hora).');
                return ['ok' => true, 'redirect' => $genericRedirect, 'token' => null];
            }

            $url = $appUrl . '/views/auth/reset-password.php?token=' . $token;

            if ($appEnv === 'development') {
                error_log('[DEV] Enlace de recuperación: ' . $url);
                Session::set('dev_enlace', $url);
            }

            $this->dispatchRecoveryEmail($email, (string) ($user['nombre'] ?? ''), $url);

            return ['ok' => true, 'redirect' => $genericRedirect, 'token' => $token];
        } catch (Throwable $e) {
            error_log('Error en recuperación de contraseña: ' . $e->getMessage());
            return ['ok' => true, 'redirect' => $genericRedirect, 'token' => null];
        }
    }

    /**
     * Valida si el token de recuperación tiene formato correcto y está vigente.
     *
     * @param string $token Token recibido en la URL de restablecimiento.
     * @return bool True si el token es estructuralmente válido, no ha expirado ni ha sido usado.
     */
    public function validateToken(string $token): bool
    {
        return $this->resets->isTokenValid($token);
    }

    /**
     * Restablece la contraseña usando un token válido y limpia la sesión/CSRF.
     *
     * Verifica formato del token, token CSRF, longitud de la nueva contraseña (entre 8 y 72
     * caracteres para compatibilidad con bcrypt) y coincidencia con la confirmación. Tras
     * actualizar la contraseña, invalida atributos de sesión y regenera el ID de sesión.
     *
     * @param string      $token           Token de recuperación en texto plano recibido en la petición.
     * @param string      $newPassword     Nueva contraseña ingresada.
     * @param string      $confirmPassword Confirmación de la nueva contraseña.
     * @param string|null $csrfToken       Token CSRF enviado en el formulario.
     * @return array{ok: bool, redirect: string} Resultado de la operación y ruta de redirección.
     */
    public function resetPassword(
        string $token,
        string $newPassword,
        string $confirmPassword,
        ?string $csrfToken
    ): array {
        if (!$this->resets->hasValidFormat($token)) {
            return ['ok' => false, 'redirect' => 'views/auth/forgot-password.php?error=enlace'];
        }

        $backUrl = 'views/auth/reset-password.php?token=' . $token;

        if (!Csrf::validate($csrfToken)) {
            return ['ok' => false, 'redirect' => $backUrl . '&error=csrf'];
        }

        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            return ['ok' => false, 'redirect' => $backUrl . '&error=password'];
        }

        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'redirect' => $backUrl . '&error=confirmacion'];
        }

        if (!$this->resets->resetPasswordWithToken($token, $newPassword)) {
            return ['ok' => false, 'redirect' => 'views/auth/forgot-password.php?error=enlace'];
        }

        Session::remove('csrf_token');
        Session::remove('user_id');
        Session::remove('user_nombre');
        Session::remove('user_email');
        Session::regenerate(true);

        return ['ok' => true, 'redirect' => 'views/auth/login.php?status=restablecido'];
    }

    /**
     * Despacha el correo de recuperación utilizando el mailer inyectado o MailService.
     *
     * Captura cualquier fallo en error_log para no filtrar detalles internos en la respuesta HTTP.
     *
     * @param string $email Correo electrónico del destinatario.
     * @param string $name  Nombre visible del destinatario.
     * @param string $url   Enlace absoluto de restablecimiento de contraseña.
     * @return void
     */
    private function dispatchRecoveryEmail(string $email, string $name, string $url): void
    {
        if ($this->mailer !== null) {
            ($this->mailer)($email, $name, $url);
            return;
        }

        try {
            $mailService = $this->mailService ??= new MailService();
            $mailService->sendPasswordResetEmail($email, $name, $url);
        } catch (Throwable $e) {
            error_log('Error al enviar correo de recuperación: ' . $e->getMessage());
        }
    }

    /**
     * Obtiene una variable de entorno usando app_env() o App::env().
     *
     * @param string $key     Nombre de la variable de entorno.
     * @param mixed  $default Valor por defecto si la variable no existe.
     * @return mixed Valor configurado o $default.
     */
    private function env(string $key, mixed $default = null): mixed
    {
        if (function_exists('app_env')) {
            return app_env($key, $default);
        }

        return App::env($key, $default);
    }
}
