<?php
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../models/usersModel.php';
require_once __DIR__ . '/../vendor/autoload.php';

use App\Services\MailService;

// Verificar que la petición llegue por el método POST tradicional
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('views/auth/register.php');
    exit;
}

// Capturar los valores enviados desde $_POST
$nombre   = trim($_POST['name'] ?? '');
$email    = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirm  = $_POST['confirm'] ?? '';
$terms    = isset($_POST['terms']);

// 1. Validaciones del lado del servidor
if (empty($nombre) || strlen($nombre) < 2) {
    redirigir('views/auth/register.php?error=nombre_invalido');
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    redirigir('views/auth/register.php?error=email_invalido');
    exit;
}

if (strlen($password) < 8 || $password !== $confirm) {
    redirigir('views/auth/register.php?error=password_invalida');
    exit;
}

if (!$terms) {
    redirigir('views/auth/register.php?error=terminos_no_aceptados');
    exit;
}

// 2. Verificar disponibilidad de correo mediante el modelo
if (obtener_usuario_por_email($email)) {
    redirigir('views/auth/register.php?error=email_registrado');
    exit;
}

// 3. Ejecutar el registro en la base de datos
$guardado = crear_usuario($nombre, $email, $password);

if ($guardado) {
    // Enviar correo de bienvenida mediante MailService (si falla, queda registrado en el log sin interrumpir el registro)
    $mailService = new MailService();
    $mailService->sendWelcomeEmail($email, $nombre);

    // Redirigir a la vista de éxito o de inicio de sesión
    redirigir('views/auth/register.php?status=exito');
    exit;
} else {
    redirigir('views/auth/register.php?error=error_bd');
    exit;
}