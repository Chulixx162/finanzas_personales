<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Session;
use App\Entities\User;
use App\Models\UserModel;
use Throwable;

/**
 * Servicio POO para autenticación, registro, cierre de sesión, control de inactividad y cookie Recordarme.
 *
 * Centraliza las reglas de acceso, validaciones de credenciales, manejo de sesiones seguras
 * y emisión/verificación de cookies firmadas con HMAC-SHA256.
 */
class AuthService
{
    /**
     * Nombre de la cookie persistente para recordar la sesión del usuario.
     *
     * @var string
     */
    public const REMEMBER_COOKIE = 'recordarme';

    /**
     * Vigencia en días de la cookie persistente Recordarme.
     *
     * @var int
     */
    public const REMEMBER_DAYS   = 30;

    /**
     * Modelo de usuarios para consultas y registro en base de datos.
     *
     * @var UserModel
     */
    private UserModel $users;

    /**
     * Servicio de correo electrónico para envío de mensajes transaccionales.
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
     * Inicializa el servicio de autenticación con sus dependencias opcionales.
     *
     * @param UserModel|null   $users       Modelo de usuarios (por defecto instancia nueva).
     * @param callable|null    $mailer      Callback alternativo para el envío de bienvenida.
     * @param MailService|null $mailService Servicio de correo SMTP (se instancia bajo demanda si es null).
     */
    public function __construct(
        ?UserModel $users = null,
        ?callable $mailer = null,
        ?MailService $mailService = null
    ) {
        $this->users       = $users ?? new UserModel();
        $this->mailer      = $mailer;
        $this->mailService = $mailService;
    }

    /**
     * Autentica al usuario por correo y contraseña e inicia la sesión segura.
     *
     * Valida que el correo y la contraseña no estén vacíos, verifica el formato del correo,
     * comprueba el hash de contraseña mediante password_verify(), inicializa la sesión en Auth
     * y gestiona la cookie Recordarme según la preferencia recibida.
     *
     * @param string $emailInput Correo electrónico ingresado por el usuario.
     * @param string $password   Contraseña en texto plano ingresada en el formulario.
     * @param bool   $remember   Indica si debe emitirse la cookie persistente Recordarme.
     * @return array{ok: bool, redirect: string, user: ?User} Resultado de autenticación y ruta de redirección.
     */
    public function login(string $emailInput, string $password, bool $remember = false): array
    {
        $email = strtolower(trim($emailInput));

        if ($email === '' || $password === '') {
            return ['ok' => false, 'redirect' => 'views/auth/login.php?error=campos_vacios', 'user' => null];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'redirect' => 'views/auth/login.php?error=email_invalido', 'user' => null];
        }

        $row = $this->users->findByEmail($email);

        if (!$row || !password_verify($password, (string) ($row['contrasena'] ?? ''))) {
            return ['ok' => false, 'redirect' => 'views/auth/login.php?error=credenciales', 'user' => null];
        }

        $user = User::fromArray($row);
        Auth::login($user->getId(), $user->getName(), $user->getEmail());

        if ($remember) {
            $this->createRememberCookie($user->getId(), (string) $row['contrasena']);
        } else {
            $this->forgetRememberCookie();
        }

