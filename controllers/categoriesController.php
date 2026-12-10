<?php
// controllers/categoriesController.php
// Adaptador procedural hacia App\Controllers\CategoryController (PDO).

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\CategoryController;
use App\Services\CategoryService;

$user_id = requerir_login();
$listado = 'views/categories/index.php';

/** Valida los campos del formulario. Devuelve el código de error o null. */
function validar_categoria(string $nombre, string $descripcion): ?string
{
    return (new CategoryService())->validate($nombre, $descripcion);
}

$categoryController = new CategoryController();
$resultado          = $categoryController->handle(
    $_GET,
    $_POST,
    (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    $user_id
);

$action        = $resultado['action'];
$mensajes      = $resultado['mensajes'];
$aviso         = $resultado['aviso'];
$categorias    = $resultado['categorias'];
$categoriaEdit = $resultado['categoriaEdit'];
