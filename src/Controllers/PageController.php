<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

/**
 * Controlador POO para páginas públicas, legales y vistas adaptadas.
 *
 * Diseñado para ser despachado mediante {@see \App\Core\Router} en rutas públicas sin requerir autenticación.
 */
class PageController extends Controller
{
    /**
     * Redirige la ruta de inicio hacia el punto de entrada público de la aplicación.
     *
     * Ruta/Acción: `GET /` (página principal pública).
     * Validaciones: ninguna (acceso público sin sesión requerida).
     * Responsabilidades: ejecuta redirección HTTP 302 hacia `public/index.php`.
     *
     * @return void
     */
    public function home(): void
    {
        $this->redirect('public/index.php');
    }

    /**
     * Renderiza la página legal de términos y condiciones de uso.
     *
     * Ruta/Acción: `GET /terms` (vista `legal/terms_of_use`).
     * Validaciones: ninguna (acceso público).
     * Responsabilidades: carga la plantilla `views/legal/terms_of_use.php` mediante {@see render()}.
     *
     * @return void
     *
     * @throws \RuntimeException Si no se encuentra la vista `legal/terms_of_use`.
     */
    public function terms(): void
    {
        $this->render('legal/terms_of_use');
    }

    /**
     * Renderiza la página legal de políticas de privacidad.
     *
     * Ruta/Acción: `GET /privacy` (vista `legal/privacy_policies`).
     * Validaciones: ninguna (acceso público).
     * Responsabilidades: carga la plantilla `views/legal/privacy_policies.php` mediante {@see render()}.
     *
     * @return void
     *
     * @throws \RuntimeException Si no se encuentra la vista `legal/privacy_policies`.
     */
    public function privacy(): void
    {
        $this->render('legal/privacy_policies');
    }
}
