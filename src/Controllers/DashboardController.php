<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Session;
use App\Services\DashboardService;

/**
 * Controlador POO para el panel principal (dashboard) y sus datos de gráficos.
 *
 * Atiende el adaptador `controllers/dashboardController.php` para la vista `views/users/dashboard.php`.
 */
class DashboardController
{
    /**
     * Servicio de agregación de métricas, resumen financiero y datos de gráficos.
     *
     * @var DashboardService
     */
    private DashboardService $service;

    /**
     * Inicializa el controlador con el servicio del dashboard.
     *
     * @param ?DashboardService $service Servicio de dashboard (opcional, se instancia por defecto).
     */
    public function __construct(?DashboardService $service = null)
    {
        $this->service = $service ?? new DashboardService();
    }

    /**
     * Valida la sesión/usuario y devuelve los datos del dashboard y gráficos.
     *
     * Ruta/Acción: `GET views/users/dashboard.php` (vía `controllers/dashboardController.php`).
     * Validaciones: exige usuario autenticado (`$userId` o {@see Auth::requireAuth()}) y comprueba que el
     * usuario exista en base de datos; si no existe, cierra sesión y ejecuta `$onInvalidUser` o redirige al login.
     * Responsabilidades: sincroniza `user_nombre` y `user_email` en sesión y construye el resumen del panel.
     *
     * @param ?int      $userId        ID del usuario autenticado (opcional).
     * @param ?callable $onInvalidUser Callback opcional a ejecutar si el usuario no existe en base de datos.
     * @return array<string, mixed> Datos agregados del dashboard y series para gráficos.
     *
     * @throws \RuntimeException Si el usuario no existe en base de datos y se proporciona `$onInvalidUser`,
     *                           o si falla la consulta subyacente.
     */
    public function index(?int $userId = null, ?callable $onInvalidUser = null): array
    {
        $resolvedUserId = $userId ?? Auth::requireAuth();
        $user           = $this->service->findUser($resolvedUserId);

        if (!$user) {
            Auth::logout();

            if ($onInvalidUser !== null) {
                $onInvalidUser();
                throw new \RuntimeException('Usuario no encontrado en base de datos.');
            }

            if (function_exists('redirigir')) {
                redirigir('views/auth/login.php?error=sesion');
            }

            header('Location: /views/auth/login.php?error=sesion');
            exit;
        }

        Session::set('user_nombre', $user['nombre']);
        Session::set('user_email', $user['correo']);

        return $this->service->buildDashboardData($resolvedUserId);
    }

    /**
     * Devuelve únicamente los datos preparados para los gráficos del dashboard.
     *
     * Ruta/Acción: obtención de series de gráficos para el panel del usuario autenticado.
     * Validaciones: delega la autenticación y verificación de usuario en {@see index()}.
     *
     * @param ?int $userId ID del usuario autenticado (opcional).
     * @return array<string, mixed> Subconjunto `datosGraficos` generado por el servicio del dashboard.
     *
     * @throws \RuntimeException Si falla la autenticación o la validación del usuario en {@see index()}.
     */
    public function chartData(?int $userId = null): array
    {
        $data = $this->index($userId);

        return $data['datosGraficos'];
    }
}
