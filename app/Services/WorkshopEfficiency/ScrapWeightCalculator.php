<?php

namespace App\Services\WorkshopEfficiency;

use App\Models\ScrapMaterialUsage;

class ScrapWeightCalculator
{
    public const DEFAULT_STEEL_DENSITY = 7.85; // g/cm3 (Mild Steel)

    public const DENSITY_MILD_STEEL = 7.85;

    public const DENSITY_WEAR_PLATE = 7.90;

    public const DENSITY_STAINLESS_STEEL = 7.98;

    public const DENSITY_OVERLAY = 7.90;

    /**
     * Preset Massa Jenis (BJ) sesuai sheet "Formula berat" Excel.
     *
     * @return list<array{key: string, label: string, short_label: string, density: float}>
     */
    public static function densityPresets(): array
    {
        return [
            ['key' => 'mild_steel', 'label' => 'Mild Steel (7,85)', 'short_label' => 'MS 7,85', 'density' => self::DENSITY_MILD_STEEL],
            ['key' => 'wear_plate', 'label' => 'Wear Plate (7,90)', 'short_label' => 'WP 7,90', 'density' => self::DENSITY_WEAR_PLATE],
            ['key' => 'stainless_steel', 'label' => 'Stainless Steel (7,98)', 'short_label' => 'SS 7,98', 'density' => self::DENSITY_STAINLESS_STEEL],
            ['key' => 'overlay', 'label' => 'Overlay (7,90)', 'short_label' => 'Overlay 7,90', 'density' => self::DENSITY_OVERLAY],
        ];
    }

