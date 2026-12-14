<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\RateLimiter;
use App\Core\Session;
use App\Entities\Usuario;
use App\Models\UserModel;
use Throwable;

/**
 * Servicio POO para autenticación, registro, cierre de sesión, control de inactividad y cookie «Recordarme».
 *
 * Centraliza la validación de formularios y credenciales, la gestión de sesión segura
 * mediante Auth y Session, la firma/verificación HMAC-SHA256 de cookies persistentes
 * y el envío de correos de bienvenida.
 */
class AuthService
{
    /**
     * Nombre de la cookie persistente «Recordarme».
     *
     * @var string
     */
    public const REMEMBER_COOKIE = 'recordarme';

    /**
     * Cantidad de días de vigencia de la cookie «Recordarme».
     *
     * @var int
     */
    public const REMEMBER_DAYS   = 30;

    /**
     * Máximo de intentos fallidos de inicio de sesión permitidos por ventana temporal.
     *
     * @var int
     */
    public const MAX_LOGIN_ATTEMPTS = 5;

    /**
     * Duración de la ventana de bloqueo por intentos fallidos en segundos (15 minutos).
     *
     * @var int
     */
    public const LOGIN_WINDOW_SECONDS = 900;

    /**
     * Modelo de persistencia y consulta de usuarios.
     *
     * @var UserModel
     */
    private UserModel $users;

    /**
     * Servicio de correo electrónico para envíos de bienvenida.
     *
     * @var MailService|null
     */
    private ?MailService $mailService;

    /**
     * Callback opcional para el envío personalizado de correos (útil en pruebas).
     *
     * @var callable|null
     */
    private $mailer;

    /**
     * Limitador de tasa para mitigar intentos de fuerza bruta en el inicio de sesión.
     *
     * @var RateLimiter
     */
    private RateLimiter $rateLimiter;

    /**
     * Inicializa el servicio de autenticación con sus dependencias opcionales.
     *
     * @param UserModel|null   $users       Modelo de usuarios (por defecto instancia nueva).
     * @param callable|null    $mailer      Callback personalizado para envío de correo de bienvenida.
     * @param MailService|null $mailService Servicio SMTP de correo (se instancia bajo demanda si es null).
     * @param RateLimiter|null $rateLimiter Limitador de tasa opcional (útil para inyección en pruebas).
     */
    public function __construct(
        ?UserModel $users = null,
        ?callable $mailer = null,
        ?MailService $mailService = null,
        ?RateLimiter $rateLimiter = null
    ) {
        $this->users       = $users ?? new UserModel();
        $this->mailer      = $mailer;
        $this->mailService = $mailService;
        $this->rateLimiter = $rateLimiter ?? new RateLimiter();
    }

    /**
     * Autentica al usuario por correo y contraseña e inicia la sesión segura.
     *
     * Normaliza el correo, valida campos obligatorios y formato de email,
     * verifica la contraseña contra el hash almacenado con password_verify(),
     * registra la sesión en Auth::login() y crea o elimina la cookie «Recordarme».
     *
     * @param string $emailInput Correo electrónico ingresado por el usuario.
     * @param string $password   Contraseña en texto plano ingresada en el formulario.
     * @param bool   $remember   Indica si se debe emitir la cookie persistente «Recordarme».
     * @return array{ok: bool, redirect: string, user: ?Usuario} Resultado de la autenticación, ruta de redirección y entidad Usuario.
     * @throws \Random\RandomException Si falla la generación criptográfica de la clave HMAC al crear la cookie.
     */
    public function login(string $emailInput, string $password, bool $remember = false, ?string $clientIp = null): array
    {
        $email = strtolower(trim($emailInput));

        if ($email === '' || $password === '') {
            return ['ok' => false, 'redirect' => 'views/auth/login.php?error=campos_vacios', 'user' => null];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'redirect' => 'views/auth/login.php?error=email_invalido', 'user' => null];
        }

        $ip           = $clientIp ?? (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
        $throttleKey  = 'login|' . $email . '|' . $ip;

        if ($this->rateLimiter->tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS, self::LOGIN_WINDOW_SECONDS)) {
            return ['ok' => false, 'redirect' => 'views/auth/login.php?error=demasiados_intentos', 'user' => null];
        }

        $row = $this->users->findByEmail($email);

        if (!$row || !password_verify($password, (string) ($row['contrasena'] ?? ''))) {
            $this->rateLimiter->hit($throttleKey, self::LOGIN_WINDOW_SECONDS);

            return ['ok' => false, 'redirect' => 'views/auth/login.php?error=credenciales', 'user' => null];
        }

        $this->rateLimiter->clear($throttleKey);

        $user   = Usuario::fromArray($row);
        $userId = (int) $user->getIdUsuario();
        Auth::login($userId, $user->getNombre(), $user->getCorreo());

        if ($remember) {
            $this->createRememberCookie($userId, $user->getContrasena());
        } else {
            $this->forgetRememberCookie();
        }

