<?php

namespace Tests\Unit;

use App\Models\ScrapMaterialUsage;
use App\Services\WorkshopEfficiency\ScrapWeightCalculator;
use PHPUnit\Framework\TestCase;

class ScrapWeightCalculatorTest extends TestCase
{
    public function test_calculates_plate_weight_with_excel_density_presets(): void
    {
        $calculator = new ScrapWeightCalculator;

        // Mild Steel (7.85): 1000 x 1000 x 10 x 2 = 157.000 Kg
        $msWeight = $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PLAT, [
            'panjang_mm' => 1000,
            'lebar_mm' => 1000,
            'tebal_mm' => 10,
            'qty' => 2,
            'density' => ScrapWeightCalculator::DENSITY_MILD_STEEL,
        ]);
        $this->assertSame(157.0, $msWeight);

        // Excel Sheet "Formula berat" baris 4: Stainless Steel (7.98) 20 x 1220 x 2440 x 1 = 475.097 Kg
        $ssWeight = $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PLAT, [
            'tebal_mm' => 20,
            'lebar_mm' => 1220,
            'panjang_mm' => 2440,
            'qty' => 1,
            'density' => ScrapWeightCalculator::DENSITY_STAINLESS_STEEL,
        ]);
        $this->assertSame(475.097, $ssWeight);
    }

    public function test_calculates_all_standard_steel_profiles_matching_excel_formula_berat_sheet(): void
    {
        $calculator = new ScrapWeightCalculator;

        // Pipa SCH 40 8": 12000 mm x 1 = 504.96 Kg (Excel I8)
        $this->assertSame(504.96, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'SCH40_8',
            'panjang_mm' => 12000,
            'qty' => 1,
        ]));

        // Pipa SCH 80 2" & 2 1/2": 6000 mm x 1 = 44.88 Kg & 68.46 Kg
        $this->assertSame(44.88, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'SCH80_2',
            'panjang_mm' => 6000,
            'qty' => 1,
        ]));
        $this->assertSame(68.46, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'SCH80_2_1_2',
            'panjang_mm' => 6000,
            'qty' => 1,
        ]));

        // Pipa SCH 80 5": 6000 mm x 1 = 183.0 Kg (Excel I12)
        $this->assertSame(183.0, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'SCH80_5',
            'panjang_mm' => 6000,
            'qty' => 1,
        ]));

        // IWF WF150: 6000 mm x 2 = 168.0 Kg (Excel I17)
        $this->assertSame(168.0, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'WF_150',
            'panjang_mm' => 6000,
            'qty' => 2,
        ]));

        // H-Beam 150: 12000 mm x 2 = 756.0 Kg (Excel I21)
        $this->assertSame(756.0, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'HBEAM_150',
            'panjang_mm' => 12000,
            'qty' => 2,
        ]));

        // UNP 100: 6000 mm x 10 = 562.0 Kg (Excel I25)
        $this->assertSame(562.0, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'UNP_100',
            'panjang_mm' => 6000,
            'qty' => 10,
        ]));

        // CNP 100: 6000 mm x 1 = 33.0 Kg (Excel I29)
        $this->assertSame(33.0, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'CNP_100',
            'panjang_mm' => 6000,
            'qty' => 1,
        ]));

        // Bar Angle 80: 6000 mm x 1 = 58.7 Kg (Excel I33)
        $this->assertSame(58.7, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'SIKU_80',
            'panjang_mm' => 6000,
            'qty' => 1,
        ]));

        // Bar Angle 50: 1050 mm x 5 = 16.1 Kg (Excel "Item Pekerjaan Via BMS" baris 14)
        $this->assertSame(16.1, $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PROFIL_STANDAR, [
            'profile_code' => 'SIKU_50',
            'panjang_mm' => 1050,
            'qty' => 5,
        ]));
    }

    public function test_calculates_pipe_round_bar_and_manual_weights_accurately(): void
    {
        $calculator = new ScrapWeightCalculator;

        $roundBarWeight = $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_ROUND_BAR, [
            'diameter_mm' => 50,
            'panjang_mm' => 1000,
            'qty' => 1,
        ]);
        $this->assertSame(15.413, $roundBarWeight);

        $pipeWeight = $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_PIPA, [
            'diameter_luar_mm' => 100,
            'tebal_mm' => 10,
            'panjang_mm' => 1000,
            'qty' => 1,
        ]);
        $this->assertSame(22.195, $pipeWeight);

        $manualWeight = $calculator->calculateWeightKg(ScrapMaterialUsage::BENTUK_MANUAL, [], 84.3756);
        $this->assertSame(84.376, $manualWeight);
    }

    public function test_calculates_savings_differently_for_bengkel_vs_jasa_orders(): void
    {
        $calculator = new ScrapWeightCalculator;

        $bengkel = $calculator->calculateSavings(
            tipeOrder: ScrapMaterialUsage::TIPE_BENGKEL,
            beratKg: 100.0,
            hargaMaterial: 22500.00,
            hargaConsumable: 2929.24,
            hargaUpah: 5175.00,
        );

        $this->assertSame(30604.24, $bengkel['effective_unit_price']);
        $this->assertSame(3060424.00, $bengkel['total_penghematan']);

        $jasa = $calculator->calculateSavings(
            tipeOrder: ScrapMaterialUsage::TIPE_JASA,
            beratKg: 100.0,
            hargaMaterial: 22500.00,
            hargaConsumable: 2929.24,
            hargaUpah: 5175.00,
        );

        $this->assertSame(22500.00, $jasa['effective_unit_price']);
        $this->assertSame(2250000.00, $jasa['total_penghematan']);
    }
}
