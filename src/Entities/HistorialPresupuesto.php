<?php

declare(strict_types=1);

namespace App\Entities;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Entidad de dominio que representa un cambio en el presupuesto mensual de un usuario.
 *
 * Corresponde a la tabla `historial_presupuesto` en database/schema.sql.
 */
class HistorialPresupuesto
{
    /**
     * Identificador único del registro de historial (null si aún no ha sido persistido).
     *
     * @var int|null
     */
    private ?int $idHistorial = null;

    /**
     * Identificador del usuario propietario del presupuesto.
     *
     * @var int
     */
    private int $idUsuario;

    /**
     * Monto del presupuesto mensual previo al cambio.
     *
     * @var float
     */
    private float $presupuestoAnterior;

    /**
     * Monto del presupuesto mensual posterior al cambio.
     *
     * @var float
     */
    private float $presupuestoNuevo;

    /**
     * Fecha y hora en que se registró el cambio de presupuesto.
     *
     * @var DateTimeImmutable
     */
    private DateTimeImmutable $fechaCambio;

    /**
     * Construye una instancia validada de HistorialPresupuesto.
     *
     * @param int $idUsuario Identificador del usuario.
     * @param float $presupuestoAnterior Valor anterior del presupuesto (>= 0).
     * @param float $presupuestoNuevo Valor nuevo del presupuesto (>= 0).
     * @param DateTimeInterface|string|null $fechaCambio Fecha del cambio o null para usar la actual.
     * @param int|null $idHistorial Identificador existente o null para nuevo registro.
     * @throws \InvalidArgumentException Si algún parámetro incumple las reglas de validación.
     */
    public function __construct(
        int $idUsuario,
        float $presupuestoAnterior,
        float $presupuestoNuevo,
        DateTimeInterface|string|null $fechaCambio = null,
        ?int $idHistorial = null
    ) {
        $this->setIdHistorial($idHistorial);
        $this->setIdUsuario($idUsuario);
        $this->setPresupuestoAnterior($presupuestoAnterior);
        $this->setPresupuestoNuevo($presupuestoNuevo);
        $this->setFechaCambio($fechaCambio ?? new DateTimeImmutable());
    }

    /**
     * Obtiene el identificador del registro de historial.
     *
     * @return int|null Identificador del historial o null si no está persistido.
     */
    public function getIdHistorial(): ?int
    {
        return $this->idHistorial;
    }

    /**
     * Establece el identificador del registro de historial.
     *
     * @param int|null $idHistorial Identificador positivo o null.
     * @return void
     * @throws \InvalidArgumentException Si el identificador no es un entero positivo.
     */
    public function setIdHistorial(?int $idHistorial): void
    {
        $this->idHistorial = $idHistorial === null
            ? null
            : EntityValidator::validatePositiveInt($idHistorial, 'id_historial');
    }

    /**
     * Obtiene el identificador del usuario propietario.
     *
     * @return int Identificador del usuario.
     */
    public function getIdUsuario(): int
    {
        return $this->idUsuario;
    }

    /**
     * Establece el identificador del usuario propietario.
     *
     * @param int $idUsuario Identificador positivo del usuario.
     * @return void
     * @throws \InvalidArgumentException Si el identificador de usuario no es positivo.
     */
    public function setIdUsuario(int $idUsuario): void
    {
        $this->idUsuario = EntityValidator::validatePositiveInt($idUsuario, 'id_usuario');
    }

    /**
     * Obtiene el presupuesto anterior al cambio.
     *
     * @return float Monto del presupuesto anterior.
     */
    public function getPresupuestoAnterior(): float
    {
        return $this->presupuestoAnterior;
    }

    /**
     * Establece el presupuesto anterior al cambio.
     *
     * @param float $presupuestoAnterior Monto decimal no negativo.
     * @return void
     * @throws \InvalidArgumentException Si el monto es inválido, negativo o excede DECIMAL(12,2).
     */
    public function setPresupuestoAnterior(float $presupuestoAnterior): void
    {
        $this->presupuestoAnterior = EntityValidator::validateDecimal(
            $presupuestoAnterior,
            'presupuesto_anterior',
            false
        );
    }

