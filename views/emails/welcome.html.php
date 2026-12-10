<?php

declare(strict_types=1);

/**
 * Plantilla HTML para el correo de bienvenida.
 *
 * Variables esperadas:
 * @var string $appName
 * @var string $userName
 * @var string $userEmail
 * @var string $loginUrl
 * @var int|string $year
 */
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin: 0; padding: 0; background-color: #F5F3FF; font-family: 'Plus Jakarta Sans', Arial, sans-serif; -webkit-font-smoothing: antialiased;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #F5F3FF; padding: 40px 10px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 520px; background-color: #FFFFFF; border-radius: 12px; border: 1px solid #E4DFF7; box-shadow: 0 10px 25px -5px rgba(30, 27, 75, 0.05); overflow: hidden;">
                    <tr>
                        <td style="background-color: #1E1B4B; padding: 32px 40px; text-align: center; background-image: linear-gradient(135deg, #1E1B4B 0%, #5B21B6 100%);">
                            <h1 style="margin: 0; color: #FFFFFF; font-size: 24px; font-weight: 800; letter-spacing: -0.5px;">
                                <?= $e($appName) ?> <span style="color: #FBBF24;">.</span>
                            </h1>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 40px 40px 32px 40px;">
                            <h2 style="margin: 0 0 16px 0; color: #1F1B3A; font-size: 20px; font-weight: 700; line-height: 1.3;">
                                ¡Cuenta creada exitosamente!
                            </h2>

                            <p style="margin: 0 0 16px 0; color: #5B5580; font-size: 15px; line-height: 1.6;">
                                Hola <strong style="color: #1F1B3A;"><?= $e($userName) ?></strong>,
                            </p>

                            <p style="margin: 0 0 24px 0; color: #5B5580; font-size: 15px; line-height: 1.6;">
                                Gracias por registrarte en <strong><?= $e($appName) ?></strong>. Tu cuenta ya está activa y lista para que organices tus ingresos, gastos y metas financieras.
                            </p>

                            <div style="background-color: #F5F3FF; border: 1px solid #E4DFF7; border-radius: 8px; padding: 20px; margin-bottom: 24px;">
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                    <tr>
                                        <td style="color: #5B5580; font-size: 14px;">
                                            <strong>Correo registrado:</strong>
                                        </td>
                                        <td style="color: #1F1B3A; font-size: 14px; font-weight: 600; text-align: right;">
                                            <?= $e($userEmail) ?>
                                        </td>
                                    </tr>
                                </table>
                            </div>

                            <div style="background-color: #EDE9FE; border-left: 4px solid #6D28D9; border-radius: 6px; padding: 14px 16px; margin-bottom: 28px;">
                                <p style="margin: 0; color: #5B21B6; font-size: 13px; line-height: 1.5; font-weight: 600;">
                                    Por tu seguridad, nunca compartimos tu contraseña por correo. Puedes actualizarla en cualquier momento desde los ajustes de tu perfil.
                                </p>
                            </div>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin: 0 0 12px 0;">
                                <tr>
                                    <td align="center">
                                        <a href="<?= $e($loginUrl) ?>" target="_blank" style="display: inline-block; background-color: #6D28D9; color: #FFFFFF; font-size: 15px; font-weight: 600; text-decoration: none; padding: 14px 28px; border-radius: 8px; box-shadow: 0 4px 12px rgba(109, 40, 217, 0.25); text-align: center;">
                                            Iniciar sesión ahora
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 0 40px;">
                            <div style="border-top: 1px solid #E4DFF7;"></div>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding: 24px 40px; background-color: #FFFFFF; text-align: center;">
                            <p style="margin: 0 0 8px 0; color: #5B5580; font-size: 12px; line-height: 1.4;">
                                Este correo fue generado automáticamente por <strong><?= $e($appName) ?></strong>. Por favor, no respondas a este mensaje.
                            </p>
                            <p style="margin: 0; color: #C4B5FD; font-size: 11px;">
                                &copy; <?= $e($year) ?> <?= $e($appName) ?>. Todos los derechos reservados.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
