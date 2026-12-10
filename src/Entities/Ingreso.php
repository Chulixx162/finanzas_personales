<?php

declare(strict_types=1);

namespace App\Entities;

/**
 * Representa un movimiento financiero de tipo ingreso.
 */
class Ingreso extends Movimiento
{
    public function getTipo(): string
    {
        return self::TIPO_INGRESO;
    }

    public function getEtiqueta(): string
    {
        return 'Ingreso';
    }

    public function getSigno(): int
    {
        return 1;
    }

    public function calcularImpactoBalance(): float
    {
        return $this->getMonto();
    }
}