    /**
     * Katalog Profil Baja Standar (Kg/mm) sesuai sheet "Formula berat" Excel.
     *
     * @return array<string, array{
     *     label: string,
     *     default_length_mm: int,
     *     items: array<string, array{label: string, kg_per_mm: float}>
     * }>
     */
    public static function standardProfileGroups(): array
    {
        return [
            'besi_siku' => [
                'label' => 'Besi Siku (Angle Bar)',
                'default_length_mm' => 6000,
                'items' => [
                    'SIKU_50' => ['label' => 'Bar Angle L 50 x 50 (18,4 Kg / 6m)', 'kg_per_mm' => 18.4 / 6000],
                    'SIKU_60' => ['label' => 'Bar Angle L 60 x 60 (33,0 Kg / 6m)', 'kg_per_mm' => 33.0 / 6000],
                    'SIKU_70' => ['label' => 'Bar Angle L 70 x 70 (45,0 Kg / 6m)', 'kg_per_mm' => 45.0 / 6000],
                    'SIKU_80' => ['label' => 'Bar Angle L 80 x 80 (58,7 Kg / 6m)', 'kg_per_mm' => 58.7 / 6000],
                    'SIKU_90' => ['label' => 'Bar Angle L 90 x 90 (74,4 Kg / 6m)', 'kg_per_mm' => 74.4 / 6000],
                    'SIKU_100' => ['label' => 'Bar Angle L 100 x 100 (91,8 Kg / 6m)', 'kg_per_mm' => 91.8 / 6000],
                    'SIKU_120' => ['label' => 'Bar Angle L 120 x 120 (260 Kg / 12m)', 'kg_per_mm' => 260.0 / 12000],
                    'SIKU_150' => ['label' => 'Bar Angle L 150 x 150 (404 Kg / 12m)', 'kg_per_mm' => 404.0 / 12000],
                    'SIKU_200' => ['label' => 'Bar Angle L 200 x 200 (716 Kg / 12m)', 'kg_per_mm' => 716.0 / 12000],
                ],
            ],
            'unp' => [
                'label' => 'Kanal UNP',
                'default_length_mm' => 6000,
                'items' => [
                    'UNP_50' => ['label' => 'UNP 50 x 38 x 5 mm (33,5 Kg / 6m)', 'kg_per_mm' => 33.5 / 6000],
                    'UNP_65' => ['label' => 'UNP 65 x 42 x 5,5 mm (42,5 Kg / 6m)', 'kg_per_mm' => 42.5 / 6000],
                    'UNP_70' => ['label' => 'UNP 70 / 75 x 40 x 5 mm (41,5 Kg / 6m)', 'kg_per_mm' => 41.5 / 6000],
                    'UNP_80' => ['label' => 'UNP 80 x 45 x 5 mm (47,0 Kg / 6m)', 'kg_per_mm' => 47.0 / 6000],
                    'UNP_100' => ['label' => 'UNP 100 x 50 x 5 mm (56,2 Kg / 6m)', 'kg_per_mm' => 56.2 / 6000],
                    'UNP_120' => ['label' => 'UNP 120 x 55 x 6 mm (75,0 Kg / 6m)', 'kg_per_mm' => 75.0 / 6000],
                    'UNP_125' => ['label' => 'UNP 125 x 65 x 6 mm (80,4 Kg / 6m)', 'kg_per_mm' => 80.4 / 6000],
                    'UNP_140' => ['label' => 'UNP 140 x 60 x 7 mm (96,0 Kg / 6m)', 'kg_per_mm' => 96.0 / 6000],
                    'UNP_150' => ['label' => 'UNP 150 x 75 x 6,5 mm (112 Kg / 6m)', 'kg_per_mm' => 112.0 / 6000],
                    'UNP_180' => ['label' => 'UNP 180 x 75 x 7 mm (138 Kg / 6m)', 'kg_per_mm' => 138.0 / 6000],
                    'UNP_200' => ['label' => 'UNP 200 x 80 x 7,5 mm (148 Kg / 6m)', 'kg_per_mm' => 148.0 / 6000],
                    'UNP_250' => ['label' => 'UNP 250 x 90 x 9 mm (182,5 Kg / 6m)', 'kg_per_mm' => 182.5 / 6000],
                    'UNP_300' => ['label' => 'UNP 300 x 100 x 9 mm (229 Kg / 6m)', 'kg_per_mm' => 229.0 / 6000],
                    'UNP_380' => ['label' => 'UNP 380 x 100 x 13 mm (404 Kg / 6m)', 'kg_per_mm' => 404.0 / 6000],
                ],
            ],
            'cnp' => [
                'label' => 'Kanal CNP',
                'default_length_mm' => 6000,
                'items' => [
                    'CNP_60' => ['label' => 'CNP 60 x 30 x 10 x 1,6 (9,76 Kg / 6m)', 'kg_per_mm' => 9.76 / 6000],
                    'CNP_75' => ['label' => 'CNP 75 x 45 x 15 x 1,6 (19,5 Kg / 6m)', 'kg_per_mm' => 19.5 / 6000],
                    'CNP_75_23' => ['label' => 'CNP 75 x 45 x 15 x 2,3 (27,54 Kg / 6m)', 'kg_per_mm' => 27.54 / 6000],
                    'CNP_100_23' => ['label' => 'CNP 100 x 50 x 20 x 2,3 (24,36 Kg / 6m)', 'kg_per_mm' => 24.36 / 6000],
                    'CNP_100' => ['label' => 'CNP 100 x 50 x 20 x 3,2 (33,0 Kg / 6m)', 'kg_per_mm' => 33.0 / 6000],
                    'CNP_125' => ['label' => 'CNP 125 x 50 x 20 x 3,2 (36,9 Kg / 6m)', 'kg_per_mm' => 36.9 / 6000],
                    'CNP_150' => ['label' => 'CNP 150 x 65 x 20 x 3,2 (45,1 Kg / 6m)', 'kg_per_mm' => 45.1 / 6000],
                    'CNP_200' => ['label' => 'CNP 200 x 75 x 20 x 3,2 (55,62 Kg / 6m)', 'kg_per_mm' => 55.62 / 6000],
                ],
            ],
            'iwf' => [
                'label' => 'Baja IWF (Wide Flange)',
                'default_length_mm' => 12000,
                'items' => [
                    'WF_150' => ['label' => 'WF 150 (168 Kg / 12m)', 'kg_per_mm' => 168.0 / 12000],
                    'WF_200' => ['label' => 'WF 200 (256 Kg / 12m)', 'kg_per_mm' => 256.0 / 12000],
                    'WF_250' => ['label' => 'WF 250 (355 Kg / 12m)', 'kg_per_mm' => 355.0 / 12000],
                    'WF_300' => ['label' => 'WF 300 (440 Kg / 12m)', 'kg_per_mm' => 440.0 / 12000],
                    'WF_350' => ['label' => 'WF 350 (595 Kg / 12m)', 'kg_per_mm' => 595.0 / 12000],
                    'WF_400' => ['label' => 'WF 400 (792 Kg / 12m)', 'kg_per_mm' => 792.0 / 12000],
                    'WF_450' => ['label' => 'WF 450 (912 Kg / 12m)', 'kg_per_mm' => 912.0 / 12000],
                    'WF_500' => ['label' => 'WF 500 (1.075 Kg / 12m)', 'kg_per_mm' => 1075.0 / 12000],
                    'WF_600' => ['label' => 'WF 600 (1.272 Kg / 12m)', 'kg_per_mm' => 1272.0 / 12000],
                    'WF_700' => ['label' => 'WF 700 x 300 (2.220 Kg / 12m)', 'kg_per_mm' => 2220.0 / 12000],
                    'WF_800' => ['label' => 'WF 800 x 300 (2.520 Kg / 12m)', 'kg_per_mm' => 2520.0 / 12000],
                    'WF_900' => ['label' => 'WF 900 x 300 (2.916 Kg / 12m)', 'kg_per_mm' => 2916.0 / 12000],
                ],
            ],
            'h_beam' => [
                'label' => 'Baja H-Beam',
                'default_length_mm' => 12000,
                'items' => [
                    'HBEAM_100' => ['label' => 'H-Beam 100 x 100 x 6 (206 Kg / 12m)', 'kg_per_mm' => 206.0 / 12000],
                    'HBEAM_125' => ['label' => 'H-Beam 125 x 125 x 6,5 (286 Kg / 12m)', 'kg_per_mm' => 286.0 / 12000],
                    'HBEAM_150' => ['label' => 'H-Beam 150 x 150 x 7 (378 Kg / 12m)', 'kg_per_mm' => 378.0 / 12000],
                    'HBEAM_200' => ['label' => 'H-Beam 200 x 200 x 8 (599 Kg / 12m)', 'kg_per_mm' => 599.0 / 12000],
                    'HBEAM_250' => ['label' => 'H-Beam 250 x 250 x 9 (869 Kg / 12m)', 'kg_per_mm' => 869.0 / 12000],
                    'HBEAM_300' => ['label' => 'H-Beam 300 x 300 x 10 (1.128 Kg / 12m)', 'kg_per_mm' => 1128.0 / 12000],
                    'HBEAM_350' => ['label' => 'H-Beam 350 x 350 x 12 (1.644 Kg / 12m)', 'kg_per_mm' => 1644.0 / 12000],
                    'HBEAM_400' => ['label' => 'H-Beam 400 x 400 x 13 (2.064 Kg / 12m)', 'kg_per_mm' => 2064.0 / 12000],
                ],
            ],
            'pipa_sch40' => [
                'label' => 'Pipa Baja SCH 40 (Inci)',
                'default_length_mm' => 6000,
                'items' => [
                    'SCH40_1_2' => ['label' => 'Pipa SCH 40 — 1/2" (7,86 Kg / 6m)', 'kg_per_mm' => 7.86 / 6000],
                    'SCH40_3_4' => ['label' => 'Pipa SCH 40 — 3/4" (10,44 Kg / 6m)', 'kg_per_mm' => 10.44 / 6000],
                    'SCH40_1' => ['label' => 'Pipa SCH 40 — 1" (15,42 Kg / 6m)', 'kg_per_mm' => 15.42 / 6000],
                    'SCH40_1_1_4' => ['label' => 'Pipa SCH 40 — 1 1/4" (20,82 Kg / 6m)', 'kg_per_mm' => 20.82 / 6000],
                    'SCH40_1_1_2' => ['label' => 'Pipa SCH 40 — 1 1/2" (24,60 Kg / 6m)', 'kg_per_mm' => 24.6 / 6000],
                    'SCH40_2' => ['label' => 'Pipa SCH 40 — 2" (32,64 Kg / 6m)', 'kg_per_mm' => 32.64 / 6000],
                    'SCH40_2_1_2' => ['label' => 'Pipa SCH 40 — 2 1/2" (54,72 Kg / 6m)', 'kg_per_mm' => 54.72 / 6000],
                    'SCH40_3' => ['label' => 'Pipa SCH 40 — 3" (67,80 Kg / 6m)', 'kg_per_mm' => 67.8 / 6000],
                    'SCH40_4' => ['label' => 'Pipa SCH 40 — 4" (96,00 Kg / 6m)', 'kg_per_mm' => 96.0 / 6000],
                    'SCH40_5' => ['label' => 'Pipa SCH 40 — 5" (130,20 Kg / 6m)', 'kg_per_mm' => 130.2 / 6000],
                    'SCH40_6' => ['label' => 'Pipa SCH 40 — 6" (166,20 Kg / 6m)', 'kg_per_mm' => 166.2 / 6000],
                    'SCH40_8' => ['label' => 'Pipa SCH 40 — 8" (252,48 Kg / 6m)', 'kg_per_mm' => 252.48 / 6000],
                    'SCH40_10' => ['label' => 'Pipa SCH 40 — 10" (335,20 Kg / 6m)', 'kg_per_mm' => 335.2 / 6000],
                    'SCH40_12' => ['label' => 'Pipa SCH 40 — 12" (469,80 Kg / 6m)', 'kg_per_mm' => 469.8 / 6000],
                    'SCH40_14' => ['label' => 'Pipa SCH 40 — 14" (565,80 Kg / 6m)', 'kg_per_mm' => 565.8 / 6000],
                    'SCH40_16' => ['label' => 'Pipa SCH 40 — 16" (738,00 Kg / 6m)', 'kg_per_mm' => 738.0 / 6000],
                ],
            ],
            'pipa_sch80' => [
                'label' => 'Pipa Baja SCH 80 (Inci)',
                'default_length_mm' => 6000,
                'items' => [
                    'SCH80_1_2' => ['label' => 'Pipa SCH 80 — 1/2" (9,84 Kg / 6m)', 'kg_per_mm' => 9.84 / 6000],
                    'SCH80_3_4' => ['label' => 'Pipa SCH 80 — 3/4" (13,44 Kg / 6m)', 'kg_per_mm' => 13.44 / 6000],
                    'SCH80_1' => ['label' => 'Pipa SCH 80 — 1" (19,62 Kg / 6m)', 'kg_per_mm' => 19.62 / 6000],
                    'SCH80_1_1_4' => ['label' => 'Pipa SCH 80 — 1 1/4" (27,42 Kg / 6m)', 'kg_per_mm' => 27.42 / 6000],
                    'SCH80_1_1_2' => ['label' => 'Pipa SCH 80 — 1 1/2" (32,82 Kg / 6m)', 'kg_per_mm' => 32.82 / 6000],
                    'SCH80_2' => ['label' => 'Pipa SCH 80 — 2" (44,88 Kg / 6m)', 'kg_per_mm' => 44.88 / 6000],
                    'SCH80_2_1_2' => ['label' => 'Pipa SCH 80 — 2 1/2" (68,46 Kg / 6m)', 'kg_per_mm' => 68.46 / 6000],
                    'SCH80_3' => ['label' => 'Pipa SCH 80 — 3" (91,80 Kg / 6m)', 'kg_per_mm' => 91.8 / 6000],
                    'SCH80_4' => ['label' => 'Pipa SCH 80 — 4" (134,40 Kg / 6m)', 'kg_per_mm' => 134.4 / 6000],
                    'SCH80_5' => ['label' => 'Pipa SCH 80 — 5" (183,00 Kg / 6m)', 'kg_per_mm' => 183.0 / 6000],
                    'SCH80_6' => ['label' => 'Pipa SCH 80 — 6" (250,80 Kg / 6m)', 'kg_per_mm' => 250.8 / 6000],
                    'SCH80_8' => ['label' => 'Pipa SCH 80 — 8" (382,80 Kg / 6m)', 'kg_per_mm' => 382.8 / 6000],
                    'SCH80_10' => ['label' => 'Pipa SCH 80 — 10" (563,40 Kg / 6m)', 'kg_per_mm' => 563.4 / 6000],
                    'SCH80_12' => ['label' => 'Pipa SCH 80 — 12" (774,00 Kg / 6m)', 'kg_per_mm' => 774.0 / 6000],
                    'SCH80_14' => ['label' => 'Pipa SCH 80 — 14" (948,00 Kg / 6m)', 'kg_per_mm' => 948.0 / 6000],
                    'SCH80_16' => ['label' => 'Pipa SCH 80 — 16" (1.218,00 Kg / 6m)', 'kg_per_mm' => 1218.0 / 6000],
                ],
            ],
        ];
    }

