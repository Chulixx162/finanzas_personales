<?php

// Paso 1: la persona escribe su correo y se le envía el enlace.

require_once __DIR__ . '/../config/session.php';
iniciar_sesion_segura();

require_once __DIR__ . '/../models/usersModel.php';
require_once __DIR__ . '/../models/passwordResetModel.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Services\MailService;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  redirigir('views/auth/forgot-password.php');
  exit;
}

// Protección CSRF (el formulario envía el token de la sesión).
$tokenSesion = $_SESSION['csrf_token'] ?? '';
$tokenForm = $_POST['csrf_token'] ?? '';

if ($tokenSesion === '' || !hash_equals($tokenSesion, $tokenForm)) {
  redirigir('views/auth/forgot-password.php?error=csrf');
  exit;
}

$email = strtolower(trim($_POST['email'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  redirigir('views/auth/forgot-password.php?error=email');
  exit;
}

// Respuesta idéntica exista o no el correo (no revela qué correos están registrados).
$destino = 'views/auth/forgot-password.php?status=solicitado';

$usuario = obtener_usuario_por_email($email);

if (!$usuario || empty($usuario['id_usuario'])) {
  redirigir($destino);
  exit;
}

try {
  // app_env() lee las variables de Docker y, si no hay, el archivo .env.
  $appUrl = rtrim((string) app_env('APP_URL', ''), '/');
  $appEnv = (string) app_env('APP_ENV', 'production');

  if ($appUrl === '') {
    error_log('Recuperación: falta APP_URL en .env.');
    redirigir($destino);
    exit;
  }

  // Token aleatorio: se envía por correo; en la BD solo se guarda su hash.
  $token = bin2hex(random_bytes(32));
  $tokenHash = hash('sha256', $token);

  // La expiración (60 min) se calcula dentro de MySQL.
  if (!crear_token_recuperacion((int) $usuario['id_usuario'], $tokenHash, 60)) {
    error_log('Recuperación: no se creó el token (error o límite por hora).');
    redirigir($destino);
    exit;
  }

  $url = $appUrl . '/views/auth/reset-password.php?token=' . $token;

  // Solo en desarrollo: deja el enlace en el log y lo muestra en pantalla.
  if ($appEnv === 'development') {
    error_log('[DEV] Enlace de recuperación: ' . $url);
    $_SESSION['dev_enlace'] = $url;
  }

  $mailService = new MailService();
  $mailService->sendPasswordResetEmail($email, (string) ($usuario['nombre'] ?? ''), $url);
} catch (Throwable $e) {
  // Se registra en el log; la persona siempre ve la respuesta genérica.
  error_log('Error en recuperación de contraseña: ' . $e->getMessage());
  if (class_exists(ManejadorErrores::class)) {
    ManejadorErrores::registrarExcepcion($e, 'Error en recuperación de contraseña');
  }
}

redirigir($destino);
exit;