<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para CRUD y validaciones de categorías por usuario.
 */
class CategoryModel extends BaseModel
{
    /**
     * Lista todas las categorías del usuario ordenadas de la más reciente a la más antigua.
     *
     * @return array<int, array{id: int, nombre: string, descripcion: string}>
     */
    public function findAllByUser(int $userId): array
    {
        $sql = 'SELECT id_categoria AS id, nombre, descripcion FROM categorias WHERE id_usuario = ? ORDER BY id_categoria DESC';

        try {
            $rows = $this->query($sql, [$userId]);

            return array_map(static fn(array $row): array => [
                'id'          => (int) $row['id'],
                'nombre'      => (string) $row['nombre'],
                'descripcion' => (string) ($row['descripcion'] ?? ''),
            ], $rows);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Obtiene una categoría específica verificando que pertenezca al usuario.
     *
     * @return array{id: int, nombre: string, descripcion: string}|null
     */
    public function findById(int $userId, int $categoryId): ?array
    {
        $sql = 'SELECT id_categoria AS id, nombre, descripcion FROM categorias WHERE id_categoria = ? AND id_usuario = ?';

        try {
            $row = $this->queryOne($sql, [$categoryId, $userId]);

            if ($row === null) {
                return null;
            }

            return [
                'id'          => (int) $row['id'],
                'nombre'      => (string) $row['nombre'],
                'descripcion' => (string) ($row['descripcion'] ?? ''),
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Crea una nueva categoría para el usuario.
     */
    public function create(int $userId, string $name, string $description): bool
    {
        $sql = 'INSERT INTO categorias (id_usuario, nombre, descripcion) VALUES (?, ?, ?)';

        try {
            return $this->execute($sql, [$userId, $name, $description]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Actualiza el nombre y descripción de una categoría perteneciente al usuario.
     */
    public function update(int $userId, int $categoryId, string $name, string $description): bool
    {
        $sql = 'UPDATE categorias SET nombre = ?, descripcion = ? WHERE id_categoria = ? AND id_usuario = ?';

        try {
            return $this->execute($sql, [$name, $description, $categoryId, $userId]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Elimina una categoría perteneciente al usuario.
     */
    public function delete(int $userId, int $categoryId): bool
    {
        $sql = 'DELETE FROM categorias WHERE id_categoria = ? AND id_usuario = ?';

        try {
            return $this->execute($sql, [$categoryId, $userId]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Indica si el usuario ya tiene otra categoría con ese nombre.
     */
    public function nameExists(int $userId, string $name, int $excludeId = 0): bool
    {
        try {
            $row = $this->callProcedureOne('sp_categoria_nombre_existe', [$userId, $name, $excludeId]);

            return ((int) ($row['total'] ?? 0)) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Cuenta cuántos rubros y movimientos dependen de la categoría.
     *
     * @return array{rubros: int, movimientos: int}
     */
    public function countRelations(int $userId, int $categoryId): array
    {
        $relations = ['rubros' => 0, 'movimientos' => 0];

        try {
            $row = $this->callProcedureOne('sp_contar_relaciones_categoria', [$userId, $categoryId]);

            if ($row !== null) {
                $relations['rubros']      = (int) ($row['rubros'] ?? 0);
                $relations['movimientos'] = (int) ($row['movimientos'] ?? 0);
            }
        } catch (Throwable $e) {
            // El error queda registrado en BaseModel::logError().
        }

        return $relations;
    }
}
