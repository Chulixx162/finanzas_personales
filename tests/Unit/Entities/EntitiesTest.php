<?php

declare(strict_types=1);

namespace Tests\Unit\Entities;

use App\Entities\Categoria;
use App\Entities\Gasto;
use App\Entities\HistorialPresupuesto;
use App\Entities\Ingreso;
use App\Entities\Movimiento;
use App\Entities\Rubro;
use App\Entities\Usuario;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EntitiesTest extends TestCase
{
    public function testMovimientoFactoryCreatesPolymorphicIngresoAndGasto(): void
    {
        $ingreso = Movimiento::crearDesdeTipo('ingreso', 10, 500000.0, '2026-10-01 08:00:00', 'Salario');
        $gasto   = Movimiento::crearDesdeTipo('gasto', 10, 120000.0, '2026-10-02 12:30:00', 'Mercado');

        $this->assertInstanceOf(Ingreso::class, $ingreso);
        $this->assertSame('ingreso', $ingreso->getTipo());
        $this->assertSame(1, $ingreso->getSigno());
        $this->assertSame(500000.0, $ingreso->calcularImpactoBalance());

        $this->assertInstanceOf(Gasto::class, $gasto);
        $this->assertSame('gasto', $gasto->getTipo());
        $this->assertSame(-1, $gasto->getSigno());
        $this->assertSame(-120000.0, $gasto->calcularImpactoBalance());
    }

    public function testMovimientoRejectsInvalidTypeOrNonPositiveAmount(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Movimiento::crearDesdeTipo('transferencia', 1, 10000.0);
    }

    public function testMovimientoRejectsZeroAmount(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Gasto(1, 0.0);
    }

    public function testUsuarioNormalizesEmailAndRejectsInvalidEmail(): void
    {
        $usuario = new Usuario('  Ana Pérez  ', '  ANA@Ejemplo.COM ', 'hash_seguro', 1500000.0, 5);

        $this->assertSame('Ana Pérez', $usuario->getNombre());
        $this->assertSame('ana@ejemplo.com', $usuario->getCorreo());
        $this->assertSame(1500000.0, $usuario->getPresupuestoMensual());

        $this->expectException(InvalidArgumentException::class);
        $usuario->setCorreo('correo-invalido');
    }

    public function testCategoriaValidatesRequiredName(): void
    {
        $categoria = new Categoria(1, 'Alimentación', 'Compras del mes', 3);

        $this->assertSame(3, $categoria->getIdCategoria());
        $this->assertSame('Alimentación', $categoria->getNombre());

        $this->expectException(InvalidArgumentException::class);
        $categoria->setNombre('   ');
    }

    public function testRubroRejectsEndDateBeforeStartDate(): void
    {
        $rubro = new Rubro(2, 'Mercado', 400000.0, '2026-10-01', '2026-10-31', 7);
        $this->assertSame(400000.0, $rubro->getMontoProyectado());

        $this->expectException(InvalidArgumentException::class);
        new Rubro(2, 'Mercado', 400000.0, '2026-10-31', '2026-10-01');
    }

    public function testHistorialPresupuestoCalculatesDeltaAndDirection(): void
    {
        $aumento   = new HistorialPresupuesto(1, 1000000.0, 1350000.0, '2026-10-05 10:00:00');
        $reduccion = new HistorialPresupuesto(1, 1350000.0, 900000.0, '2026-11-01 09:00:00');
        $igual     = new HistorialPresupuesto(1, 900000.0, 900000.0, '2026-11-02 09:00:00');

        $this->assertSame(350000.0, $aumento->getDiferencia());
        $this->assertTrue($aumento->esIncremento());
        $this->assertFalse($aumento->esReduccion());

        $this->assertSame(-450000.0, $reduccion->getDiferencia());
        $this->assertTrue($reduccion->esReduccion());

        $this->assertSame(0.0, $igual->getDiferencia());
        $this->assertTrue($igual->sinCambio());
    }
}
