<?php
// login.php (parte superior)
require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../config/session.php';
iniciar_sesion_segura();

$error  = $_GET['error'] ?? '';
$status = $_GET['status'] ?? '';

$error_messages = [
    'email_invalido'      => ['field' => 'email', 'msg' => 'Formato de correo no válido.'],
    'credenciales'        => ['field' => '', 'msg' => 'El correo o la contraseña no son correctos.'],
    'campos_vacios'       => ['field' => '', 'msg' => 'Por favor, completa todos los campos.'],
    'expirada'            => ['field' => '', 'msg' => 'Tu sesión se cerró por 30 minutos de inactividad. Inicia sesión de nuevo.'],
    'csrf_invalido'       => ['field' => '', 'msg' => 'La sesión del formulario expiró. Recarga la página e inténtalo de nuevo.'],
    'demasiados_intentos' => ['field' => '', 'msg' => 'Demasiados intentos fallidos. Espera 15 minutos antes de volver a intentarlo.'],
];

$server_error_field = $error_messages[$error]['field'] ?? '';
$server_error_msg   = $error_messages[$error]['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión · Finanzas</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../../public/css/layout.css">
    <link rel="stylesheet" href="../../public/css/register.css">
    <link rel="stylesheet" href="../../public/css/login.css">
    <link rel="icon" type="image/x-icon" href="../../public/img/icon.webp">
</head>

<body>
    <div class="page">
        <aside class="brand">

            <div class="logo">
                <span class="logo-mark" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none">
                        <rect x="4" y="12" width="4" height="8" rx="1" fill="#fff" />
                        <rect x="10" y="8" width="4" height="12" rx="1" fill="#fff" />
                        <rect x="16" y="4" width="4" height="16" rx="1" fill="#FBBF24" />
                    </svg>
                </span>
                Finanzas
            </div>

            <div class="brand-body">
                <h2>Tu dinero, claro y bajo control.</h2>
                <p>Entra para ver tu saldo, tus movimientos del mes y el avance de tus metas.</p>
                <div class="goal" aria-hidden="true">
                    <div class="goal-row"><span>Meta: Fondo de emergencia</span><span>30%</span></div>
                    <div class="goal-track">
                        <div class="goal-fill" style="width:30%"></div>
                    </div>
                </div>
            </div>
        </aside>

        <main class="panel">
            <div class="card">
                <form id="login-form" action="../../controllers/authController.php" method="POST" novalidate>
                    <?= \App\Core\Csrf::inputField() ?>
                    <h1>Inicia sesión</h1>
                    <p class="sub">Qué bueno verte de nuevo.</p>

                    <?php if ($status === 'restablecido'): ?>
                        <p class="notice notice-success" role="status">
                            Tu contraseña fue actualizada. Ya puedes iniciar sesión.
                        </p>
                    <?php endif; ?>

                    <p class="form-error" id="form-error" role="alert" hidden></p>

                    <div class="field">
                        <label for="email">Correo electrónico</label>
                        <input id="email" name="email" type="email" autocomplete="email" required>
                        <p class="error" id="email-error" role="alert"></p>
                    </div>

                    <div class="field">
                        <label for="password">Contraseña</label>
                        <div class="input-wrap">
                            <input id="password" name="password" type="password" autocomplete="current-password" required>
                            <button type="button" class="toggle" data-target="password" aria-label="Mostrar contraseña" aria-pressed="false">Mostrar</button>
                        </div>
                        <p class="error" id="password-error" role="alert"></p>
                    </div>


                    <div class="login-options">

                        <label class="check">
                            <input type="checkbox" name="remember">
                            <span>Recordarme</span>
                        </label>

                        <a href="forgot-password.php" class="forgot-password">
                            ¿Olvidaste tu contraseña?
                        </a>

                    </div>


                    <button type="submit" class="submit" id="submit">Iniciar sesión</button>

                    <a class="btn-secondary" href="../../public/index.php">Volver al inicio</a>

                    <p class="login">¿Aún no tienes cuenta? <a href="register.php">Crear cuenta</a></p>

                </form>
            </div>
        </main>
    </div>
    <?php require __DIR__ . '/../layouts/footer.php'; ?>

    <script>
        window.SERVER_DATA = <?= json_encode([
                                    'errorField'   => $server_error_field,
                                    'errorMessage' => $server_error_msg,
                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
    <script src="../../public/js/login.js"></script>
</body>

</html>