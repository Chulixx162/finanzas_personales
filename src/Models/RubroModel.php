<?php

declare(strict_types=1);

namespace App\Models;

use Throwable;

/**
 * Modelo POO (PDO) para CRUD de rubros, totales de movimientos y consulta de cupo presupuestal.
 */
class RubroModel extends BaseModel
{
    /**
     * Lista todos los rubros del usuario con su categoría y totales de ingresos/gastos.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAllByUser(int $userId): array
    {
        $sql = "
            SELECT
                r.id_rubro,
                r.nombre AS rubro,
                r.monto_proyectado,
                r.fecha_inicio,
                r.fecha_fin,
                c.id_categoria,
                c.nombre AS categoria,
                COALESCE(SUM(CASE WHEN m.tipo = 'ingreso' THEN m.monto ELSE 0 END), 0) AS total_ingresos,
                COALESCE(SUM(CASE WHEN m.tipo = 'gasto' THEN m.monto ELSE 0 END), 0) AS total_gastos
            FROM rubros r
            INNER JOIN categorias c ON c.id_categoria = r.id_categoria
            LEFT JOIN movimientos m ON m.id_rubro = r.id_rubro
            WHERE c.id_usuario = ?
            GROUP BY
                r.id_rubro,
                r.nombre,
                r.monto_proyectado,
                r.fecha_inicio,
                r.fecha_fin,
                c.id_categoria,
                c.nombre
            ORDER BY c.nombre, r.nombre
        ";

        try {
            return $this->query($sql, [$userId]);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Obtiene un rubro por su ID verificando pertenencia al usuario.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $userId, int $rubroId): ?array
    {
        $sql = '
            SELECT r.id_rubro, r.id_categoria, r.nombre, r.monto_proyectado, r.fecha_inicio, r.fecha_fin
            FROM rubros r
            INNER JOIN categorias c ON r.id_categoria = c.id_categoria
            WHERE r.id_rubro = ? AND c.id_usuario = ?
        ';

        try {
            return $this->queryOne($sql, [$rubroId, $userId]);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Obtiene las categorías del usuario para poblar selectores.
     *
     * @return array<int, array{id_categoria: int|string, nombre: string}>
     */
    public function getCategoriesForSelect(int $userId): array
    {
        $sql = 'SELECT id_categoria, nombre FROM categorias WHERE id_usuario = ? ORDER BY nombre ASC';

        try {
            return $this->query($sql, [$userId]);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Crea un nuevo rubro validando que la categoría pertenezca al usuario.
     */
    public function create(
        int $userId,
        int $categoryId,
        string $name,
        float $projectedAmount,
        string $startDate,
        string $endDate
    ): bool {
        $sql = '
            INSERT INTO rubros (id_categoria, nombre, monto_proyectado, fecha_inicio, fecha_fin)
            SELECT c.id_categoria, ?, ?, ?, ?
            FROM categorias c
            WHERE c.id_categoria = ? AND c.id_usuario = ?
        ';

        try {
            return $this->executeAffected($sql, [$name, $projectedAmount, $startDate, $endDate, $categoryId, $userId]) === 1;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Actualiza un rubro existente perteneciente al usuario.
     */
    public function update(
        int $userId,
        int $rubroId,
        int $categoryId,
        string $name,
        float $projectedAmount,
        string $startDate,
        string $endDate
    ): bool {
        $existing = $this->findById($userId, $rubroId);
        if ($existing === null) {
            return false;
        }

        try {
            // Verifica también que la nueva categoría pertenezca al usuario.
            $ownsCategory = $this->queryScalar(
                'SELECT 1 FROM categorias WHERE id_categoria = ? AND id_usuario = ? LIMIT 1',
                [$categoryId, $userId]
            );

            if ($ownsCategory === null) {
                return false;
            }

            $sql = '
                UPDATE rubros
                SET id_categoria = ?, nombre = ?, monto_proyectado = ?, fecha_inicio = ?, fecha_fin = ?
                WHERE id_rubro = ?
            ';

            return $this->execute($sql, [$categoryId, $name, $projectedAmount, $startDate, $endDate, $rubroId]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Elimina un rubro verificando previamente que no tenga movimientos asociados.
     *
     * @return array{success: bool, message?: string}
     */
    public function delete(int $userId, int $rubroId): array
    {
        $existing = $this->findById($userId, $rubroId);
        if ($existing === null) {
            return ['success' => false, 'message' => 'El rubro no existe o no tienes permisos.'];
        }

        try {
            $totalMovs = (int) ($this->queryScalar('SELECT COUNT(*) AS total FROM movimientos WHERE id_rubro = ?', [$rubroId]) ?? 0);

            if ($totalMovs > 0) {
                return [
                    'success' => false,
                    'message' => 'No se puede eliminar un rubro con movimientos asociados.',
                ];
            }

            if ($this->execute('DELETE FROM rubros WHERE id_rubro = ?', [$rubroId])) {
                return ['success' => true];
            }
        } catch (Throwable $e) {
            // El error queda registrado en BaseModel::logError().
        }

        return ['success' => false, 'message' => 'Error al procesar la eliminación en la base de datos.'];
    }

    /**
     * Obtiene el presupuesto mensual del usuario y la lista cruda de sus rubros activos (excluyendo uno opcional).
     *
     * @return array{presupuesto: ?float, rawRubros: array<int, array<string, mixed>>}
     */
    public function getBudgetAndRubrosRaw(int $userId, int $excludeRubroId = 0): array
    {
        $budget    = null;
        $rawRubros = [];

        try {
            $budgetValue = $this->queryScalar('SELECT presupuesto_mensual FROM usuarios WHERE id_usuario = ?', [$userId]);
            if ($budgetValue !== null) {
                $budget = (float) $budgetValue;
            }

            $rawRubros = $this->query(
                '
                SELECT r.monto_proyectado, r.fecha_inicio, r.fecha_fin
                FROM rubros r
                INNER JOIN categorias c ON c.id_categoria = r.id_categoria
                WHERE c.id_usuario = ? AND r.id_rubro <> ?
                ',
                [$userId, $excludeRubroId]
            );
        } catch (Throwable $e) {
            // El error queda registrado en BaseModel::logError().
        }

        return [
            'presupuesto' => $budget,
            'rawRubros'   => $rawRubros,
        ];
    }
}
