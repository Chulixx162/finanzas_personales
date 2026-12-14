<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RubroModel;
use DateTimeImmutable;

/**
 * Cálculo y validación del cupo mensual del presupuesto frente a los rubros asignados.
 *
 * Evalúa la superposición temporal de rubros por meses calendario para garantizar que
 * la suma proyectada en ningún mes vigente exceda el presupuesto mensual del usuario.
 */
class RubroQuotaService
{
    /**
     * Modelo de rubros para consultar presupuesto del usuario y rangos asignados.
     *
     * @var RubroModel
     */
    private RubroModel $model;

    /**
     * Inicializa el servicio de cupo de rubros.
     *
     * @param RubroModel|null $model Modelo de rubros (por defecto instancia nueva).
     */
    public function __construct(?RubroModel $model = null)
    {
        $this->model = $model ?? new RubroModel();
    }

    /**
     * Convierte una fecha 'YYYY-MM-DD' en índice entero de mes (año * 12 + mes).
     *
     * Valida formato prefijado 'YYYY-MM-DD' y existencia real de la fecha en calendario.
     *
     * @param string $date Fecha en formato 'YYYY-MM-DD'.
     * @return int|null Índice entero de mes o null si la fecha no es válida.
     */
    public function monthIndex(string $date): ?int
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m) !== 1) {
            return null;
        }

        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return ((int) $m[1] * 12) + (int) $m[2];
    }

    /**
     * Índice del mes actual (o el de la fecha dada).
     *
     * @param DateTimeImmutable|null $today Fecha de referencia opcional.
     * @return int Índice entero del mes (año * 12 + mes).
     */
    public function currentMonth(?DateTimeImmutable $today = null): int
    {
        $now = $today ?? new DateTimeImmutable('today');

        return ((int) $now->format('Y') * 12) + (int) $now->format('n');
    }

    /**
     * Formatea un monto en pesos colombianos.
     *
     * @param float|int|string $value Valor numérico a formatear.
     * @return string Monto formateado con prefijo '$' y separadores de miles.
     */
    public function formatPesos(float|int|string $value): string
    {
        return '$' . number_format((float) $value, 0, ',', '.');
    }

    /**
     * Obtiene el presupuesto mensual del usuario y sus rubros mapeados a rangos de meses.
     *
     * @param int $userId         Identificador del usuario autenticado.
     * @param int $excludeRubroId Identificador de un rubro a excluir del cálculo (útil al editar).
     * @return array{presupuesto: ?float, rubros: array<int, array{ini: int, fin: int, monto: float}>} Presupuesto vigente y rubros normalizados por índice mensual.
     */
    public function getQuota(int $userId, int $excludeRubroId = 0): array
    {
        $raw   = $this->model->getBudgetAndRubrosRaw($userId, $excludeRubroId);
        $items = [];

        foreach ($raw['rawRubros'] as $row) {
            $ini = $this->monthIndex((string) $row['fecha_inicio']);
            $fin = $this->monthIndex((string) $row['fecha_fin']);
            if ($ini === null || $fin === null) {
                continue;
            }

            $items[] = [
                'ini'   => $ini,
                'fin'   => $fin,
                'monto' => (float) $row['monto_proyectado'],
            ];
        }

        return [
            'presupuesto' => $raw['presupuesto'],
            'rubros'      => $items,
        ];
    }

    /**
     * Cupo disponible para asignar en el rango [ini, fin] sin exceder el presupuesto mensual.
     *
     * @param array{presupuesto: ?float, rubros: array<int, array{ini: int, fin: int, monto: float}>} $quota      Estructura de presupuesto y rubros del usuario.
     * @param int                                                                                      $startMonth Índice mensual de inicio del periodo evaluado.
     * @param int                                                                                      $endMonth   Índice mensual de fin del periodo evaluado.
     * @param int|null                                                                                 $fromMonth  Mes mínimo desde el cual aplicar control de cupo (por defecto mes actual).
     * @return float Cupo máximo disponible para el rango (INF si todo el rango es anterior a $fromMonth).
     */
    public function available(array $quota, int $startMonth, int $endMonth, ?int $fromMonth = null): float
    {
        $from  = $fromMonth ?? $this->currentMonth();
        $start = max($startMonth, $from);

        if ($endMonth < $start) {
            return INF;
        }

        $checkpoints = [$start];
        foreach ($quota['rubros'] as $r) {
            if ($r['ini'] > $start && $r['ini'] <= $endMonth) {
                $checkpoints[] = $r['ini'];
            }
        }

        $maxOthers = 0.0;
        foreach ($checkpoints as $month) {
            $sum = 0.0;
            foreach ($quota['rubros'] as $r) {
                if ($r['ini'] <= $month && $month <= $r['fin']) {
                    $sum += $r['monto'];
                }
            }
            $maxOthers = max($maxOthers, $sum);
        }

        return (float) $quota['presupuesto'] - $maxOthers;
    }

    /**
     * Máximo asignado por los rubros en algún mes desde el mes actual en adelante.
     *
     * @param array{presupuesto: ?float, rubros: array<int, array{ini: int, fin: int, monto: float}>} $quota     Estructura de presupuesto y rubros del usuario.
     * @param int|null                                                                                 $fromMonth Mes mínimo a considerar (por defecto mes actual).
     * @return float Monto máximo acumulado simultáneamente en un mes vigente o futuro.
     */
    public function maxAllocated(array $quota, ?int $fromMonth = null): float
    {
        $from = $fromMonth ?? $this->currentMonth();
        $max  = 0.0;

        foreach ($quota['rubros'] as $a) {
            if ($a['fin'] < $from) {
                continue;
            }

            $month = max($a['ini'], $from);
            $sum   = 0.0;
            foreach ($quota['rubros'] as $r) {
                if ($r['ini'] <= $month && $month <= $r['fin']) {
                    $sum += $r['monto'];
                }
            }

            $max = max($max, $sum);
        }

        return $max;
    }

    /**
     * Valida que crear o editar un rubro no exceda el cupo mensual del presupuesto.
     * Devuelve null si es válido o el mensaje de error descriptivo si supera el cupo.
     *
     * Verifica validez de fechas (inicio <= fin), permite reducciones o acotamientos de un
     * rubro existente, exige presupuesto mensual definido y comprueba que el monto no supere
     * el cupo disponible del periodo.
     *
     * @param int                       $userId       Identificador del usuario autenticado.
     * @param float                     $amount       Monto proyectado a asignar al rubro.
     * @param string                    $startDate    Fecha de inicio en formato 'YYYY-MM-DD'.
     * @param string                    $endDate      Fecha de fin en formato 'YYYY-MM-DD'.
     * @param array<string, mixed>|null $currentRubro Datos actuales del rubro si se trata de una edición.
     * @param int|null                  $fromMonth    Mes base de control opcional.
     * @return string|null Mensaje de error de validación o null si el cupo es válido.
     */
    public function validateAgainstBudget(
        int $userId,
        float $amount,
        string $startDate,
        string $endDate,
        ?array $currentRubro = null,
        ?int $fromMonth = null
    ): ?string {
        $ini = $this->monthIndex($startDate);
        $fin = $this->monthIndex($endDate);

        if ($ini === null || $fin === null || $fin < $ini) {
            return 'Las fechas del rubro no son válidas.';
        }

        // Mantener o reducir un rubro existente siempre está permitido.
        if ($currentRubro !== null) {
            $oIni = $this->monthIndex((string) $currentRubro['fecha_inicio']);
            $oFin = $this->monthIndex((string) $currentRubro['fecha_fin']);

            if (
                $oIni !== null && $oFin !== null
                && $amount <= (float) $currentRubro['monto_proyectado'] + 0.005
                && $ini >= $oIni
                && $fin <= $oFin
            ) {
                return null;
            }
        }

        $excludeId = $currentRubro !== null ? (int) $currentRubro['id_rubro'] : 0;
        $quota     = $this->getQuota($userId, $excludeId);

        if ($quota['presupuesto'] === null) {
            return 'Primero define tu presupuesto mensual en «Historial de Presupuesto» para poder asignar rubros.';
        }

        $available = $this->available($quota, $ini, $fin, $fromMonth);

        if ($amount > $available + 0.005) {
            return 'Este rubro supera tu presupuesto mensual de ' . $this->formatPesos($quota['presupuesto'])
                . '. Para ese periodo solo te quedan ' . $this->formatPesos(max(0.0, $available)) . ' por asignar.';
        }

        return null;
    }

    /**
     * Calcula el estado general del cupo mensual del usuario para la vista.
     *
     * @param int      $userId     Identificador del usuario autenticado.
     * @param int|null $monthIndex Índice mensual a evaluar (por defecto el mes actual).
     * @return array{presupuesto: ?float, asignado: float, disponible: float, porcentaje: float, alcanzado: bool} Resumen numérico y porcentual del cupo.
     */
    public function getQuotaStatus(int $userId, ?int $monthIndex = null): array
    {
        $quota     = $this->getQuota($userId);
        $budget    = $quota['presupuesto'];
        $month     = $monthIndex ?? $this->currentMonth();
        $allocated = 0.0;

        foreach ($quota['rubros'] as $r) {
            if ($r['ini'] <= $month && $month <= $r['fin']) {
                $allocated += $r['monto'];
            }
        }

        $defined = $budget !== null && $budget > 0;

        return [
            'presupuesto' => $budget,
            'asignado'    => $allocated,
            'disponible'  => $defined ? max(0.0, $budget - $allocated) : 0.0,
            'porcentaje'  => $defined ? round(($allocated / $budget) * 100, 1) : 0.0,
            'alcanzado'   => $defined && ($allocated + 0.005) >= $budget,
        ];
    }

    /**
     * Mensaje explicativo cuando se alcanza el 100 % del presupuesto mensual asignado.
     *
     * @param array{presupuesto: ?float, asignado: float} $status Estado actual del cupo obtenido de getQuotaStatus().
     * @return string Mensaje informativo formateado con los montos asignados y presupuestados.
     */
    public function limitReachedMessage(array $status): string
    {
        return 'Ya alcanzaste el límite de tu presupuesto mensual: '
            . $this->formatPesos($status['asignado']) . ' de ' . $this->formatPesos($status['presupuesto'] ?? 0)
            . ' asignados a rubros. Para crear otro, sube tu presupuesto en «Presupuestos» '
            . 'o reduce o elimina un rubro existente.';
    }

    /**
     * Porcentaje gastado respecto al monto proyectado del rubro.
     *
     * @param array<string, mixed> $rubro Fila del rubro con claves 'monto_proyectado' y 'total_gastos'.
     * @return float Porcentaje de ejecución redondeado a 1 decimal.
     */
    public function usagePercentage(array $rubro): float
    {
        $amount   = (float) ($rubro['monto_proyectado'] ?? 0);
        $expenses = (float) ($rubro['total_gastos'] ?? 0);

        if ($amount <= 0) {
            return $expenses > 0 ? 100.0 : 0.0;
        }

        return round(($expenses / $amount) * 100, 1);
    }

    /**
     * Genera el JSON de cupo consumido por public/js/rubros.js en crear/editar.
     *
     * @param int                       $userId       Identificador del usuario autenticado.
     * @param array<string, mixed>|null $currentRubro Datos del rubro en edición (para excluirlo del cálculo base).
     * @return string Cadena JSON con presupuesto, rubros activos, mes actual y datos del rubro editado.
     */
    public function buildFrontendQuotaJson(int $userId, ?array $currentRubro = null): string
    {
        $excludeId = $currentRubro !== null ? (int) $currentRubro['id_rubro'] : 0;
        $quota     = $this->getQuota($userId, $excludeId);
        $actual    = null;

        if ($currentRubro !== null) {
            $ini = $this->monthIndex((string) $currentRubro['fecha_inicio']);
            $fin = $this->monthIndex((string) $currentRubro['fecha_fin']);
            if ($ini !== null && $fin !== null) {
                $actual = [
                    'ini'   => $ini,
                    'fin'   => $fin,
                    'monto' => (float) $currentRubro['monto_proyectado'],
                ];
            }
        }

        return (string) json_encode([
            'presupuesto' => $quota['presupuesto'],
            'rubros'      => $quota['rubros'],
            'mesActual'   => $this->currentMonth(),
            'actual'      => $actual,
        ]);
    }
}
