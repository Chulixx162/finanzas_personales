<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\CategoryReportModel;
use App\Services\CategoryReportService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CategoryReportServiceTest extends TestCase
{
    public function testResolvePeriodValidatesPresetsAndCustomErrors(): void
    {
        $service = new CategoryReportService($this->createStub(CategoryReportModel::class));
        $today   = new DateTimeImmutable('2026-10-15');

        $this->assertSame(['2026-10-01', '2026-10-31', null], $service->resolvePeriod('mes_actual', '', '', $today));
        $this->assertSame(['2026-09-01', '2026-09-30', null], $service->resolvePeriod('mes_anterior', '', '', $today));
        $this->assertSame(['2026-01-01', '2026-10-15', null], $service->resolvePeriod('anio_actual', '', '', $today));

        [, , $missingError] = $service->resolvePeriod('personalizado', '', '', $today);
        $this->assertNotNull($missingError);

        [, , $invertedError] = $service->resolvePeriod('personalizado', '2026-10-20', '2026-10-10', $today);
        $this->assertNotNull($invertedError);
    }

    public function testBuildReportReconcilesTotalsAndBuildsSegments(): void
    {
        $model = $this->createStub(CategoryReportModel::class);
        $model->method('getReportByCategory')->willReturn([
            [
                'id_categoria'      => 1,
                'categoria'         => 'Alimentación',
                'total_movimientos' => 3,
                'total_ingresos'    => 0.0,
                'total_gastos'      => 300000.0,
            ],
            [
                'id_categoria'      => 2,
                'categoria'         => 'Salario',
                'total_movimientos' => 1,
                'total_ingresos'    => 1000000.0,
                'total_gastos'      => 100000.0,
            ],
        ]);
        $model->method('getPeriodTotals')->willReturn([
            'ingresos'    => 1000000.0,
            'gastos'      => 400000.0,
            'movimientos' => 4,
        ]);
        $model->method('getUserBudget')->willReturn(500000.0);

        $service = new CategoryReportService($model);
        $result  = $service->buildReport(1, 'mes_actual', '', '', new DateTimeImmutable('2026-10-15'));

        $this->assertTrue($result['verificacion']['coincide']);
        $this->assertSame(1000000.0, $result['totalIngresos']);
        $this->assertSame(400000.0, $result['totalGastos']);
        $this->assertSame(1100000.0, $result['saldo']);
        $this->assertCount(2, $result['segmentos']);
        $this->assertEqualsWithDelta(75.0, $result['reporte'][0]['pct_gastos'], 0.01);
        $this->assertEqualsWithDelta(25.0, $result['reporte'][1]['pct_gastos'], 0.01);
    }

    public function testGenerateCategoryReportCsvIncludesUtf8BomAndSemicolonDelimiter(): void
    {
        $service = new CategoryReportService($this->createStub(CategoryReportModel::class));
        $csv     = $service->generateCategoryReportCsv([
            [
                'categoria'         => 'Transporte',
                'total_movimientos' => 2,
                'total_ingresos'    => 0,
                'total_gastos'      => 50000,
                'saldo'             => -50000,
                'pct_gastos'        => 100.0,
            ],
        ]);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Transporte;2;0,00;50.000,00;-50.000,00;100,0%', $csv);
    }
}
