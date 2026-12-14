<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Auth;
use App\Core\Session;
use App\Entities\Usuario;
use App\Models\UserModel;
use Throwable;

/**
 * Servicio POO para autenticación, registro, cierre de sesión, control de inactividad y cookie Recordarme.
 */
class AuthService
{
    public const REMEMBER_COOKIE = 'recordarme';
    public const REMEMBER_DAYS   = 30;

    private UserModel $users;
    private ?MailService $mailService;
    /** @var callable|null */
    private $mailer;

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
     * @return array{ok: bool, redirect: string, user: ?Usuario}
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
     * Cierra la sesión actual, olvida la cookie Recordarme y envía cabeceras privadas.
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
     * @return array{ok: bool, redirect: string}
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
     * @return array{statusCode: int, payload: array<string, mixed>}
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

    public function signRememberCookie(int $userId, int $expiresAt, string $passwordHash): string
    {
        $fingerprint = hash('sha256', $passwordHash);

        return hash_hmac('sha256', $userId . '|' . $expiresAt . '|' . $fingerprint, $this->rememberKey());
    }

    public function createRememberCookie(int $userId, string $passwordHash): void
    {
        $expiresAt = time() + self::REMEMBER_DAYS * 86400;
        $signature = $this->signRememberCookie($userId, $expiresAt, $passwordHash);

        $this->setRememberCookie($userId . '.' . $expiresAt . '.' . $signature, $expiresAt);
    }

    /**
     * Valida una cookie Recordarme y devuelve el usuario si es auténtica.
     *
     * @return array<string, mixed>|null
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

    public function forgetRememberCookie(): void
    {
        if (isset($_COOKIE[self::REMEMBER_COOKIE])) {
            $this->setRememberCookie('', time() - 42000);
        }
    }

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