    /**
     * Peta datar kode profil -> detail profil.
     *
     * @return array<string, array{group: string, group_label: string, label: string, kg_per_mm: float}>
     */
    public static function flatStandardProfiles(): array
    {
        $flat = [];
        foreach (self::standardProfileGroups() as $groupKey => $group) {
            foreach ($group['items'] as $code => $item) {
                $flat[$code] = [
                    'group' => $groupKey,
                    'group_label' => $group['label'],
                    'label' => $item['label'],
                    'kg_per_mm' => $item['kg_per_mm'],
                ];
            }
        }

        return $flat;
    }

    /**
     * Hitung berat material dalam Kg dari dimensi (mm), profil standar, atau massa jenis (g/cm3).
     *
     * @param  array<string, mixed>  $dimensions
     */
    public function calculateWeightKg(string $shape, array $dimensions, ?float $manualWeightKg = null): float
    {
        $qty = max(1.0, (float) ($dimensions['qty'] ?? 1));
        $density = (float) ($dimensions['density'] ?? self::DEFAULT_STEEL_DENSITY);
        if ($density <= 0) {
            $density = self::DEFAULT_STEEL_DENSITY;
        }

        $weight = match ($shape) {
            ScrapMaterialUsage::BENTUK_PLAT => $this->plateWeightKg(
                panjangMm: (float) ($dimensions['panjang_mm'] ?? 0),
                lebarMm: (float) ($dimensions['lebar_mm'] ?? 0),
                tebalMm: (float) ($dimensions['tebal_mm'] ?? 0),
                qty: $qty,
                density: $density,
            ),
            ScrapMaterialUsage::BENTUK_PROFIL_STANDAR => $this->standardProfileWeightKg(
                profileCode: (string) ($dimensions['profile_code'] ?? ''),
                panjangMm: (float) ($dimensions['panjang_mm'] ?? 0),
                qty: $qty,
            ),
            ScrapMaterialUsage::BENTUK_PIPA => $this->pipeWeightKg(
                diameterLuarMm: (float) ($dimensions['diameter_luar_mm'] ?? 0),
                tebalMm: (float) ($dimensions['tebal_mm'] ?? 0),
                panjangMm: (float) ($dimensions['panjang_mm'] ?? 0),
                qty: $qty,
                density: $density,
            ),
            ScrapMaterialUsage::BENTUK_ROUND_BAR => $this->roundBarWeightKg(
                diameterMm: (float) ($dimensions['diameter_mm'] ?? 0),
                panjangMm: (float) ($dimensions['panjang_mm'] ?? 0),
                qty: $qty,
                density: $density,
            ),
            default => max(0.0, (float) ($manualWeightKg ?? 0)),
        };

        return round(max(0.0, $weight), 3);
    }

