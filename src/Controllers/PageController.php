<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;

/**
 * Controlador POO para páginas públicas, legales y vistas adaptadas.
 */
class PageController extends Controller
{
    public function home(): void
    {
        $this->redirect('public/index.php');
    }

    public function terms(): void
    {
        $this->render('legal/terms_of_use');
    }

    public function privacy(): void
    {
        $this->render('legal/privacy_policies');
    }
}
