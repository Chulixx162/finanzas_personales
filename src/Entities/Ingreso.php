<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Representa un movimiento financiero de tipo ingreso.
 */
class Ingreso extends Movimiento
{
    /**
     * {@inheritDoc}
     *
     * @return string Valor constante `Movimiento::TIPO_INGRESO`.
     */
    public function getTipo(): string
    {
        return self::TIPO_INGRESO;
    }

    /**
     * {@inheritDoc}
     *
     * @return string Etiqueta legible `'Ingreso'`.
     */
    public function getEtiqueta(): string
    {
        return 'Ingreso';
    }

    /**
     * {@inheritDoc}
     *
     * @return int Signo positivo (`1`) aplicable al balance.
     */
    public function getSigno(): int
    {
        return 1;
    }

    /**
     * {@inheritDoc}
     *
     * @return float Monto positivo que representa el incremento en el balance.
     */
    public function calcularImpactoBalance(): float
    {
        return $this->getMonto();
    }
}