    /**
     * Hitung harga satuan efektif & total penghematan/potensi sesuai tipe order:
     * - Order Bengkel: Berat x (Material + Consumable + Upah)
     * - Order Jasa:    Berat x Material saja
     *
     * @return array{effective_unit_price: float, total_penghematan: float}
     */
    public function calculateSavings(
        string $tipeOrder,
        float $beratKg,
        float $hargaMaterial,
        float $hargaConsumable,
        float $hargaUpah,
    ): array {
        $effectiveUnitPrice = $tipeOrder === ScrapMaterialUsage::TIPE_JASA
            ? round(max(0.0, $hargaMaterial), 2)
            : round(max(0.0, $hargaMaterial) + max(0.0, $hargaConsumable) + max(0.0, $hargaUpah), 2);

        $totalPenghematan = round(max(0.0, $beratKg) * $effectiveUnitPrice, 2);

        return [
            'effective_unit_price' => $effectiveUnitPrice,
            'total_penghematan' => $totalPenghematan,
        ];
    }

    private function standardProfileWeightKg(string $profileCode, float $panjangMm, float $qty): float
    {
        if ($profileCode === '' || $panjangMm <= 0) {
            return 0.0;
        }

        $catalog = self::flatStandardProfiles();
        $profile = $catalog[$profileCode] ?? null;
        if ($profile === null) {
            return 0.0;
        }

        return $profile['kg_per_mm'] * $panjangMm * $qty;
    }

