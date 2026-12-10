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
    private ?int $idHistorial = null;
    private int $idUsuario;
    private float $presupuestoAnterior;
    private float $presupuestoNuevo;
    private DateTimeImmutable $fechaCambio;

    /**
     * Construye una instancia validada de HistorialPresupuesto.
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

    public function getIdHistorial(): ?int
    {
        return $this->idHistorial;
    }

    public function setIdHistorial(?int $idHistorial): void
    {
        $this->idHistorial = $idHistorial === null
            ? null
            : EntityValidator::validatePositiveInt($idHistorial, 'id_historial');
    }

    public function getIdUsuario(): int
    {
        return $this->idUsuario;
    }

    public function setIdUsuario(int $idUsuario): void
    {
        $this->idUsuario = EntityValidator::validatePositiveInt($idUsuario, 'id_usuario');
    }

    public function getPresupuestoAnterior(): float
    {
        return $this->presupuestoAnterior;
    }

    public function setPresupuestoAnterior(float $presupuestoAnterior): void
    {
        $this->presupuestoAnterior = EntityValidator::validateDecimal(
            $presupuestoAnterior,
            'presupuesto_anterior',
            false
        );
    }

    public function getPresupuestoNuevo(): float
    {
        return $this->presupuestoNuevo;
    }

    public function setPresupuestoNuevo(float $presupuestoNuevo): void
    {
        $this->presupuestoNuevo = EntityValidator::validateDecimal(
            $presupuestoNuevo,
            'presupuesto_nuevo',
            false
        );
    }

    public function getFechaCambio(): DateTimeImmutable
    {
        return $this->fechaCambio;
    }

    public function setFechaCambio(DateTimeInterface|string $fechaCambio): void
    {
        $this->fechaCambio = EntityValidator::parseDateTime($fechaCambio, 'fecha_cambio');
    }

    /**
     * Calcula la diferencia entre el presupuesto nuevo y el anterior (nuevo - anterior).
     */
    public function getDiferencia(): float
    {
        return round($this->presupuestoNuevo - $this->presupuestoAnterior, 2);
    }

    public function esIncremento(): bool
    {
        return $this->getDiferencia() > 0.0;
    }

    public function esReduccion(): bool
    {
        return $this->getDiferencia() < 0.0;
    }

    public function sinCambio(): bool
    {
        return $this->getDiferencia() === 0.0;
    }

    /**
     * Crea una instancia a partir de un arreglo asociativo (ej. fila de base de datos).
     *
     * @param array<string, mixed> $data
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
     * @return array<string, mixed>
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
