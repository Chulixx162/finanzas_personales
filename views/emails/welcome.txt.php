<?php

declare(strict_types=1);

/**
 * Plantilla en texto plano para el correo de bienvenida.
 *
 * Variables esperadas:
 * @var string $appName
 * @var string $userName
 * @var string $userEmail
 * @var string $loginUrl
 */
?>
Hola <?= $userName ?>,

Gracias por registrarte en <?= $appName ?>. Tu cuenta ha sido creada exitosamente.

Correo registrado: <?= $userEmail ?>

Por tu seguridad, nunca enviamos tu contraseña por correo. Puedes actualizarla en cualquier momento desde tu perfil.

Inicia sesión aquí:
<?= $loginUrl ?>

Saludos,
El equipo de <?= $appName ?>