    private function plateWeightKg(float $panjangMm, float $lebarMm, float $tebalMm, float $qty, float $density): float
    {
        if ($panjangMm <= 0 || $lebarMm <= 0 || $tebalMm <= 0) {
            return 0.0;
        }

        // mm^3 -> cm^3 (/ 1000), g -> kg (/ 1000) => / 1_000_000
        return ($panjangMm * $lebarMm * $tebalMm * $density * $qty) / 1_000_000;
    }

    private function pipeWeightKg(float $diameterLuarMm, float $tebalMm, float $panjangMm, float $qty, float $density): float
    {
        if ($diameterLuarMm <= 0 || $tebalMm <= 0 || $panjangMm <= 0) {
            return 0.0;
        }

        $diameterDalamMm = max(0.0, $diameterLuarMm - (2 * $tebalMm));
        $areaMm2 = (M_PI / 4) * (($diameterLuarMm ** 2) - ($diameterDalamMm ** 2));

        return ($areaMm2 * $panjangMm * $density * $qty) / 1_000_000;
    }

    private function roundBarWeightKg(float $diameterMm, float $panjangMm, float $qty, float $density): float
    {
        if ($diameterMm <= 0 || $panjangMm <= 0) {
            return 0.0;
        }

        $areaMm2 = (M_PI / 4) * ($diameterMm ** 2);

        return ($areaMm2 * $panjangMm * $density * $qty) / 1_000_000;
    }
}
