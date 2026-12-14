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
    /**
     * Indica si las variables del archivo .env ya fueron cargadas en el ciclo de ejecución.
     *
     * @var bool
     */
    private static bool $envLoaded = false;

    /**
     * Nombre o IP del servidor SMTP configurado.
     *
     * @var string
     */
    private string $host;

    /**
     * Puerto TCP del servidor SMTP.
     *
     * @var int
     */
    private int $port;

    /**
     * Usuario de autenticación SMTP.
     *
     * @var string
     */
    private string $username;

    /**
     * Contraseña de autenticación SMTP.
     *
     * @var string
     */
    private string $password;

    /**
     * Esquema de cifrado SMTP resuelto para PHPMailer (SMTPS, STARTTLS o vacío).
     *
     * @var string
     */
    private string $encryption;

    /**
     * Dirección de correo electrónico remitente por defecto.
     *
     * @var string
     */
    private string $fromAddress;

    /**
     * Nombre visible del remitente en los correos enviados.
     *
     * @var string
     */
    private string $fromName;

    /**
     * Tiempo máximo de espera de conexión SMTP en segundos (mínimo 5).
     *
     * @var int
     */
    private int $timeout;

    /**
     * Nombre de la aplicación utilizado en asuntos y plantillas.
     *
     * @var string
     */
    private string $appName;

    /**
     * URL base de la aplicación para construir enlaces absolutos.
     *
     * @var string
     */
    private string $appUrl;

    /**
     * Ruta absoluta al directorio que contiene las plantillas de correo.
     *
     * @var string
     */
    private string $templatesPath;

    /**
     * Último mensaje de error redactado de forma segura sin credenciales sensibles.
     *
     * @var string|null
     */
    private ?string $lastError = null;

    /**
     * Inicializa la configuración SMTP a partir de las variables de entorno.
     *
     * @param string|null $templatesPath Ruta personalizada de plantillas (por defecto views/emails).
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
     *
     * Sanitiza el nombre en una sola línea para evitar inyección de cabeceras, construye la URL
     * de inicio de sesión y renderiza las plantillas HTML y texto plano 'welcome'.
     *
     * @param string $toEmail  Dirección de correo del destinatario.
     * @param string $userName Nombre visible del usuario destinatario.
     * @return bool True si el envío SMTP tuvo éxito; false si falló la validación o el transporte.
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
     *
     * Depura saltos de línea del enlace y valida mediante FILTER_VALIDATE_URL antes de renderizar
     * y despachar las plantillas 'password_reset'.
     *
     * @param string $toEmail   Dirección de correo del destinatario.
     * @param string $userName  Nombre del usuario destinatario.
     * @param string $resetLink URL absoluta de restablecimiento con el token generado.
     * @return bool True si el correo fue enviado; false si el enlace es inválido o falla SMTP.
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
     *
     * @return string|null Descripción segura del último fallo de envío o null si no hubo errores.
     */
    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Renderiza las plantillas HTML y texto plano y ejecuta el envío vía PHPMailer.
     *
     * Valida destinatario y parámetros SMTP antes de instanciar PHPMailer; captura cualquier
     * excepción de transporte o plantilla y la registra sin exponer secretos.
     *
     * @param string               $emailType    Identificador lógico del correo para trazabilidad en logs.
     * @param string               $toEmail      Dirección de correo del destinatario.
     * @param string               $toName       Nombre del destinatario.
     * @param string               $subject      Asunto del mensaje (sanitizado en una línea).
     * @param string               $templateName Nombre base de las plantillas (.html.php y .txt.php).
     * @param array<string, mixed> $data         Variables inyectadas en el ámbito de las plantillas.
     * @return bool True si el envío finalizó correctamente; false en caso de error.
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
     * @return PHPMailer Instancia configurada lista para asignar destinatario, asunto y cuerpo.
     * @throws PHPMailerException Si falla la configuración de remitente u opciones de PHPMailer.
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
     * @param string $toEmail Dirección de correo electrónico a validar.
     * @return void
     * @throws RuntimeException Si la dirección está vacía o no cumple FILTER_VALIDATE_EMAIL.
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
     * @return void
     * @throws RuntimeException Si falta host, puerto válido, credenciales o remitente válido.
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
     * @param string               $filename Nombre del archivo de plantilla dentro de $templatesPath.
     * @param array<string, mixed> $data     Variables extraídas con EXTR_SKIP para la plantilla.
     * @return string Contenido renderizado de la plantilla.
     * @throws RuntimeException Si no existe el archivo de plantilla solicitado.
     * @throws Throwable        Si ocurre una excepción al evaluar la plantilla PHP.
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
     *
     * @param string $configured Valor crudo de MAIL_ENCRYPTION.
     * @param int    $port       Puerto SMTP configurado (465 infiere SMTPS por defecto).
     * @return string Constante de cifrado de PHPMailer o cadena vacía si el cifrado está desactivado.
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
     *
     * @param string $path Ruta relativa dentro de la aplicación.
     * @return string URL absoluta (o relativa al root si APP_URL no está configurada).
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
     *
     * @param string $value Cadena original recibida.
     * @return string Cadena depurada en una única línea.
     */
    private function sanitizeSingleLine(string $value): string
    {
        return trim(str_replace(["\r", "\n"], '', $value));
    }

    /**
     * Registra el fallo de envío en error_log y ManejadorErrores sin exponer contraseñas.
     *
     * @param string         $emailType Tipo de correo que falló.
     * @param string         $toEmail   Correo del destinatario afectado.
     * @param Throwable      $exception Excepción capturada durante la validación o envío.
     * @param PHPMailer|null $mailer    Instancia de PHPMailer para extraer ErrorInfo si existe.
     * @return void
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
     *
     * @param string $message Mensaje de error original.
     * @return string Mensaje con la contraseña reemplazada por '***'.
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
     *
     * @return void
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
     *
     * @param string $key        Nombre de la variable de entorno.
     * @param mixed  $default    Valor por defecto si la variable no está definida.
     * @param bool   $allowEmpty Indica si debe aceptarse una cadena vacía como valor válido.
     * @return mixed Valor resuelto de la variable o $default.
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
