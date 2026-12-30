<?php

namespace App\Services\WorkshopEfficiency;

use App\Models\ScrapMaterialUsage;
use App\Models\WorkshopConsumableUsage;
use App\Models\WorkshopOsLaborCost;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class WorkshopEfficiencyAnalyticsService
{
    private const MONTH_LABELS_SHORT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    private const MONTH_LABELS_FULL = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    public static function monthName(int $month): string
    {
        if ($month === 0) {
            return 'Setahun Penuh';
        }

        return self::MONTH_LABELS_FULL[$month] ?? 'Bulan';
    }

    /**
     * @return array<int, string>
     */
    public static function monthOptions(): array
    {
        return self::MONTH_LABELS_FULL;
    }

    /**
     * @return array<int, string>
     */
    public static function monthFilterOptions(): array
    {
        return [0 => 'Setahun Penuh'] + self::MONTH_LABELS_FULL;
    }

    public static function periodLabel(int $year, int $month): string
    {
        if ($month === 0) {
            return "Tahun {$year} (Januari – Desember)";
        }

        return self::monthName($month).' '.$year;
    }

    public static function shortPeriodLabel(int $year, int $month): string
    {
        if ($month === 0) {
            return "Setahun Penuh {$year}";
        }

        return self::monthName($month).' '.$year;
    }

    public static function filenameSuffix(int $year, int $month): string
    {
        if ($month === 0) {
            return sprintf('%04d-tahunan', $year);
        }

        return sprintf('%04d-%02d', $year, $month);
    }

    public static function formatCompactRupiah(float $amount): string
    {
        $abs = abs($amount);
        if ($abs <= 0) {
            return '';
        }

        if ($abs >= 1_000_000_000) {
            return number_format($amount / 1_000_000_000, 1, ',', '.').' M';
        }

        if ($abs >= 1_000_000) {
            return number_format($amount / 1_000_000, 1, ',', '.').' Jt';
        }

        if ($abs >= 1_000) {
            return number_format($amount / 1_000, 0, ',', '.').' Rb';
        }

        return number_format($amount, 0, ',', '.');
    }

    /**
     * Ringkasan KPI ringan (pure SQL aggregate) untuk Hero Header pada tab non-dashboard.
     *
     * @return array{total_hemat_rp: float, total_consumable_rp: float, total_os_rp: float, total_deductions_rp: float, net_savings_rp: float}
     */
    public function buildHeroKpiSummary(
        int $year,
        int $month,
        string $tipeOrder = 'all',
        string $sumberMaterial = 'all',
    ): array {
        $scrapQuery = ScrapMaterialUsage::query()->whereYear('tanggal', $year);
        if ($month > 0) {
            $scrapQuery->whereMonth('tanggal', $month);
        }
        if (in_array($tipeOrder, [ScrapMaterialUsage::TIPE_BENGKEL, ScrapMaterialUsage::TIPE_JASA], true)) {
            $scrapQuery->where('tipe_order', $tipeOrder);
        }
        if (in_array($sumberMaterial, [ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS, ScrapMaterialUsage::SUMBER_MATERIAL_BARU], true)) {
            $scrapQuery->where('sumber_material', $sumberMaterial);
        }

        $totalHematRp = round((float) $scrapQuery->sum('total_penghematan'), 2);

        $consumableQuery = WorkshopConsumableUsage::query()->whereYear('tanggal', $year);
        if ($month > 0) {
            $consumableQuery->whereMonth('tanggal', $month);
        }
        $totalConsumableRp = round((float) $consumableQuery->sum('total_biaya'), 2);

        $osQuery = WorkshopOsLaborCost::query()->where('year', $year);
        if ($month > 0) {
            $osQuery->where('month', $month);
        }
        $totalOsRp = round((float) $osQuery->sum('total_biaya_os'), 2);

        $totalDeductionsRp = round($totalOsRp + $totalConsumableRp, 2);

        return [
            'total_hemat_rp' => $totalHematRp,
            'total_consumable_rp' => $totalConsumableRp,
            'total_os_rp' => $totalOsRp,
            'total_deductions_rp' => $totalDeductionsRp,
            'net_savings_rp' => round($totalHematRp - $totalDeductionsRp, 2),
        ];
    }

    /**
     * Bangun data lengkap untuk Tab 1 (Executive Dashboard), selaras dengan PIVOT & DASHBOARD Excel.
     *
     * Rumus Efisiensi Bersih:
     *   Efisiensi Bersih = Total Potensi Biaya Pihak Ke-3 - (Total Biaya OS + Total Consumable Bulanan)
     *
     * @return array<string, mixed>
     */
    public function buildDashboardPayload(
        int $year,
        int $month,
        string $tipeOrder = 'all',
        string $sumberMaterial = 'all',
    ): array {
        $scrapQuery = ScrapMaterialUsage::query()
            ->whereYear('tanggal', $year)
            ->when($month > 0, fn ($query) => $query->whereMonth('tanggal', $month));

        if (in_array($tipeOrder, [ScrapMaterialUsage::TIPE_BENGKEL, ScrapMaterialUsage::TIPE_JASA], true)) {
            $scrapQuery->where('tipe_order', $tipeOrder);
        }

        if (in_array($sumberMaterial, [ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS, ScrapMaterialUsage::SUMBER_MATERIAL_BARU], true)) {
            $scrapQuery->where('sumber_material', $sumberMaterial);
        }

        $monthlyScraps = $scrapQuery->get();

        $scrapOrdersCount = $monthlyScraps
            ->groupBy(function (ScrapMaterialUsage $item): string {
                $orderKey = trim((string) ($item->nomor_order ?? ''));

                return $orderKey !== ''
                    ? 'ORDER:'.mb_strtoupper($orderKey).'|'.$item->tipe_order
                    : 'MANUAL:'.$item->id;
            })
            ->count();

        $bengkelKg = round((float) $monthlyScraps
            ->where('tipe_order', ScrapMaterialUsage::TIPE_BENGKEL)
            ->sum(fn (ScrapMaterialUsage $item): float => (float) $item->berat_kg), 3);

        $jasaKg = round((float) $monthlyScraps
            ->where('tipe_order', ScrapMaterialUsage::TIPE_JASA)
            ->sum(fn (ScrapMaterialUsage $item): float => (float) $item->berat_kg), 3);

        $totalKg = round($bengkelKg + $jasaKg, 3);
        $bengkelKgShare = $totalKg > 0 ? round(($bengkelKg / $totalKg) * 100, 1) : 0.0;

        $hematBengkelRp = round((float) $monthlyScraps
            ->where('tipe_order', ScrapMaterialUsage::TIPE_BENGKEL)
            ->sum(fn (ScrapMaterialUsage $item): float => (float) $item->total_penghematan), 2);

        $hematJasaRp = round((float) $monthlyScraps
            ->where('tipe_order', ScrapMaterialUsage::TIPE_JASA)
            ->sum(fn (ScrapMaterialUsage $item): float => (float) $item->total_penghematan), 2);

        $totalHematRp = round($hematBengkelRp + $hematJasaRp, 2);

        // Breakdown khusus Material Bekas (Scrap) vs Material Baru / Fabrikasi
        $scrapOnlyRows = $monthlyScraps->filter(fn (ScrapMaterialUsage $item): bool => $item->isScrapMaterial());
        $newMaterialRows = $monthlyScraps->reject(fn (ScrapMaterialUsage $item): bool => $item->isScrapMaterial());

        $scrapOnlyKg = round((float) $scrapOnlyRows->sum(fn (ScrapMaterialUsage $item): float => (float) $item->berat_kg), 3);
        $scrapOnlyRp = round((float) $scrapOnlyRows->sum(fn (ScrapMaterialUsage $item): float => (float) $item->total_penghematan), 2);
        $newMaterialKg = round((float) $newMaterialRows->sum(fn (ScrapMaterialUsage $item): float => (float) $item->berat_kg), 3);
        $newMaterialRp = round((float) $newMaterialRows->sum(fn (ScrapMaterialUsage $item): float => (float) $item->total_penghematan), 2);

        $monthlyConsumables = WorkshopConsumableUsage::query()
            ->with('consumablePrice:id,uid_appsheet')
            ->whereYear('tanggal', $year)
            ->when($month > 0, fn ($query) => $query->whereMonth('tanggal', $month))
            ->get();

        $totalConsumableRp = round((float) $monthlyConsumables
            ->sum(fn (WorkshopConsumableUsage $item): float => (float) $item->total_biaya), 2);

        $totalConsumableQty = round((float) $monthlyConsumables
            ->sum(fn (WorkshopConsumableUsage $item): float => (float) $item->qty), 3);

        $osDetail = $this->resolveOsDetail($year, $month);
        $totalOsRp = $osDetail['total_biaya_os'];
        $totalDeductionsRp = round($totalOsRp + $totalConsumableRp, 2);
        $netEfficiencyRp = round($totalHematRp - $totalDeductionsRp, 2);

        // Rasio efisiensi bersih: max(0, (Potensi Pihak Ke-3 - (Biaya OS + Consumable)) / Potensi Pihak Ke-3 * 100)
        $efficiencyRatioPercent = $totalHematRp > 0
            ? round(max(0.0, ($netEfficiencyRp / $totalHematRp) * 100), 1)
            : 0.0;

        $consumableVsSavingsPercent = $totalHematRp > 0
            ? round(min(100.0, ($totalConsumableRp / $totalHematRp) * 100), 1)
            : 0.0;

        $operationalVsSavingsPercent = $totalHematRp > 0
            ? round(min(100.0, ($totalDeductionsRp / $totalHematRp) * 100), 1)
            : 0.0;

        $topCategories = $monthlyConsumables
            ->groupBy(fn (WorkshopConsumableUsage $item): string => trim((string) ($item->kategori ?: 'Lainnya')))
            ->map(fn (Collection $group, string $kategori): array => [
                'kategori' => $kategori,
                'total_rp' => round((float) $group->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->total_biaya), 2),
                'total_qty' => round((float) $group->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->qty), 3),
            ])
            ->sortByDesc('total_rp')
            ->values()
            ->take(2)
            ->all();

        $topConsumables = $monthlyConsumables
            ->groupBy(fn (WorkshopConsumableUsage $item): string => mb_strtoupper(trim($item->nama_barang)).'|'.trim((string) $item->satuan))
            ->map(function (Collection $group): array {
                /** @var WorkshopConsumableUsage $first */
                $first = $group->first();
                $uidAppsheet = $group
                    ->map(fn (WorkshopConsumableUsage $row): string => trim((string) ($row->uid_appsheet ?: $row->consumablePrice?->uid_appsheet ?: '')))
                    ->first(fn (string $uid): bool => $uid !== '') ?: null;

                return [
                    'nama_barang' => $first->nama_barang,
                    'uid_appsheet' => $uidAppsheet,
                    'kategori' => $first->kategori ?: 'Consumable',
                    'satuan' => $first->satuan ?: 'Pcs',
                    'total_rp' => round((float) $group->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->total_biaya), 2),
                    'total_qty' => round((float) $group->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->qty), 3),
                    'image_url' => null,
                ];
            })
            ->sortByDesc('total_rp')
            ->values()
            ->all();

        $trendSixMonths = $this->buildSixMonthTrend($year, $month > 0 ? $month : 12, $tipeOrder, $sumberMaterial);

        $latestScraps = ScrapMaterialUsage::query()
            ->when(
                in_array($tipeOrder, [ScrapMaterialUsage::TIPE_BENGKEL, ScrapMaterialUsage::TIPE_JASA], true),
                fn ($query) => $query->where('tipe_order', $tipeOrder),
            )
            ->when(
                in_array($sumberMaterial, [ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS, ScrapMaterialUsage::SUMBER_MATERIAL_BARU], true),
                fn ($query) => $query->where('sumber_material', $sumberMaterial),
            )
            ->whereYear('tanggal', $year)
            ->when($month > 0, fn ($query) => $query->whereMonth('tanggal', $month))
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        return [
            'kpi' => [
                'scrap_orders_count' => $scrapOrdersCount,
                'scrap_rows_count' => $monthlyScraps->count(),
                'bengkel_kg' => $bengkelKg,
                'jasa_kg' => $jasaKg,
                'total_kg' => $totalKg,
                'bengkel_kg_share' => $bengkelKgShare,
                'scrap_only_kg' => $scrapOnlyKg,
                'scrap_only_rp' => $scrapOnlyRp,
                'new_material_kg' => $newMaterialKg,
                'new_material_rp' => $newMaterialRp,
                'hemat_bengkel_rp' => $hematBengkelRp,
                'hemat_jasa_rp' => $hematJasaRp,
                'total_hemat_rp' => $totalHematRp,
                'total_os_rp' => $totalOsRp,
                'os_is_configured' => $osDetail['is_configured'],
                'os_detail' => $osDetail,
                'total_deductions_rp' => $totalDeductionsRp,
                'efficiency_ratio_percent' => $efficiencyRatioPercent,
                'total_consumable_rp' => $totalConsumableRp,
                'total_consumable_qty' => $totalConsumableQty,
                'consumable_vs_savings_percent' => $consumableVsSavingsPercent,
                'operational_vs_savings_percent' => $operationalVsSavingsPercent,
                'consumable_ring_percent' => min(100.0, max(0.0, $consumableVsSavingsPercent)),
                'top_categories' => $topCategories,
                'net_savings_rp' => $netEfficiencyRp,
            ],
            'trend' => $trendSixMonths,
            'top_consumables' => $topConsumables,
            'latest_scraps' => $latestScraps,
        ];
    }

    /**
     * Bangun data rekap bulanan untuk Tab 4 (Rekap & PDF) serta 3 dokumen PDF.
     *
     * @return array<string, mixed>
     */
    public function buildMonthlyRecap(
        int $year,
        int $month,
        string $tipeOrder = 'all',
        string $sumberMaterial = 'all',
    ): array {
        $scrapItems = ScrapMaterialUsage::query()
            ->whereYear('tanggal', $year)
            ->when($month > 0, fn ($query) => $query->whereMonth('tanggal', $month))
            ->when(
                in_array($tipeOrder, [ScrapMaterialUsage::TIPE_BENGKEL, ScrapMaterialUsage::TIPE_JASA], true),
                fn ($query) => $query->where('tipe_order', $tipeOrder),
            )
            ->when(
                in_array($sumberMaterial, [ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS, ScrapMaterialUsage::SUMBER_MATERIAL_BARU], true),
                fn ($query) => $query->where('sumber_material', $sumberMaterial),
            )
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $scrapByOrder = $scrapItems
            ->groupBy(function (ScrapMaterialUsage $item): string {
                $orderKey = trim((string) ($item->nomor_order ?? ''));

                return $orderKey !== ''
                    ? 'ORDER:'.mb_strtoupper($orderKey).'|'.$item->tipe_order
                    : 'MANUAL:'.$item->id;
            })
            ->map(function (Collection $group): array {
                /** @var ScrapMaterialUsage $first */
                $first = $group->first();
                $scrapCount = $group->filter(fn (ScrapMaterialUsage $r): bool => $r->isScrapMaterial())->count();
                $newCount = $group->count() - $scrapCount;

                return [
                    'nomor_order' => $first->nomor_order ?: 'NON-ORDER',
                    'tipe_order' => $first->tipe_order,
                    'tipe_label' => $first->tipeLabel(),
                    'sumber_summary' => $scrapCount > 0 && $newCount > 0
                        ? 'Campuran (Scrap + Baru)'
                        : ($scrapCount > 0 ? 'Material Bekas (Scrap)' : 'Material Baru / Fabrikasi'),
                    'nama_pekerjaan' => $first->nama_pekerjaan,
                    'unit_kerja' => $first->unit_kerja,
                    'seksi' => $first->seksi,
                    'tanggal_awal' => $group->min(fn (ScrapMaterialUsage $row) => $row->tanggal?->format('Y-m-d')),
                    'jumlah_item' => $group->count(),
                    'materials_summary' => $group
                        ->map(fn (ScrapMaterialUsage $row): string => $row->nama_material_bekas.' ('.number_format((float) $row->berat_kg, 2, ',', '.').' Kg)')
                        ->implode(', '),
                    'items' => $group->values(),
                    'total_berat_kg' => round((float) $group->sum(fn (ScrapMaterialUsage $row): float => (float) $row->berat_kg), 3),
                    'total_penghematan' => round((float) $group->sum(fn (ScrapMaterialUsage $row): float => (float) $row->total_penghematan), 2),
                ];
            })
            ->values();

        $consumableItems = WorkshopConsumableUsage::query()
            ->whereYear('tanggal', $year)
            ->when($month > 0, fn ($query) => $query->whereMonth('tanggal', $month))
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $consumableByItem = $consumableItems
            ->groupBy(fn (WorkshopConsumableUsage $item): string => mb_strtoupper(trim($item->nama_barang)).'|'.trim((string) $item->satuan))
            ->map(function (Collection $group): array {
                /** @var WorkshopConsumableUsage $first */
                $first = $group->first();
                $totalQty = round((float) $group->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->qty), 3);
                $totalBiaya = round((float) $group->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->total_biaya), 2);
                $avgUnitPrice = $totalQty > 0 ? round($totalBiaya / $totalQty, 2) : (float) $first->harga_satuan;

                return [
                    'uid_appsheet' => $first->uid_appsheet,
                    'nama_barang' => $first->nama_barang,
                    'kategori' => $first->kategori ?: '-',
                    'satuan' => $first->satuan ?: 'Pcs',
                    'transaksi_count' => $group->count(),
                    'total_qty' => $totalQty,
                    'harga_satuan' => $avgUnitPrice,
                    'total_biaya' => $totalBiaya,
                ];
            })
            ->sortByDesc('total_biaya')
            ->values();

        $osDetail = $this->resolveOsDetail($year, $month);

        $scrapBengkelKg = round((float) $scrapItems->where('tipe_order', ScrapMaterialUsage::TIPE_BENGKEL)->sum(fn ($r) => (float) $r->berat_kg), 3);
        $scrapJasaKg = round((float) $scrapItems->where('tipe_order', ScrapMaterialUsage::TIPE_JASA)->sum(fn ($r) => (float) $r->berat_kg), 3);
        $scrapBengkelRp = round((float) $scrapItems->where('tipe_order', ScrapMaterialUsage::TIPE_BENGKEL)->sum(fn ($r) => (float) $r->total_penghematan), 2);
        $scrapJasaRp = round((float) $scrapItems->where('tipe_order', ScrapMaterialUsage::TIPE_JASA)->sum(fn ($r) => (float) $r->total_penghematan), 2);
        $totalPotensiRp = round($scrapBengkelRp + $scrapJasaRp, 2);

        $scrapOnlyItems = $scrapItems->filter(fn (ScrapMaterialUsage $r): bool => $r->isScrapMaterial());
        $newMatItems = $scrapItems->reject(fn (ScrapMaterialUsage $r): bool => $r->isScrapMaterial());
        $scrapOnlyKg = round((float) $scrapOnlyItems->sum(fn ($r) => (float) $r->berat_kg), 3);
        $scrapOnlyRp = round((float) $scrapOnlyItems->sum(fn ($r) => (float) $r->total_penghematan), 2);
        $newMaterialKg = round((float) $newMatItems->sum(fn ($r) => (float) $r->berat_kg), 3);
        $newMaterialRp = round((float) $newMatItems->sum(fn ($r) => (float) $r->total_penghematan), 2);

        $totalConsumableRp = round((float) $consumableItems->sum(fn ($r) => (float) $r->total_biaya), 2);
        $totalConsumableQty = round((float) $consumableItems->sum(fn ($r) => (float) $r->qty), 3);
        $totalOsRp = $osDetail['total_biaya_os'];
        $totalDeductionsRp = round($totalOsRp + $totalConsumableRp, 2);

        return [
            'period_label' => self::periodLabel($year, $month),
            'is_yearly' => $month === 0,
            'scrap_items' => $scrapItems,
            'scrap_by_order' => $scrapByOrder,
            'consumable_items' => $consumableItems,
            'consumable_by_item' => $consumableByItem,
            'os_detail' => $osDetail,
            'totals' => [
                'scrap_orders_count' => $scrapByOrder->count(),
                'scrap_rows_count' => $scrapItems->count(),
                'scrap_bengkel_kg' => $scrapBengkelKg,
                'scrap_jasa_kg' => $scrapJasaKg,
                'scrap_total_kg' => round($scrapBengkelKg + $scrapJasaKg, 3),
                'scrap_bengkel_rp' => $scrapBengkelRp,
                'scrap_jasa_rp' => $scrapJasaRp,
                'scrap_total_rp' => $totalPotensiRp,
                'scrap_only_kg' => $scrapOnlyKg,
                'scrap_only_rp' => $scrapOnlyRp,
                'new_material_kg' => $newMaterialKg,
                'new_material_rp' => $newMaterialRp,
                'consumable_items_count' => $consumableByItem->count(),
                'consumable_rows_count' => $consumableItems->count(),
                'consumable_total_qty' => $totalConsumableQty,
                'consumable_total_rp' => $totalConsumableRp,
                'os_is_configured' => $osDetail['is_configured'],
                'os_total_rp' => $totalOsRp,
                'total_deductions_rp' => $totalDeductionsRp,
                'net_efficiency_rp' => round($totalPotensiRp - $totalDeductionsRp, 2),
            ],
        ];
    }

    /**
     * @return array{
     *     exists: bool,
     *     is_configured: bool,
     *     months_count: int,
     *     jumlah_personil: int,
     *     gaji_pokok_per_personil: float,
     *     total_gaji_pokok: float,
     *     lembur_fabrikasi: float,
     *     lembur_refurbish: float,
     *     total_lembur: float,
     *     total_biaya_os: float,
     *     catatan: ?string
     * }
     */
    public function resolveOsDetail(int $year, int $month): array
    {
        if ($month > 0) {
            $osCost = WorkshopOsLaborCost::query()
                ->where('year', $year)
                ->where('month', $month)
                ->first();

            return $this->formatOsDetail($osCost);
        }

        $yearlyRows = WorkshopOsLaborCost::query()
            ->where('year', $year)
            ->orderBy('month')
            ->get();

        if ($yearlyRows->isEmpty()) {
            return $this->formatOsDetail(null);
        }

        /** @var WorkshopOsLaborCost $latest */
        $latest = $yearlyRows->last();
        $totalGajiPokok = round((float) $yearlyRows->sum(fn (WorkshopOsLaborCost $row): float => (float) $row->total_gaji_pokok), 2);
        $lemburFab = round((float) $yearlyRows->sum(fn (WorkshopOsLaborCost $row): float => (float) $row->lembur_fabrikasi), 2);
        $lemburRef = round((float) $yearlyRows->sum(fn (WorkshopOsLaborCost $row): float => (float) $row->lembur_refurbish), 2);
        $totalBiayaOs = round((float) $yearlyRows->sum(fn (WorkshopOsLaborCost $row): float => (float) $row->total_biaya_os), 2);
        $monthsCount = $yearlyRows->count();

        return [
            'exists' => true,
            'is_configured' => $totalBiayaOs > 0,
            'months_count' => $monthsCount,
            'jumlah_personil' => (int) $latest->jumlah_personil,
            'gaji_pokok_per_personil' => round((float) $latest->gaji_pokok_per_personil, 2),
            'total_gaji_pokok' => $totalGajiPokok,
            'lembur_fabrikasi' => $lemburFab,
            'lembur_refurbish' => $lemburRef,
            'total_lembur' => round($lemburFab + $lemburRef, 2),
            'total_biaya_os' => $totalBiayaOs,
            'catatan' => sprintf('Akumulasi %d bulan pada tahun %d', $monthsCount, $year),
        ];
    }

    /**
     * @return array{
     *     exists: bool,
     *     is_configured: bool,
     *     months_count: int,
     *     jumlah_personil: int,
     *     gaji_pokok_per_personil: float,
     *     total_gaji_pokok: float,
     *     lembur_fabrikasi: float,
     *     lembur_refurbish: float,
     *     total_lembur: float,
     *     total_biaya_os: float,
     *     catatan: ?string
     * }
     */
    private function formatOsDetail(?WorkshopOsLaborCost $osCost): array
    {
        if ($osCost === null) {
            return [
                'exists' => false,
                'is_configured' => false,
                'months_count' => 0,
                'jumlah_personil' => 0,
                'gaji_pokok_per_personil' => 0.0,
                'total_gaji_pokok' => 0.0,
                'lembur_fabrikasi' => 0.0,
                'lembur_refurbish' => 0.0,
                'total_lembur' => 0.0,
                'total_biaya_os' => 0.0,
                'catatan' => null,
            ];
        }

        $totalBiayaOs = round((float) $osCost->total_biaya_os, 2);

        return [
            'exists' => true,
            'is_configured' => $totalBiayaOs > 0,
            'months_count' => 1,
            'jumlah_personil' => (int) $osCost->jumlah_personil,
            'gaji_pokok_per_personil' => round((float) $osCost->gaji_pokok_per_personil, 2),
            'total_gaji_pokok' => round((float) $osCost->total_gaji_pokok, 2),
            'lembur_fabrikasi' => round((float) $osCost->lembur_fabrikasi, 2),
            'lembur_refurbish' => round((float) $osCost->lembur_refurbish, 2),
            'total_lembur' => $osCost->totalLembur(),
            'total_biaya_os' => $totalBiayaOs,
            'catatan' => $osCost->catatan,
        ];
    }

    /**
     * @return array{months: list<array<string, mixed>>, max_value: float}
     */
    private function buildSixMonthTrend(int $year, int $month, string $tipeOrder, string $sumberMaterial): array
    {
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();
        $startDate = $endDate->copy()->subMonths(5)->startOfMonth();

        $scraps = ScrapMaterialUsage::query()
            ->whereBetween('tanggal', [$startDate->toDateString(), $endDate->toDateString()])
            ->when(
                in_array($tipeOrder, [ScrapMaterialUsage::TIPE_BENGKEL, ScrapMaterialUsage::TIPE_JASA], true),
                fn ($query) => $query->where('tipe_order', $tipeOrder),
            )
            ->when(
                in_array($sumberMaterial, [ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS, ScrapMaterialUsage::SUMBER_MATERIAL_BARU], true),
                fn ($query) => $query->where('sumber_material', $sumberMaterial),
            )
            ->get(['tanggal', 'tipe_order', 'total_penghematan']);

        $consumables = WorkshopConsumableUsage::query()
            ->whereBetween('tanggal', [$startDate->toDateString(), $endDate->toDateString()])
            ->get(['tanggal', 'total_biaya']);

        $osCosts = WorkshopOsLaborCost::query()
            ->whereBetween('year', [(int) $startDate->year, (int) $endDate->year])
            ->get()
            ->keyBy(fn (WorkshopOsLaborCost $item): string => sprintf('%04d-%02d', $item->year, $item->month));

        $months = [];
        $maxVal = 0.0;

        for ($offset = 5; $offset >= 0; $offset--) {
            $cursor = $endDate->copy()->startOfMonth()->subMonths($offset);
            $ym = $cursor->format('Y-m');
            $mNum = (int) $cursor->format('n');

            $hematBengkel = round((float) $scraps
                ->filter(fn (ScrapMaterialUsage $row): bool => $row->tanggal?->format('Y-m') === $ym && $row->tipe_order === ScrapMaterialUsage::TIPE_BENGKEL)
                ->sum(fn (ScrapMaterialUsage $row): float => (float) $row->total_penghematan), 2);

            $hematJasa = round((float) $scraps
                ->filter(fn (ScrapMaterialUsage $row): bool => $row->tanggal?->format('Y-m') === $ym && $row->tipe_order === ScrapMaterialUsage::TIPE_JASA)
                ->sum(fn (ScrapMaterialUsage $row): float => (float) $row->total_penghematan), 2);

            $consumableRp = round((float) $consumables
                ->filter(fn (WorkshopConsumableUsage $row): bool => $row->tanggal?->format('Y-m') === $ym)
                ->sum(fn (WorkshopConsumableUsage $row): float => (float) $row->total_biaya), 2);

            $biayaOsRp = isset($osCosts[$ym]) ? round((float) $osCosts[$ym]->total_biaya_os, 2) : 0.0;
            $totalOperasionalRp = round($consumableRp + $biayaOsRp, 2);
            $efisiensiBersihRp = round(($hematBengkel + $hematJasa) - $totalOperasionalRp, 2);

            $maxVal = max($maxVal, $hematBengkel, $hematJasa, $totalOperasionalRp);

            $months[] = [
                'ym' => $ym,
                'label' => (self::MONTH_LABELS_SHORT[$mNum] ?? '').' '.$cursor->format('y'),
                'hemat_bengkel' => $hematBengkel,
                'hemat_jasa' => $hematJasa,
                'consumable' => $consumableRp,
                'biaya_os' => $biayaOsRp,
                'total_operasional' => $totalOperasionalRp,
                'efisiensi_bersih' => $efisiensiBersihRp,
                'hemat_bengkel_short' => self::formatCompactRupiah($hematBengkel),
                'hemat_jasa_short' => self::formatCompactRupiah($hematJasa),
                'consumable_short' => self::formatCompactRupiah($totalOperasionalRp),
            ];
        }

        $safeMax = $maxVal > 0 ? $maxVal : 1.0;

        foreach ($months as &$entry) {
            $entry['hemat_bengkel_pct'] = round(($entry['hemat_bengkel'] / $safeMax) * 100, 2);
            $entry['hemat_jasa_pct'] = round(($entry['hemat_jasa'] / $safeMax) * 100, 2);
            $entry['consumable_pct'] = round(($entry['total_operasional'] / $safeMax) * 100, 2);
        }
        unset($entry);

        return [
            'months' => $months,
            'max_value' => $maxVal,
        ];
    }
}
