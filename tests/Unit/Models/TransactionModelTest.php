<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Entities\Gasto;
use App\Entities\Ingreso;
use App\Models\TransactionModel;
use PHPUnit\Framework\TestCase;

final class TransactionModelTest extends TestCase
{
    private function createModelWithoutConnection(): TransactionModel
    {
        return $this->getMockBuilder(TransactionModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
    }

    public function testSummarizeAggregatesPolymorphicMovements(): void
    {
        $model = $this->createModelWithoutConnection();

        $summary = $model->summarize([
            new Ingreso(1, 1000000.0, '2026-10-01 08:00:00'),
            new Gasto(1, 250000.50, '2026-10-02 10:00:00'),
            new Gasto(2, 100000.25, '2026-10-03 14:00:00'),
        ]);

        $this->assertSame(3, $summary['total']);
        $this->assertSame(1000000.0, $summary['ingresos']);
        $this->assertSame(350000.75, $summary['gastos']);
        $this->assertSame(649999.25, $summary['saldo']);
    }

    public function testNormalizeMovementDateAcceptsHtmlDatetimeLocalAndRejectsInvalid(): void
    {
        $model = $this->createModelWithoutConnection();

        $this->assertSame('2026-10-15 14:30:00', $model->normalizeMovementDate('2026-10-15T14:30'));
        $this->assertSame('2026-10-15 14:30:45', $model->normalizeMovementDate('2026-10-15 14:30:45'));
        $this->assertNull($model->normalizeMovementDate('2026-02-30T10:00'));
        $this->assertNull($model->normalizeMovementDate(''));
    }

    public function testNormalizeFiltersValidatesCustomRangeAndCategories(): void
    {
        $model      = $this->createModelWithoutConnection();
        $categories = [['id_categoria' => 5, 'nombre' => 'Alimentación']];

        $valid = $model->normalizeFilters([
            'periodo'   => 'custom',
            'desde'     => '2026-10-01',
            'hasta'     => '2026-10-31',
            'tipo'      => 'gasto',
            'categoria' => '5',
        ], $categories);

        $this->assertSame('', $valid['error']);
        $this->assertSame(5, $valid['categoria']);
        $this->assertTrue($model->hasActiveFilters($valid));

        $inverted = $model->normalizeFilters([
            'periodo' => 'custom',
            'desde'   => '2026-10-31',
            'hasta'   => '2026-10-01',
        ], $categories);

        $this->assertNotSame('', $inverted['error']);
    }
}
