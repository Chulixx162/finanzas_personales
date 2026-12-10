<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Session;
use App\Services\DashboardService;

/**
 * Controlador POO para el panel principal (dashboard) y sus datos de gráficos.
 */
class DashboardController
{
    private DashboardService $service;

    public function __construct(?DashboardService $service = null)
    {
        $this->service = $service ?? new DashboardService();
    }

    /**
     * Valida la sesión/usuario y devuelve los datos del dashboard y gráficos.
     *
     * @return array<string, mixed>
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
     * @return array<string, mixed>
     */
    public function chartData(?int $userId = null): array
    {
        $data = $this->index($userId);

        return $data['datosGraficos'];
    }
}
