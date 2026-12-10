<?php
// models/categoriesModel.php
// Adaptador de compatibilidad hacia App\Models\CategoryModel (PDO).

require_once __DIR__ . '/../bootstrap.php';

use App\Models\CategoryModel;

/**
 * Instancia compartida del modelo POO de categorías.
 */
function obtener_modelo_categoria(): CategoryModel
{
    static $model = null;

    if ($model === null) {
        $model = new CategoryModel();
    }

    return $model;
}

function obtenerCategoriasPorUsuario($conn, $user_id): array
{
    return obtener_modelo_categoria()->findAllByUser((int) $user_id);
}

function obtenerCategoriaPorId($conn, $user_id, $categoria_id): ?array
{
    return obtener_modelo_categoria()->findById((int) $user_id, (int) $categoria_id);
}

function crearCategoria($conn, $user_id, $nombre, $descripcion): bool
{
    return obtener_modelo_categoria()->create((int) $user_id, (string) $nombre, (string) $descripcion);
}

function actualizarCategoria($conn, $user_id, $categoria_id, $nombre, $descripcion): bool
{
    return obtener_modelo_categoria()->update((int) $user_id, (int) $categoria_id, (string) $nombre, (string) $descripcion);
}

function eliminarCategoria($conn, $user_id, $categoria_id): bool
{
    return obtener_modelo_categoria()->delete((int) $user_id, (int) $categoria_id);
}

/**
 * Conservado por compatibilidad; PDO libera cursores en el modelo.
 */
function categorias_liberar_resultados($conn): void
{
}

/** Indica si el usuario ya tiene una categoría con ese nombre. */
function categoriaNombreExiste($conn, int $user_id, string $nombre, int $excluir_id = 0): bool
{
    return obtener_modelo_categoria()->nameExists($user_id, $nombre, $excluir_id);
}

/** Cantidad de rubros y movimientos que dependen de la categoría. */
function contarRelacionesCategoria($conn, int $user_id, int $categoria_id): array
{
    return obtener_modelo_categoria()->countRelations($user_id, $categoria_id);
}
