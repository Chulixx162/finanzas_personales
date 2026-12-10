<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use Dotenv\Dotenv;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use Throwable;

/**
 * Servicio centralizado para el envío de correos electrónicos mediante PHPMailer.
 *
 * Encapsula la configuración SMTP leída desde las variables de entorno (.env),
 * el renderizado de plantillas HTML y texto plano en views/emails/, y el registro
 * controlado de errores en los logs del proyecto.
 */
class MailService
{
    private static bool $envLoaded = false;

    private string $host;
    private int $port;
    private string $username;
    private string $password;
    private string $encryption;
    private string $fromAddress;
    private string $fromName;
    private int $timeout;
    private string $appName;
    private string $appUrl;
    private string $templatesPath;
    private ?string $lastError = null;

    /**
     * Inicializa la configuración SMTP a partir de las variables de entorno.
     */
    public function __construct(?string $templatesPath = null)
    {
        self::ensureEnvLoaded();

        $this->appName       = (string) self::envValue('APP_NAME', 'Finanzas Personales');
        $this->appUrl        = rtrim((string) self::envValue('APP_URL', ''), '/');
        $this->host          = trim((string) self::envValue('MAIL_HOST', 'smtp.gmail.com'));
        $this->port          = (int) self::envValue('MAIL_PORT', 587);
        $this->username      = trim((string) self::envValue('MAIL_USERNAME', ''));
        $this->password      = (string) self::envValue('MAIL_PASSWORD', '', true);
        $this->encryption    = $this->resolveEncryption(
            (string) self::envValue('MAIL_ENCRYPTION', ''),
            $this->port
        );
        $this->fromAddress   = trim((string) self::envValue('MAIL_FROM_ADDRESS', $this->username));
        $this->fromName      = trim((string) self::envValue('MAIL_FROM_NAME', $this->appName));
        $this->timeout       = max(5, (int) self::envValue('MAIL_TIMEOUT', 15));
        $this->templatesPath = $templatesPath !== null
            ? rtrim($templatesPath, '\\/')
            : App::basePath('views/emails');
    }

    /**
     * Envía el correo electrónico de bienvenida tras el registro de un usuario.
     */
    public function sendWelcomeEmail(string $toEmail, string $userName): bool
    {
        $recipientEmail = trim($toEmail);
        $recipientName  = $this->sanitizeSingleLine($userName);
        $loginUrl       = $this->buildAppUrl('views/auth/login.php');

        return $this->sendWithTemplate(
            emailType: 'bienvenida',
            toEmail: $recipientEmail,
            toName: $recipientName,
            subject: 'Bienvenido a ' . $this->appName,
            templateName: 'welcome',
            data: [
                'appName'   => $this->appName,
                'userName'  => $recipientName !== '' ? $recipientName : 'Usuario',
                'userEmail' => $recipientEmail,
                'loginUrl'  => $loginUrl,
                'year'      => date('Y'),
            ]
        );
    }

    /**
     * Envía el correo de recuperación de contraseña con el enlace seguro y aviso de expiración.
     */
    public function sendPasswordResetEmail(string $toEmail, string $userName, string $resetLink): bool
    {
        $recipientEmail = trim($toEmail);
        $recipientName  = $this->sanitizeSingleLine($userName);
        $cleanResetLink = trim(str_replace(["\r", "\n"], '', $resetLink));

        if ($cleanResetLink === '' || filter_var($cleanResetLink, FILTER_VALIDATE_URL) === false) {
            $exception = new RuntimeException('El enlace de restablecimiento de contraseña no es válido.');
            $this->logError('recuperacion_contrasena', $recipientEmail, $exception);
            return false;
        }

        return $this->sendWithTemplate(
            emailType: 'recuperacion_contrasena',
            toEmail: $recipientEmail,
            toName: $recipientName,
            subject: 'Restablece tu contraseña - ' . $this->appName,
            templateName: 'password_reset',
            data: [
                'appName'           => $this->appName,
                'userName'          => $recipientName !== '' ? $recipientName : 'Usuario',
                'resetLink'         => $cleanResetLink,
                'expirationMinutes' => 60,
                'year'              => date('Y'),
            ]
        );
    }

    /**
     * Devuelve el último mensaje de error registrado (sin credenciales sensibles).
     */
    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Renderiza las plantillas HTML y texto plano y ejecuta el envío vía PHPMailer.
     *
     * @param array<string, mixed> $data
     */
    private function sendWithTemplate(
        string $emailType,
        string $toEmail,
        string $toName,
        string $subject,
        string $templateName,
        array $data
    ): bool {
        $this->lastError = null;
        $mailer          = null;

        try {
            $this->assertValidRecipient($toEmail);
            $this->assertSmtpConfigured();

            $htmlBody = $this->renderTemplateFile($templateName . '.html.php', $data);
            $textBody = $this->renderTemplateFile($templateName . '.txt.php', $data);

            $mailer = $this->createConfiguredMailer();
            $mailer->addAddress($toEmail, $toName);
            $mailer->isHTML(true);
            $mailer->Subject = $this->sanitizeSingleLine($subject);
            $mailer->Body    = $htmlBody;
            $mailer->AltBody = $textBody;

            return $mailer->send();
        } catch (PHPMailerException $e) {
            $this->logError($emailType, $toEmail, $e, $mailer);
            return false;
        } catch (Throwable $e) {
            $this->logError($emailType, $toEmail, $e, $mailer);
            return false;
        }
    }

    /**
     * Crea y configura una instancia limpia de PHPMailer para envío SMTP en UTF-8.
     *
     * @throws PHPMailerException
     */
    private function createConfiguredMailer(): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host     = $this->host;
        $mail->Port     = $this->port;
        $mail->SMTPAuth = true;
        $mail->Username = $this->username;
        $mail->Password = $this->password;
        $mail->Timeout  = $this->timeout;
        $mail->CharSet  = PHPMailer::CHARSET_UTF8;

