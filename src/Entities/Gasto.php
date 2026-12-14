<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Representa un movimiento financiero de tipo gasto.
 */
class Gasto extends Movimiento
{
    /**
     * {@inheritDoc}
     *
     * @return string Valor constante `Movimiento::TIPO_GASTO`.
     */
    public function getTipo(): string
    {
        return self::TIPO_GASTO;
    }

    /**
     * {@inheritDoc}
     *
     * @return string Etiqueta legible `'Gasto'`.
     */
    public function getEtiqueta(): string
    {
        return 'Gasto';
    }

    /**
     * {@inheritDoc}
     *
     * @return int Signo negativo (`-1`) aplicable al balance.
     */
    public function getSigno(): int
    {
        return -1;
    }

    /**
     * {@inheritDoc}
     *
     * @return float Monto negativo que representa el decremento en el balance.
     */
    public function calcularImpactoBalance(): float
    {
        return -$this->getMonto();
    }
}