        return ['ok' => true, 'redirect' => 'views/users/dashboard.php', 'user' => $user];
    }

    /**
     * Cierra la sesión actual, olvida la cookie Recordarme y envía cabeceras privadas.
     *
     * @return string Ruta de redirección posterior al cierre de sesión.
     */
    public function logout(): string
    {
        $this->forgetRememberCookie();
        Auth::logout();
        Session::sendPrivateHeaders();

        return 'public/index.php';
    }

    /**
     * Registra un nuevo usuario y envía correo de bienvenida si el servicio SMTP está configurado.
     *
     * Valida nombre mínimo de 2 caracteres, formato de correo electrónico, longitud mínima
     * de contraseña (8 caracteres) y coincidencia con la confirmación, aceptación de términos
     * y unicidad del correo electrónico antes de persistir el usuario.
     *
     * @param string $nameInput     Nombre completo ingresado por el usuario.
     * @param string $emailInput    Correo electrónico ingresado por el usuario.
     * @param string $password      Contraseña elegida (mínimo 8 caracteres).
     * @param string $confirm       Confirmación de contraseña para verificar coincidencia.
     * @param bool   $acceptedTerms Indica si el usuario aceptó los términos y condiciones.
     * @return array{ok: bool, redirect: string} Resultado del registro y ruta de redirección.
     */
    public function register(
        string $nameInput,
        string $emailInput,
        string $password,
        string $confirm,
        bool $acceptedTerms
    ): array {
        $name  = trim($nameInput);
        $email = trim($emailInput);

        if ($name === '' || strlen($name) < 2) {
            return ['ok' => false, 'redirect' => 'views/auth/register.php?error=nombre_invalido'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'redirect' => 'views/auth/register.php?error=email_invalido'];
        }

        if (strlen($password) < 8 || $password !== $confirm) {
            return ['ok' => false, 'redirect' => 'views/auth/register.php?error=password_invalida'];
        }

        if (!$acceptedTerms) {
            return ['ok' => false, 'redirect' => 'views/auth/register.php?error=terminos_no_aceptados'];
        }

        if ($this->users->findByEmail($email) !== null) {
            return ['ok' => false, 'redirect' => 'views/auth/register.php?error=email_registrado'];
        }

        if (!$this->users->create($name, $email, $password)) {
            return ['ok' => false, 'redirect' => 'views/auth/register.php?error=error_bd'];
        }

        $this->sendWelcomeEmail($name, $email, $password);

        return ['ok' => true, 'redirect' => 'views/auth/register.php?status=exito'];
    }

    /**
     * Evalúa el estado actual de la sesión o renueva la actividad en keepalive.
     *
     * Valida vigencia de inactividad y autenticación activa (retornando HTTP 401 si expiró o cerró).
     * Para la acción 'keepalive' exige método HTTP POST (HTTP 405 en otro caso) antes de renovar la marca de actividad.
     *
     * @param string $action Acción solicitada ('status' o 'keepalive').
     * @param string $method Método HTTP de la petición actual.
     * @return array{statusCode: int, payload: array<string, mixed>} Código HTTP y carga JSON de estado.
     */
    public function sessionStatus(string $action = 'status', string $method = 'GET'): array
    {
        if (Session::remainingSeconds() <= 0 || !Auth::check()) {
            $reason = Auth::consumeExpiredFlag() ? 'expirada' : 'cerrada';

            return [
                'statusCode' => 401,
                'payload'    => ['activa' => false, 'motivo' => $reason, 'restante' => 0],
            ];
        }

        if ($action === 'keepalive') {
            if (strtoupper($method) !== 'POST') {
                return [
                    'statusCode' => 405,
                    'payload'    => ['activa' => true, 'error' => 'metodo'],
                ];
            }

            Session::touchActivity();
        }

        return [
            'statusCode' => 200,
            'payload'    => [
                'activa'   => true,
                'restante' => Session::remainingSeconds(),
            ],
        ];
    }

    /**
     * Obtiene o genera la clave HMAC para firmar cookies Recordarme.
     *
     * Prioriza la variable de entorno APP_KEY; si no existe, lee storage/app.key o genera
     * una clave criptográfica nueva de 64 caracteres hexadecimales con permisos 0600.
     *
     * @return string Clave secreta empleada para firmar cookies HMAC-SHA256.
     * @throws \Random\RandomException Si el sistema no dispone de fuente criptográfica aleatoria.
     */
    public function rememberKey(): string
    {
        $envKey = (string) (App::env('APP_KEY') ?? (function_exists('app_env') ? app_env('APP_KEY', '') : ''));
        if ($envKey !== '') {
            return $envKey;
        }

        $path = App::basePath('storage/app.key');
        if (is_file($path)) {
            $stored = trim((string) file_get_contents($path));
            if ($stored !== '') {
                return $stored;
            }
        }

        $generated = bin2hex(random_bytes(32));
        @file_put_contents($path, $generated, LOCK_EX);
        @chmod($path, 0600);

        return $generated;
    }

    /**
     * Genera la firma HMAC-SHA256 de la cookie Recordarme vinculada al hash de contraseña.
     *
     * @param int    $userId       Identificador del usuario propietario de la cookie.
     * @param int    $expiresAt    Marca de tiempo Unix de expiración de la cookie.
     * @param string $passwordHash Hash actual de la contraseña del usuario para invalidar al cambiar clave.
     * @return string Firma HMAC-SHA256 en formato hexadecimal.
     */
    public function signRememberCookie(int $userId, int $expiresAt, string $passwordHash): string
    {
        $fingerprint = hash('sha256', $passwordHash);

        return hash_hmac('sha256', $userId . '|' . $expiresAt . '|' . $fingerprint, $this->rememberKey());
    }

    /**
     * Crea y emite la cookie persistente Recordarme firmada para el usuario autenticado.
     *
     * @param int    $userId       Identificador del usuario autenticado.
     * @param string $passwordHash Hash actual de la contraseña del usuario.
     * @return void
     */
    public function createRememberCookie(int $userId, string $passwordHash): void
    {
        $expiresAt = time() + self::REMEMBER_DAYS * 86400;
        $signature = $this->signRememberCookie($userId, $expiresAt, $passwordHash);

        $this->setRememberCookie($userId . '.' . $expiresAt . '.' . $signature, $expiresAt);
    }

    /**
     * Valida una cookie Recordarme y devuelve el usuario si es auténtica.
     *
     * Verifica formato estricto (id.expiración.hmac), vigencia temporal, existencia del usuario
     * y validez de la firma mediante hash_equals(). Si es válida, rota la cookie renovando su vigencia;
     * si es inválida o expiró, la revoca en el navegador.
     *
     * @param string|null $cookieValue Valor crudo de la cookie (si es null se lee de $_COOKIE).
     * @return array<string, mixed>|null Datos del usuario autenticado o null si la cookie es inválida.
     */
    public function authenticateRememberCookie(?string $cookieValue = null): ?array
    {
        $cookie = $cookieValue ?? (string) ($_COOKIE[self::REMEMBER_COOKIE] ?? '');

        if (preg_match('/^(\d{1,10})\.(\d{10})\.([a-f0-9]{64})$/', $cookie, $m) !== 1) {
            if ($cookie !== '') {
                $this->setRememberCookie('', time() - 42000);
            }
            return null;
        }

        $userId    = (int) $m[1];
        $expiresAt = (int) $m[2];
        $signature = $m[3];

        if ($expiresAt < time()) {
            $this->setRememberCookie('', time() - 42000);
            return null;
        }

        $credentials = $this->users->findCredentialsById($userId);
        $user        = $credentials ? $this->users->findById($userId) : null;

        if (
            !$credentials || !$user ||
            !hash_equals($this->signRememberCookie($userId, $expiresAt, (string) $credentials['contrasena']), $signature)
        ) {
            $this->setRememberCookie('', time() - 42000);
            return null;
        }

        $this->createRememberCookie($userId, (string) $credentials['contrasena']);

        return $user;
    }

    /**
     * Elimina la cookie Recordarme del navegador cuando está presente.
     *
     * @return void
     */
    public function forgetRememberCookie(): void
    {
        if (isset($_COOKIE[self::REMEMBER_COOKIE])) {
            $this->setRememberCookie('', time() - 42000);
        }
    }

    /**
     * Emite la cookie Recordarme con atributos de seguridad (HttpOnly, SameSite=Lax y Secure bajo HTTPS).
     *
     * No ejecuta setcookie() si las cabeceras HTTP ya fueron enviadas.
     *
     * @param string $value     Valor de la cookie (o cadena vacía para revocarla).
     * @param int    $expiresAt Marca de tiempo Unix de expiración.
     * @return void
     */
    private function setRememberCookie(string $value, int $expiresAt): void
    {
        if (headers_sent()) {
            return;
        }

        $isHttps = function_exists('app_es_https')
            ? app_es_https()
            : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

        setcookie(self::REMEMBER_COOKIE, $value, [
            'expires'  => $expiresAt,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /**
     * Despacha el correo de bienvenida mediante el mailer inyectado o MailService.
     *
     * Captura cualquier excepción en error_log para no interrumpir el flujo de registro exitoso.
     *
     * @param string $name     Nombre del usuario recién registrado.
     * @param string $email    Correo electrónico del usuario.
     * @param string $password Contraseña proporcionada (solo pasada si se usa mailer personalizado).
     * @return void
     */
    private function sendWelcomeEmail(string $name, string $email, string $password): void
    {
        if ($this->mailer !== null) {
            ($this->mailer)($name, $email, $password);
            return;
        }

        try {
            $mailService = $this->mailService ??= new MailService();
            $mailService->sendWelcomeEmail($email, $name);
        } catch (Throwable $e) {
            error_log('Error al enviar correo de bienvenida: ' . $e->getMessage());
        }
    }
}