        if ($this->encryption !== '') {
            $mail->SMTPSecure = $this->encryption;
        } else {
            $mail->SMTPSecure  = '';
            $mail->SMTPAutoTLS = false;
        }

        $mail->setFrom($this->fromAddress, $this->fromName);

        return $mail;
    }

    /**
     * Valida que el destinatario tenga un formato de correo válido.
     *
     * @throws RuntimeException
     */
    private function assertValidRecipient(string $toEmail): void
    {
        if ($toEmail === '' || filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('La dirección de correo del destinatario no es válida.');
        }
    }

    /**
     * Valida que los parámetros SMTP mínimos estén configurados antes de conectar.
     *
     * @throws RuntimeException
     */
    private function assertSmtpConfigured(): void
    {
        if (
            $this->host === '' ||
            $this->port <= 0 ||
            $this->username === '' ||
            $this->password === '' ||
            filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new RuntimeException(
                'Configuración SMTP incompleta en .env (MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD o MAIL_FROM_ADDRESS).'
            );
        }
    }

    /**
     * Renderiza un archivo de plantilla PHP en un ámbito aislado.
     *
     * @param array<string, mixed> $data
     * @throws RuntimeException
     */
    private function renderTemplateFile(string $filename, array $data): string
    {
        $path = $this->templatesPath . DIRECTORY_SEPARATOR . $filename;

        if (!is_file($path)) {
            throw new RuntimeException('No se encontró la plantilla de correo: ' . $filename);
        }

        $renderer = static function (string $templatePath, array $templateData): string {
            extract($templateData, EXTR_SKIP);
            ob_start();

            try {
                include $templatePath;
                return (string) ob_get_clean();
            } catch (Throwable $e) {
                if (ob_get_level() > 0) {
                    ob_end_clean();
                }

                throw $e;
            }
        };

        return $renderer($path, $data);
    }

    /**
     * Traduce MAIL_ENCRYPTION al esquema aceptado por PHPMailer.
     */
    private function resolveEncryption(string $configured, int $port): string
    {
        $normalized = strtolower(trim($configured));

        return match ($normalized) {
            'ssl', 'smtps'      => PHPMailer::ENCRYPTION_SMTPS,
            'tls', 'starttls'   => PHPMailer::ENCRYPTION_STARTTLS,
            'none', 'off', 'false' => '',
            ''                  => $port === 465
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS,
            default             => $port === 465
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS,
        };
    }

    /**
     * Construye una URL absoluta para enlaces incluidos en correos.
     */
    private function buildAppUrl(string $path): string
    {
        $cleanPath = str_replace(["\r", "\n"], '', ltrim($path, '/'));

        if (function_exists('app_url_absoluta')) {
            return app_url_absoluta($cleanPath);
        }

        if ($this->appUrl !== '') {
            return $this->appUrl . '/' . $cleanPath;
        }

        return '/' . $cleanPath;
    }

    /**
     * Elimina saltos de línea para prevenir inyección en cabeceras/asuntos.
     */
    private function sanitizeSingleLine(string $value): string
    {
        return trim(str_replace(["\r", "\n"], '', $value));
    }

    /**
     * Registra el fallo de envío en error_log y ManejadorErrores sin exponer contraseñas.
     */
    private function logError(
        string $emailType,
        string $toEmail,
        Throwable $exception,
        ?PHPMailer $mailer = null
    ): void {
        $detail = ($mailer instanceof PHPMailer && $mailer->ErrorInfo !== '')
            ? $mailer->ErrorInfo
            : $exception->getMessage();

        $safeDetail = $this->redactSecrets($detail);
        $safeRecipient = $toEmail !== '' ? $this->sanitizeSingleLine($toEmail) : '(vacío)';

        $logMessage = sprintf(
            '[MailService] Error al enviar correo (%s) a "%s": [%s] %s',
            $emailType,
            $safeRecipient,
            get_class($exception),
            $safeDetail
        );

        $this->lastError = $logMessage;
        error_log($logMessage);

        if (class_exists(\ManejadorErrores::class)) {
            $safeOriginal = $this->redactSecrets($exception->getMessage());
            $safeException = ($safeDetail === $exception->getMessage() && $safeOriginal === $exception->getMessage())
                ? $exception
                : new RuntimeException($safeDetail, (int) $exception->getCode());

            \ManejadorErrores::registrarExcepcion(
                $safeException,
                sprintf('Error al enviar correo (%s) a %s', $emailType, $safeRecipient)
            );
        }
    }

    /**
     * Oculta cualquier aparición accidental de la contraseña SMTP en mensajes de error.
     */
    private function redactSecrets(string $message): string
    {
        if ($this->password !== '') {
            return str_replace($this->password, '***', $message);
        }

        return $message;
    }

    /**
     * Carga el archivo .env del proyecto una sola vez cuando aún no está cargado.
     */
    private static function ensureEnvLoaded(): void
    {
        if (self::$envLoaded) {
            return;
        }

        self::$envLoaded = true;

        if (class_exists(Dotenv::class)) {
            Dotenv::createImmutable(App::basePath())->safeLoad();
        }
    }

    /**
     * Lee una variable de entorno respetando prioridad: proceso (Docker) > .env > valor por defecto.
     */
    private static function envValue(string $key, mixed $default = null, bool $allowEmpty = false): mixed
    {
        $value = getenv($key);

        if ($value === false) {
            $value = App::env($key);
        }

        if ($value === null || $value === false) {
            return $default;
        }

        if (!$allowEmpty && $value === '') {
            return $default;
        }

        return $value;
    }
}
