<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Csrf;
use App\Core\Session;
use App\Models\PasswordResetModel;
use App\Models\UserModel;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

/**
 * Servicio POO para solicitud y ejecución de restablecimiento de contraseña.
 */
class PasswordResetService
{
    private UserModel $users;
    private PasswordResetModel $resets;
    /** @var callable|null */
    private $mailer;

    public function __construct(
        ?UserModel $users = null,
        ?PasswordResetModel $resets = null,
        ?callable $mailer = null
    ) {
        $this->users  = $users ?? new UserModel();
        $this->resets = $resets ?? new PasswordResetModel();
        $this->mailer = $mailer;
    }

    /**
     * Solicita un enlace de recuperación de contraseña (no revela si el correo existe).
     *
     * @return array{ok: bool, redirect: string, token: ?string}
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
     */
    public function validateToken(string $token): bool
    {
        return $this->resets->isTokenValid($token);
    }

    /**
     * Restablece la contraseña usando un token válido y limpia la sesión/CSRF.
     *
     * @return array{ok: bool, redirect: string}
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

    private function dispatchRecoveryEmail(string $email, string $name, string $url): void
    {
        if ($this->mailer !== null) {
            ($this->mailer)($email, $name, $url);
            return;
        }

        $mailHost = (string) $this->env('MAIL_HOST', 'smtp.gmail.com');
        $mailPort = (int) $this->env('MAIL_PORT', 587);
        $mailUser = (string) $this->env('MAIL_USERNAME', '');
        $mailPass = (string) $this->env('MAIL_PASSWORD', '');
        $from     = (string) $this->env('MAIL_FROM_ADDRESS', $mailUser);
        $fromName = (string) $this->env('MAIL_FROM_NAME', 'Finanzas Personales');

        $ready = $mailUser !== ''
            && $mailPass !== ''
            && filter_var($from, FILTER_VALIDATE_EMAIL)
            && class_exists(PHPMailer::class);

        if (!$ready) {
            error_log('Recuperación: MAIL_* vacío o PHPMailer sin instalar; no se envió correo.');
            return;
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = $mailHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $mailUser;
        $mail->Password   = $mailPass;
        $mail->SMTPSecure = $mailPort === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $mailPort;
        $mail->Timeout    = 15;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom($from, $fromName);
        $mail->addAddress($email, $name);

        $safeUrl  = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

        $mail->isHTML(true);
        $mail->Subject = 'Restablece tu contraseña - Finanzas Personales';
        $mail->Body    = '<p>Hola <strong>' . $safeName . '</strong>,</p>'
            . '<p>Recibimos una solicitud para restablecer tu contraseña en Finanzas Personales.</p>'
            . '<p><a href="' . $safeUrl . '" target="_blank">Crear nueva contraseña</a></p>'
            . '<p>Este enlace es válido por 60 minutos y solo puede usarse una vez.</p>';
        $mail->AltBody = "Hola {$safeName},\n\nAbre este enlace para restablecer tu contraseña (válido 60 minutos):\n{$url}\n";

        $mail->send();
    }

    private function env(string $key, mixed $default = null): mixed
    {
        if (function_exists('app_env')) {
            return app_env($key, $default);
        }

        return App::env($key, $default);
    }
}
