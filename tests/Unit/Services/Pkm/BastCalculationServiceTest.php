<?php

namespace Tests\Unit\Services\Pkm;

use App\Services\Pkm\BastCalculationService;
use Tests\TestCase;

class BastCalculationServiceTest extends TestCase
{
    public function test_half_up_rounding_and_bcmath_operations_are_accurate(): void
    {
        $service = new BastCalculationService;

        $this->assertSame('1.01', $service->roundDecimalHalfUp('1.005', 2));
        $this->assertSame('0.01', $service->roundDecimalHalfUp('0.0095', 2));
        $this->assertSame('0.00', $service->roundDecimalHalfUp('0.0049', 2));
        $this->assertSame('-1.01', $service->roundDecimalHalfUp('-1.005', 2));
        $this->assertSame('0.00', $service->roundDecimalHalfUp('-0.001', 2));

        $this->assertSame('250000000.01', $service->addCurrencyDecimals('250000000.00', '0.01'));
        $this->assertSame('250000000.00', $service->subtractCurrencyDecimals('250000000.01', '0.01'));
        $this->assertSame('1.01', $service->multiplyCurrencyDecimal('0.5', '2.01'));

        $this->assertTrue($service->isZeroNumericString('0.000'));
        $this->assertTrue($service->isZeroCurrency('-0.004'));
        $this->assertFalse($service->isZeroCurrency('0.01'));
        $this->assertSame('1.250.000', $service->displayCurrency('1250000.00'));
    }

    public function test_threshold_boundary_detection_uses_exact_decimal_comparison(): void
    {
        $service = new BastCalculationService;

        $this->assertSame('under_250', $service->resolveThresholdFromTotals('termin_1', ['termin_1_nilai' => '250000000.00']));
        $this->assertSame('over_250', $service->resolveThresholdFromTotals('termin_1', ['termin_1_nilai' => '250000000.01']));
        $this->assertSame('under_250', $service->resolveThresholdFromTotals('termin_2', ['termin_2_nilai' => '250000000.00']));
        $this->assertSame('over_250', $service->resolveThresholdFromTotals('termin_2', ['termin_2_nilai' => '250000000.01']));
    }
}
