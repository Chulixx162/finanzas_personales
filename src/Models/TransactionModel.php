<?php

declare(strict_types=1);

namespace App\Models;

use App\Entities\Ingreso;
use App\Entities\Movimiento;
use DateTimeImmutable;
use Throwable;

/**
 * Modelo POO (PDO) para la gestión de movimientos financieros (ingresos y gastos).
 *
 * Instancia entidades Ingreso y Gasto (subclases de Movimiento), valida pertenencia
 * de rubros al usuario y evalúa alertas de presupuesto mensual.
 */
class TransactionModel extends BaseModel
{
    /**
     * Lista de identificadores de periodo aceptados en el filtro de movimientos.
     *
     * @var array<int, string>
     */
    public const PERIODOS_VALIDOS = ['all', 'today', 'last_7', 'last_30', 'this_month', 'last_month', 'custom'];

    /**
     * Porcentaje de consumo del presupuesto mensual a partir del cual se emite alerta preventiva.
     *
     * @var int
     */
    public const UMBRAL_ALERTA_PRESUPUESTO = 80;

    /**
     * Obtiene las categorías del usuario para el filtro del historial.
     *
     * Consulta la tabla `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array<int, array<string, mixed>> Listado de categorías ordenadas alfabéticamente.
     */
    public function getCategoriesForFilter(int $userId): array
    {
        $sql = 'SELECT id_categoria, nombre
                FROM categorias
                WHERE id_usuario = ?
                ORDER BY nombre ASC';

        try {
            return $this->query($sql, [$userId]);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Obtiene los rubros del usuario para poblar el selector en formularios.
     *
     * Consulta las tablas `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return array<int, array<string, mixed>> Listado de rubros con su categoría asociada.
     */
    public function getRubrosForSelect(int $userId): array
    {
        $sql = 'SELECT r.id_rubro, r.nombre AS rubro_nombre, c.nombre AS categoria_nombre
                FROM rubros r
                INNER JOIN categorias c ON r.id_categoria = c.id_categoria
                WHERE c.id_usuario = ?
                ORDER BY c.nombre ASC, r.nombre ASC';

        try {
            return $this->query($sql, [$userId]);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Verifica si un rubro pertenece a alguna categoría del usuario indicado.
     *
     * Consulta las tablas `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param int $rubroId Identificador del rubro a validar.
     * @return bool True si el rubro pertenece al usuario, false en caso contrario.
     */
    public function rubroBelongsToUser(int $userId, int $rubroId): bool
    {
        if ($userId <= 0 || $rubroId <= 0) {
            return false;
        }

        $sql = 'SELECT 1
                FROM rubros r
                INNER JOIN categorias c ON r.id_categoria = c.id_categoria
                WHERE r.id_rubro = ? AND c.id_usuario = ?
                LIMIT 1';

        try {
            return $this->queryScalar($sql, [$rubroId, $userId]) !== null;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Lista los movimientos filtrados del usuario junto con rubro, categoría
     * y la entidad polimórfica Ingreso/Gasto instanciada.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param array<string, mixed> $filters Filtros opcionales (`desde`, `hasta`, `tipo`, `categoria`).
     * @return array<int, array<string, mixed>> Lista de movimientos con la clave `entidad` instanciada.
     */
    public function getFiltered(int $userId, array $filters = []): array
    {
        $sql = 'SELECT m.id_movimiento, m.id_rubro, m.tipo, m.monto, m.fecha, m.descripcion,
                       r.nombre AS rubro_nombre, c.nombre AS categoria_nombre
                FROM movimientos m
                INNER JOIN rubros r ON m.id_rubro = r.id_rubro
                INNER JOIN categorias c ON r.id_categoria = c.id_categoria
                WHERE c.id_usuario = ?';

        $params = [$userId];

        if (!empty($filters['desde'])) {
            $sql     .= ' AND m.fecha >= ?';
            $params[] = (string) $filters['desde'] . ' 00:00:00';
        }

        if (!empty($filters['hasta'])) {
            $sql     .= ' AND m.fecha < DATE_ADD(?, INTERVAL 1 DAY)';
            $params[] = (string) $filters['hasta'];
        }

        if (!empty($filters['tipo']) && in_array($filters['tipo'], [Movimiento::TIPO_INGRESO, Movimiento::TIPO_GASTO], true)) {
            $sql     .= ' AND m.tipo = ?';
            $params[] = (string) $filters['tipo'];
        }

        if (!empty($filters['categoria'])) {
            $sql     .= ' AND c.id_categoria = ?';
            $params[] = (int) $filters['categoria'];
        }

        $sql .= ' ORDER BY m.fecha DESC, m.id_movimiento DESC';

        try {
            $rows = $this->query($sql, $params);
        } catch (Throwable $e) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['entidad'] = Movimiento::fromArray($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * Devuelve el historial filtrado como lista de objetos Ingreso/Gasto.
     *
     * Delega en `getFiltered()` consultando las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param array<string, mixed> $filters Filtros opcionales (`desde`, `hasta`, `tipo`, `categoria`).
     * @return array<int, Movimiento> Lista de entidades `Movimiento` (`Ingreso` o `Gasto`).
     */
    public function getEntitiesFiltered(int $userId, array $filters = []): array
    {
        return array_map(
            static fn (array $row): Movimiento => $row['entidad'],
            $this->getFiltered($userId, $filters)
        );
    }

    /**
     * Obtiene un movimiento del usuario por su ID (con entidad Ingreso/Gasto).
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param int $movementId Identificador del movimiento buscado.
     * @return array<string, mixed>|null Datos del movimiento con la entidad instanciada o null si no existe.
     */
    public function findById(int $userId, int $movementId): ?array
    {
        if ($userId <= 0 || $movementId <= 0) {
            return null;
        }

        $sql = 'SELECT m.id_movimiento, m.id_rubro, m.tipo, m.monto, m.fecha, m.descripcion,
                       r.nombre AS rubro_nombre, c.nombre AS categoria_nombre
                FROM movimientos m
                INNER JOIN rubros r ON m.id_rubro = r.id_rubro
                INNER JOIN categorias c ON r.id_categoria = c.id_categoria
                WHERE m.id_movimiento = ? AND c.id_usuario = ?
                LIMIT 1';

        try {
            $row = $this->queryOne($sql, [$movementId, $userId]);
        } catch (Throwable $e) {
            return null;
        }

        if ($row === null) {
            return null;
        }

        $row['entidad'] = Movimiento::fromArray($row);

        return $row;
    }

    /**
     * Obtiene la entidad Ingreso/Gasto de un movimiento del usuario por su ID.
     *
     * Delega en `findById()` consultando las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param int $movementId Identificador del movimiento buscado.
     * @return Movimiento|null Entidad `Ingreso` o `Gasto`, o null si no existe.
     */
    public function findEntityById(int $userId, int $movementId): ?Movimiento
    {
        $row = $this->findById($userId, $movementId);

        return $row !== null ? $row['entidad'] : null;
    }

    /**
     * Inserta un movimiento (Ingreso o Gasto) validando que el rubro pertenezca al usuario.
     *
     * Valida pertenencia sobre `rubros` y `categorias` (vía `rubroBelongsToUser()`) e inserta en la tabla `movimientos`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param Movimiento $movimiento Entidad `Ingreso` o `Gasto` a persistir.
     * @return bool True si el movimiento se insertó correctamente, false en caso contrario.
     */
    public function create(int $userId, Movimiento $movimiento): bool
    {
        if (!$this->rubroBelongsToUser($userId, $movimiento->getIdRubro())) {
            return false;
        }

        $sql = 'INSERT INTO movimientos (id_rubro, tipo, monto, fecha, descripcion)
                VALUES (?, ?, ?, ?, ?)';

        try {
            return $this->execute($sql, [
                $movimiento->getIdRubro(),
                $movimiento->getTipo(),
                $movimiento->getMonto(),
                $movimiento->getFecha()->format('Y-m-d H:i:s'),
                $movimiento->getDescripcion() ?? '',
            ]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Actualiza un movimiento existente verificando pertenencia del movimiento y del rubro al usuario.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias` (vía `findById()` y `rubroBelongsToUser()`)
     * y actualiza la tabla `movimientos`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param Movimiento $movimiento Entidad `Ingreso` o `Gasto` con ID y nuevos valores.
     * @return bool True si la actualización fue exitosa, false en caso contrario.
     */
    public function update(int $userId, Movimiento $movimiento): bool
    {
        $movementId = $movimiento->getIdMovimiento();

        if ($movementId === null || $this->findById($userId, $movementId) === null) {
            return false;
        }

        if (!$this->rubroBelongsToUser($userId, $movimiento->getIdRubro())) {
            return false;
        }

        $sql = 'UPDATE movimientos
                SET id_rubro = ?, tipo = ?, monto = ?, fecha = ?, descripcion = ?
                WHERE id_movimiento = ?
                  AND id_rubro IN (
                      SELECT r2.id_rubro
                      FROM rubros r2
                      INNER JOIN categorias c2 ON r2.id_categoria = c2.id_categoria
                      WHERE c2.id_usuario = ?
                  )';

        try {
            return $this->execute($sql, [
                $movimiento->getIdRubro(),
                $movimiento->getTipo(),
                $movimiento->getMonto(),
                $movimiento->getFecha()->format('Y-m-d H:i:s'),
                $movimiento->getDescripcion() ?? '',
                $movementId,
                $userId,
            ]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Resume totales de una lista de movimientos usando polimorfismo de Ingreso/Gasto.
     *
     * No realiza consultas a la base de datos.
     *
     * @param array<int, array<string, mixed>|Movimiento> $movimientos Lista de arreglos asociativos o entidades `Movimiento`.
     * @return array{total: int, ingresos: float, gastos: float, saldo: float} Conteo y totales redondeados a 2 decimales.
     * @throws \InvalidArgumentException Si algún elemento en formato arreglo no puede convertirse mediante `Movimiento::fromArray()`.
     */
    public function summarize(array $movimientos): array
    {
        $ingresos = 0.0;
        $gastos   = 0.0;
        $saldo    = 0.0;

        foreach ($movimientos as $item) {
            $entidad = match (true) {
                $item instanceof Movimiento                      => $item,
                isset($item['entidad']) && $item['entidad'] instanceof Movimiento => $item['entidad'],
                default                                          => Movimiento::fromArray($item),
            };

            if ($entidad instanceof Ingreso) {
                $ingresos += $entidad->getMonto();
            } else {
                $gastos += $entidad->getMonto();
            }

            $saldo += $entidad->calcularImpactoBalance();
        }

        return [
            'total'    => count($movimientos),
            'ingresos' => round($ingresos, 2),
            'gastos'   => round($gastos, 2),
            'saldo'    => round($saldo, 2),
        ];
    }

    /**
     * Evalúa el nivel de alerta del presupuesto mensual comparando el gasto del mes actual
     * contra `usuarios.presupuesto_mensual`.
     *
     * Consulta la tabla `usuarios` (vía `getCurrentMonthlyBudget()`) y las tablas `movimientos`,
     * `rubros` y `categorias` (vía `getCurrentMonthExpenses()`).
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param DateTimeImmutable|null $today Fecha de referencia opcional para calcular el mes actual.
     * @return array{nivel: string, gastado: float, presupuesto: float, porcentaje: float, disponible: float} Estado de alerta presupuestal.
     */
    public function evaluateBudgetAlert(int $userId, ?DateTimeImmutable $today = null): array
    {
        $alerta = [
            'nivel'       => 'sin_presupuesto',
            'gastado'     => 0.0,
            'presupuesto' => 0.0,
            'porcentaje'  => 0.0,
            'disponible'  => 0.0,
        ];

        $presupuesto = $this->getCurrentMonthlyBudget($userId);

        if ($presupuesto === null || $presupuesto <= 0.0) {
            return $alerta;
        }

        $gastado = $this->getCurrentMonthExpenses($userId, $today);

        $alerta['gastado']     = $gastado;
        $alerta['presupuesto'] = $presupuesto;
        $alerta['porcentaje']  = ($gastado / $presupuesto) * 100;
        $alerta['disponible']  = max(0.0, $presupuesto - $gastado);

        if (round($gastado * 100) > round($presupuesto * 100)) {
            $alerta['nivel'] = 'excedido';
        } elseif (round($gastado * 100, 2) > round($presupuesto * self::UMBRAL_ALERTA_PRESUPUESTO, 2)) {
            $alerta['nivel'] = 'aviso';
        } else {
            $alerta['nivel'] = 'ok';
        }

        return $alerta;
    }

    /**
     * Genera los parámetros de URL para la alerta visual cuando un gasto del mes actual
     * supera el 80 % o el 100 % del presupuesto mensual.
     *
     * Delega en `evaluateBudgetAlert()` consultando las tablas `usuarios`, `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param Movimiento $movimiento Movimiento recién registrado o actualizado.
     * @param DateTimeImmutable|null $today Fecha de referencia opcional para determinar el mes actual.
     * @return string Cadena de parámetros query (`&excede=1...` o `&alerta80=1...`) o cadena vacía si no aplica alerta.
     */
    public function budgetAlertQueryParams(int $userId, Movimiento $movimiento, ?DateTimeImmutable $today = null): string
    {
        $now = $today ?? new DateTimeImmutable();

        if (
            $movimiento->getTipo() !== Movimiento::TIPO_GASTO ||
            $movimiento->getFecha()->format('Y-m') !== $now->format('Y-m')
        ) {
            return '';
        }

        $alerta = $this->evaluateBudgetAlert($userId, $now);

        if (!in_array($alerta['nivel'], ['aviso', 'excedido'], true)) {
            return '';
        }

        return ($alerta['nivel'] === 'excedido' ? '&excede=1' : '&alerta80=1')
            . '&gastado=' . (int) round($alerta['gastado'])
            . '&presupuesto=' . (int) round($alerta['presupuesto'])
            . '&porcentaje=' . number_format($alerta['porcentaje'], 1, '.', '');
    }

    /**
     * Normaliza y valida los filtros GET del historial de movimientos.
     *
     * No realiza consultas a la base de datos.
     *
     * @param array<string, mixed> $input Datos crudos de entrada (por ejemplo, parámetros GET).
     * @param array<int, array<string, mixed>> $categories Categorías válidas del usuario para validar `categoria`.
     * @return array{periodo: string, desde: string, hasta: string, tipo: string, categoria: int, error: string} Filtros normalizados.
     */
    public function normalizeFilters(array $input, array $categories = []): array
    {
        $filters = [
            'periodo'   => 'all',
            'desde'     => '',
            'hasta'     => '',
            'tipo'      => '',
            'categoria' => 0,
            'error'     => '',
        ];

        $tipo = is_string($input['tipo'] ?? null) ? $input['tipo'] : '';
        if (in_array($tipo, [Movimiento::TIPO_INGRESO, Movimiento::TIPO_GASTO], true)) {
            $filters['tipo'] = $tipo;
        }

        $categoryId = (int) ($input['categoria'] ?? 0);
        $validIds   = array_map('intval', array_column($categories, 'id_categoria'));
        if ($categoryId > 0 && in_array($categoryId, $validIds, true)) {
            $filters['categoria'] = $categoryId;
        }

        $periodo = is_string($input['periodo'] ?? null) ? $input['periodo'] : '';
        if (!in_array($periodo, self::PERIODOS_VALIDOS, true)) {
            $periodo = (!empty($input['desde']) || !empty($input['hasta'])) ? 'custom' : 'all';
        }
        $filters['periodo'] = $periodo;

        $hoy = new DateTimeImmutable('today');

        switch ($periodo) {
            case 'today':
                $filters['desde'] = $hoy->format('Y-m-d');
                $filters['hasta'] = $hoy->format('Y-m-d');
                break;

            case 'last_7':
                $filters['desde'] = $hoy->modify('-6 days')->format('Y-m-d');
                $filters['hasta'] = $hoy->format('Y-m-d');
                break;

            case 'last_30':
                $filters['desde'] = $hoy->modify('-29 days')->format('Y-m-d');
                $filters['hasta'] = $hoy->format('Y-m-d');
                break;

            case 'this_month':
                $filters['desde'] = $hoy->modify('first day of this month')->format('Y-m-d');
                $filters['hasta'] = $hoy->modify('last day of this month')->format('Y-m-d');
                break;

            case 'last_month':
                $filters['desde'] = $hoy->modify('first day of last month')->format('Y-m-d');
                $filters['hasta'] = $hoy->modify('last day of last month')->format('Y-m-d');
                break;

            case 'custom':
                $desde = $this->validateFilterDate($input['desde'] ?? '');
                $hasta = $this->validateFilterDate($input['hasta'] ?? '');

                if ((!empty($input['desde']) && $desde === '') || (!empty($input['hasta']) && $hasta === '')) {
                    $filters['error'] = 'Una de las fechas no es válida. Usa el formato día/mes/año.';
                    break;
                }

                if ($desde !== '' && $hasta !== '' && $desde > $hasta) {
                    $filters['error'] = 'La fecha "Desde" no puede ser posterior a la fecha "Hasta".';
                    break;
                }

                $filters['desde'] = $desde;
                $filters['hasta'] = $hasta;
                break;
        }

        return $filters;
    }

    /**
     * Indica si hay al menos un filtro activo aplicado.
     *
     * No realiza consultas a la base de datos.
     *
     * @param array<string, mixed> $filters Arreglo de filtros normalizados.
     * @return bool True si existe algún criterio de filtrado activo.
     */
    public function hasActiveFilters(array $filters): bool
    {
        return ($filters['desde'] ?? '') !== ''
            || ($filters['hasta'] ?? '') !== ''
            || ($filters['tipo'] ?? '') !== ''
            || (int) ($filters['categoria'] ?? 0) > 0;
    }

    /**
     * Valida una fecha de filtro en formato `Y-m-d`.
     *
     * No realiza consultas a la base de datos.
     *
     * @param mixed $value Valor recibido como fecha de filtro.
     * @return string Fecha válida en formato `Y-m-d` o cadena vacía si es inválida.
     */
    public function validateFilterDate(mixed $value): string
    {
        if (!is_string($value) || $value === '') {
            return '';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return ($date && $date->format('Y-m-d') === $value) ? $value : '';
    }

    /**
     * Convierte una fecha de formulario (`Y-m-d\TH:i`, `Y-m-d H:i[:s]`) a `Y-m-d H:i:s`.
     *
     * No realiza consultas a la base de datos.
     *
     * @param mixed $value Cadena de fecha y hora enviada desde el formulario.
     * @return string|null Fecha normalizada en formato `Y-m-d H:i:s` o null si es inválida.
     */
    public function normalizeMovementDate(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $clean = trim(str_replace('T', ' ', $value));

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $clean);

            if ($date && $date->format($format) === $clean) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        return null;
    }

    /**
     * Obtiene el presupuesto mensual configurado para el usuario.
     *
     * Consulta la tabla `usuarios`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @return float|null Presupuesto mensual o null si no está definido o ocurre un error.
     */
    private function getCurrentMonthlyBudget(int $userId): ?float
    {
        $sql = 'SELECT presupuesto_mensual FROM usuarios WHERE id_usuario = ? LIMIT 1';

        try {
            $value = $this->queryScalar($sql, [$userId]);

            return $value !== null ? (float) $value : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * Calcula el total de gastos del usuario acumulados en el mes actual.
     *
     * Consulta las tablas `movimientos`, `rubros` y `categorias`.
     *
     * @param int $userId Identificador del usuario autenticado.
     * @param DateTimeImmutable|null $today Fecha de referencia opcional para determinar el mes actual.
     * @return float Total gastado durante el mes (0.0 si no hay gastos o ocurre un error).
     */
    private function getCurrentMonthExpenses(int $userId, ?DateTimeImmutable $today = null): float
    {
        $now   = $today ?? new DateTimeImmutable('today');
        $start = $now->modify('first day of this month')->format('Y-m-d 00:00:00');
        $end   = $now->modify('first day of next month')->format('Y-m-d 00:00:00');

        $sql = "SELECT COALESCE(SUM(m.monto), 0) AS total_gastado
                FROM movimientos m
                INNER JOIN rubros r ON r.id_rubro = m.id_rubro
                INNER JOIN categorias c ON c.id_categoria = r.id_categoria
                WHERE c.id_usuario = ?
                  AND m.tipo = 'gasto'
                  AND m.fecha >= ?
                  AND m.fecha < ?";

        try {
            return (float) ($this->queryScalar($sql, [$userId, $start, $end]) ?? 0.0);
        } catch (Throwable $e) {
            return 0.0;
        }
    }
}
