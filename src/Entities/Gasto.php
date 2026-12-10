<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Representa un movimiento financiero de tipo gasto.
 */
class Gasto extends Movimiento
{
    public function getTipo(): string
    {
        return self::TIPO_GASTO;
    }

    public function getEtiqueta(): string
    {
        return 'Gasto';
    }

    public function getSigno(): int
    {
        return -1;
    }

    public function calcularImpactoBalance(): float
    {
        return -$this->getMonto();
    }
}
