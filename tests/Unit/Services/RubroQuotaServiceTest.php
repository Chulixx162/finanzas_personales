<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\RubroModel;
use App\Services\RubroQuotaService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RubroQuotaServiceTest extends TestCase
{
    public function testMonthIndexValidatesCalendarDates(): void
    {
        $service = new RubroQuotaService($this->createStub(RubroModel::class));

        $this->assertSame(2026 * 12 + 10, $service->monthIndex('2026-10-15'));
        $this->assertNull($service->monthIndex('2026-02-30'));
        $this->assertNull($service->monthIndex('no-es-fecha'));
    }

    public function testAvailableComputesTightestMonthAcrossOverlappingRubros(): void
    {
        $service = new RubroQuotaService($this->createStub(RubroModel::class));

        $oct = 2026 * 12 + 10;
        $nov = 2026 * 12 + 11;
        $dec = 2026 * 12 + 12;

        $quota = [
            'presupuesto' => 1000000.0,
            'rubros'      => [
                ['ini' => $oct, 'fin' => $dec, 'monto' => 300000.0],
                ['ini' => $nov, 'fin' => $nov, 'monto' => 450000.0],
            ],
        ];

        // En noviembre coinciden 300k + 450k = 750k, dejando solo 250k disponibles.
        $this->assertSame(250000.0, $service->available($quota, $oct, $dec, $oct));
        // En diciembre solo está el rubro de 300k, dejando 700k disponibles.
        $this->assertSame(700000.0, $service->available($quota, $dec, $dec, $oct));
        $this->assertSame(750000.0, $service->maxAllocated($quota, $oct));
    }

    public function testValidateAgainstBudgetRejectsMissingBudgetOrExcessAndAllowsReduction(): void
    {
        $model = $this->createStub(RubroModel::class);
        $model->method('getBudgetAndRubrosRaw')->willReturn([
            'presupuesto' => 1000000.0,
            'rawRubros'   => [
                ['monto_proyectado' => 800000.0, 'fecha_inicio' => '2026-10-01', 'fecha_fin' => '2026-10-31'],
            ],
        ]);

        $service  = new RubroQuotaService($model);
        $octMonth = $service->currentMonth(new DateTimeImmutable('2026-10-01'));

        $this->assertNull(
            $service->validateAgainstBudget(1, 200000.0, '2026-10-01', '2026-10-31', null, $octMonth)
        );

        $error = $service->validateAgainstBudget(1, 300000.0, '2026-10-01', '2026-10-31', null, $octMonth);
        $this->assertNotNull($error);
        $this->assertStringContainsString('supera tu presupuesto mensual', $error);

        // Reducir un rubro existente siempre está permitido incluso si el presupuesto actual estuviera excedido.
        $current = [
            'id_rubro'         => 9,
            'monto_proyectado' => 500000.0,
            'fecha_inicio'     => '2026-10-01',
            'fecha_fin'        => '2026-10-31',
        ];
        $this->assertNull(
            $service->validateAgainstBudget(1, 400000.0, '2026-10-05', '2026-10-20', $current, $octMonth)
        );
    }

    public function testUsagePercentageHandlesZeroBudgetAndRegularRatio(): void
    {
        $service = new RubroQuotaService($this->createStub(RubroModel::class));

        $this->assertSame(0.0, $service->usagePercentage(['monto_proyectado' => 0, 'total_gastos' => 0]));
        $this->assertSame(100.0, $service->usagePercentage(['monto_proyectado' => 0, 'total_gastos' => 5000]));
        $this->assertSame(75.0, $service->usagePercentage(['monto_proyectado' => 200000, 'total_gastos' => 150000]));
    }
}