    /**
     * Obtiene el presupuesto nuevo posterior al cambio.
     *
     * @return float Monto del presupuesto nuevo.
     */
    public function getPresupuestoNuevo(): float
    {
        return $this->presupuestoNuevo;
    }

    /**
     * Establece el presupuesto nuevo posterior al cambio.
     *
     * @param float $presupuestoNuevo Monto decimal no negativo.
     * @return void
     * @throws \InvalidArgumentException Si el monto es inválido, negativo o excede DECIMAL(12,2).
     */
    public function setPresupuestoNuevo(float $presupuestoNuevo): void
    {
        $this->presupuestoNuevo = EntityValidator::validateDecimal(
            $presupuestoNuevo,
            'presupuesto_nuevo',
            false
        );
    }

    /**
     * Obtiene la fecha y hora del cambio de presupuesto.
     *
     * @return DateTimeImmutable Fecha del cambio.
     */
    public function getFechaCambio(): DateTimeImmutable
    {
        return $this->fechaCambio;
    }

    /**
     * Establece la fecha y hora del cambio de presupuesto.
     *
     * @param DateTimeInterface|string $fechaCambio Fecha u hora del cambio.
     * @return void
     * @throws \InvalidArgumentException Si la fecha no tiene un formato válido.
     */
    public function setFechaCambio(DateTimeInterface|string $fechaCambio): void
    {
        $this->fechaCambio = EntityValidator::parseDateTime($fechaCambio, 'fecha_cambio');
    }

    /**
     * Calcula la diferencia entre el presupuesto nuevo y el anterior (nuevo - anterior).
     *
     * @return float Diferencia monetaria redondeada a dos decimales.
     */
    public function getDiferencia(): float
    {
        return round($this->presupuestoNuevo - $this->presupuestoAnterior, 2);
    }

    /**
     * Indica si el cambio representa un aumento respecto al presupuesto anterior.
     *
     * @return bool True si la diferencia es mayor que cero.
     */
    public function esIncremento(): bool
    {
        return $this->getDiferencia() > 0.0;
    }

    /**
     * Indica si el cambio representa una disminución respecto al presupuesto anterior.
     *
     * @return bool True si la diferencia es menor que cero.
     */
    public function esReduccion(): bool
    {
        return $this->getDiferencia() < 0.0;
    }

    /**
     * Indica si el presupuesto se mantuvo sin variación numérica.
     *
     * @return bool True si la diferencia es exactamente cero.
     */
    public function sinCambio(): bool
    {
        return $this->getDiferencia() === 0.0;
    }

    /**
     * Crea una instancia a partir de un arreglo asociativo (ej. fila de base de datos).
     *
     * @param array<string, mixed> $data Datos del registro indexados por nombre de columna.
     * @return self Nueva instancia validada de HistorialPresupuesto.
     * @throws \InvalidArgumentException Si los datos del arreglo no superan la validación.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            idUsuario: (int) ($data['id_usuario'] ?? 0),
            presupuestoAnterior: (float) ($data['presupuesto_anterior'] ?? 0),
            presupuestoNuevo: (float) ($data['presupuesto_nuevo'] ?? 0),
            fechaCambio: $data['fecha_cambio'] ?? null,
            idHistorial: isset($data['id_historial']) ? (int) $data['id_historial'] : null
        );
    }

    /**
     * Convierte la entidad a arreglo asociativo compatible con la tabla `historial_presupuesto`.
     *
     * @return array<string, mixed> Representación asociativa del historial de presupuesto.
     */
    public function toArray(): array
    {
        return [
            'id_historial'         => $this->idHistorial,
            'id_usuario'           => $this->idUsuario,
            'presupuesto_anterior' => $this->presupuestoAnterior,
            'presupuesto_nuevo'    => $this->presupuestoNuevo,
            'fecha_cambio'         => $this->fechaCambio->format('Y-m-d H:i:s'),
        ];
    }
}