        return ['ok' => true, 'redirect' => 'views/users/dashboard.php', 'user' => $user];
    }

    /**
     * Cierra la sesión actual, olvida la cookie «Recordarme» y envía cabeceras privadas.
     *
     * @return string Ruta relativa de redirección tras el cierre de sesión.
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
     * Valida nombre no vacío (mínimo 2 caracteres), formato de correo electrónico,
     * longitud mínima de contraseña (8 caracteres) y coincidencia con su confirmación,
     * aceptación de términos, unicidad del correo en BD y persistencia del registro.
     *
     * @param string $nameInput     Nombre completo ingresado por el usuario.
     * @param string $emailInput    Correo electrónico ingresado por el usuario.
     * @param string $password      Contraseña en texto plano.
     * @param string $confirm       Confirmación de contraseña.
     * @param bool   $acceptedTerms Indica si el usuario aceptó los términos y condiciones.
     * @return array{ok: bool, redirect: string} Estado del registro y ruta de redirección con el código de resultado.
     */
    public function register(
        string $nameInput,
        string $emailInput,
        string $password,
        string $confirm,
        bool $acceptedTerms
    ): array {
        $name  = trim($nameInput);
        $email = strtolower(trim($emailInput));

        $nameLength = mb_strlen($name, 'UTF-8');
        if ($name === '' || $nameLength < 2 || $nameLength > 50) {
            return ['ok' => false, 'redirect' => 'views/auth/register.php?error=nombre_invalido'];
        }

        if (mb_strlen($email, 'UTF-8') > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'redirect' => 'views/auth/register.php?error=email_invalido'];
        }

        if (strlen($password) < 8 || strlen($password) > 72 || $password !== $confirm) {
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
     * Verifica tiempo restante de inactividad y autenticación activa en Auth::check().
     * Cuando la acción es 'keepalive', exige método HTTP POST y actualiza la marca
     * de actividad mediante Session::touchActivity().
     *
     * @param string $action Acción solicitada ('status' o 'keepalive').
     * @param string $method Método HTTP de la petición actual.
     * @return array{statusCode: int, payload: array<string, mixed>} Código HTTP y carga JSON de estado de sesión.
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
     * Obtiene o genera la clave HMAC para firmar cookies «Recordarme».
     *
     * Prioriza la variable de entorno APP_KEY, luego el archivo storage/app.key
     * y en última instancia genera y persiste una clave aleatoria de 256 bits.
     *
     * @return string Clave secreta empleada para la firma HMAC.
     * @throws \Random\RandomException Si falla random_bytes() al generar una nueva clave.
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
     * Genera la firma HMAC-SHA256 vinculada al usuario, expiración y huella de contraseña.
     *
     * @param int    $userId       Identificador del usuario.
     * @param int    $expiresAt    Marca de tiempo Unix de expiración.
     * @param string $passwordHash Hash de contraseña actual del usuario.
     * @return string Firma hexadecimal SHA-256 de 64 caracteres.
     * @throws \Random\RandomException Si es necesario generar la clave HMAC y falla random_bytes().
     */
    public function signRememberCookie(int $userId, int $expiresAt, string $passwordHash): string
    {
        $fingerprint = hash('sha256', $passwordHash);

        return hash_hmac('sha256', $userId . '|' . $expiresAt . '|' . $fingerprint, $this->rememberKey());
    }

    /**
     * Crea y envía la cookie persistente «Recordarme» firmada para el usuario.
     *
     * @param int    $userId       Identificador del usuario autenticado.
     * @param string $passwordHash Hash de contraseña actual del usuario.
     * @return void
     * @throws \Random\RandomException Si falla la generación de la clave HMAC al firmar.
     */
    public function createRememberCookie(int $userId, string $passwordHash): void
    {
        $expiresAt = time() + self::REMEMBER_DAYS * 86400;
        $signature = $this->signRememberCookie($userId, $expiresAt, $passwordHash);

        $this->setRememberCookie($userId . '.' . $expiresAt . '.' . $signature, $expiresAt);
    }

    /**
     * Valida una cookie «Recordarme» y devuelve el usuario si es auténtica.
     *
     * Comprueba el formato del token, vigencia temporal, existencia del usuario
     * y validez de la firma en tiempo constante (hash_equals). Si es válida,
     * rota la cookie extendiendo su expiración; si falla, la invalida.
     *
     * @param string|null $cookieValue Valor crudo de la cookie (si es null se lee de $_COOKIE).
     * @return array<string, mixed>|null Datos del usuario autenticado o null si la cookie es inválida/expirada.
     * @throws \Random\RandomException Si falla la generación de la clave HMAC al verificar o rotar la cookie.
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
     * Elimina la cookie «Recordarme» del navegador si se encuentra presente.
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
     * Emite la cookie «Recordarme» con atributos de seguridad (HttpOnly, SameSite=Lax y Secure en HTTPS).
     *
     * @param string $value     Valor serializado del token o cadena vacía para revocar.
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
     * Envía el correo de bienvenida mediante el callback inyectado o MailService.
     *
     * Registra cualquier excepción en error_log sin interrumpir el flujo de registro.
     *
     * @param string $name     Nombre del usuario registrado.
     * @param string $email    Correo electrónico destino.
     * @param string $password Contraseña proporcionada al registrarse (pasada al mailer personalizado si existe).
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
