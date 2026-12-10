<?php

declare(strict_types=1);

/**
 * Plantilla en texto plano para el correo de recuperación de contraseña.
 *
 * Variables esperadas:
 * @var string $appName
 * @var string $userName
 * @var string $resetLink
 * @var int $expirationMinutes
 */
?>
Hola <?= $userName ?>,

Recibimos una solicitud para restablecer la contraseña de tu cuenta en <?= $appName ?>.

Para crear una nueva contraseña abre este enlace seguro:
<?= $resetLink ?>

Aviso de seguridad y expiración:
- Este enlace vence en <?= $expirationMinutes ?> minutos y solo puede usarse una vez.
- Si no solicitaste este cambio, ignora este mensaje: tu contraseña permanecerá sin cambios.
- Nunca compartas este enlace con terceros.

Saludos,
El equipo de <?= $appName ?>
