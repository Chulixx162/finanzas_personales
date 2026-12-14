<?php

declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;
use Throwable;

/**
 * Modelo POO (PDO) para CRUD de rubros, totales de movimientos y consulta de cupo presupuestal.
 *
 * Opera sobre las tablas `rubros`, `categorias`, `movimientos` y `usuarios`.
 */
class RubroModel extends BaseModel
{
    /**
     * Lista todos los rubros del usuario con su categoría y totales mensuales de ingresos y gastos
     * dentro de la vigencia de cada rubro.
     *
     * Consulta las tablas `rubros`, `categorias` y `movimientos`.
     *
     * @param int                    $userId Identificador del usuario propietario.
     * @param DateTimeImmutable|null $today  Fecha de referencia opcional para determinar el mes actual.
     * @return array<int, array<string, mixed>> Lista de rubros ordenados por categoría y nombre.
     */
    public function findAllByUser(int $userId, ?DateTimeImmutable $today = null): array
    {
        $now        = $today ?? new DateTimeImmutable('today');
        $monthStart = $now->modify('first day of this month')->format('Y-m-d');
        $monthEnd   = $now->modify('first day of next month')->format('Y-m-d');

        $sql = "
            SELECT
                r.id_rubro,
                r.nombre AS rubro,
                r.monto_proyectado,
                r.fecha_inicio,
                r.fecha_fin,
                c.id_categoria,
                c.nombre AS categoria,
                COALESCE(SUM(CASE
                    WHEN m.tipo = 'ingreso'
                     AND m.fecha >= ?
                     AND m.fecha < ?
                     AND DATE(m.fecha) BETWEEN r.fecha_inicio AND r.fecha_fin
                    THEN m.monto ELSE 0 END), 0) AS total_ingresos,
                COALESCE(SUM(CASE
                    WHEN m.tipo = 'gasto'
                     AND m.fecha >= ?
                     AND m.fecha < ?
                     AND DATE(m.fecha) BETWEEN r.fecha_inicio AND r.fecha_fin
                    THEN m.monto ELSE 0 END), 0) AS total_gastos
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
            return $this->query($sql, [$monthStart, $monthEnd, $monthStart, $monthEnd, $userId]);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Obtiene un rubro por su ID verificando que pertenezca al usuario.
     *
     * Consulta las tablas `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @param int $rubroId Identificador del rubro a consultar.
     * @return array<string, mixed>|null Datos del rubro o null si no existe o no pertenece al usuario.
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
     * Obtiene las categorías del usuario ordenadas alfabéticamente para poblar selectores.
     *
     * Consulta la tabla `categorias`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @return array<int, array{id_categoria: int|string, nombre: string}> Lista de categorías del usuario.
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
     *
     * Inserta en la tabla `rubros` comprobando propiedad en la tabla `categorias`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @param int $categoryId Identificador de la categoría asociada.
     * @param string $name Nombre del rubro.
     * @param float $projectedAmount Monto proyectado para el rubro.
     * @param string $startDate Fecha de inicio de vigencia (`YYYY-MM-DD`).
     * @param string $endDate Fecha de fin de vigencia (`YYYY-MM-DD`).
     * @return bool True si se insertó exactamente un registro; false en caso contrario o error.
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
     * Actualiza un rubro existente perteneciente al usuario y valida la propiedad de la nueva categoría.
     *
     * Consulta la tabla `categorias` y actualiza la tabla `rubros`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @param int $rubroId Identificador del rubro a actualizar.
     * @param int $categoryId Identificador de la categoría asignada.
     * @param string $name Nuevo nombre del rubro.
     * @param float $projectedAmount Nuevo monto proyectado.
     * @param string $startDate Nueva fecha de inicio (`YYYY-MM-DD`).
     * @param string $endDate Nueva fecha de fin (`YYYY-MM-DD`).
     * @return bool True si la actualización se realizó correctamente; false en caso contrario o error.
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
     * Elimina un rubro verificando previamente su pertenencia y que no tenga movimientos asociados.
     *
     * Consulta la tabla `movimientos` y elimina en la tabla `rubros`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @param int $rubroId Identificador del rubro a eliminar.
     * @return array{success: bool, message?: string} Resultado de la operación con mensaje descriptivo en caso de fallo.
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
     * Obtiene el presupuesto mensual del usuario y la lista cruda de sus rubros (excluyendo uno opcional).
     *
     * Consulta las tablas `usuarios`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario propietario.
     * @param int $excludeRubroId Identificador de un rubro a excluir (por ejemplo, al editarlo; 0 si no aplica).
     * @return array{presupuesto: ?float, rawRubros: array<int, array<string, mixed>>} Presupuesto mensual vigente y rubros crudos del usuario.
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
