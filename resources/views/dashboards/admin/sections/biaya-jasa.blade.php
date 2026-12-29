@php
    $cleanNumber = function ($x) {
        if ($x === null || $x === '') {
            return 0;
        }

        if (is_int($x) || (is_string($x) && ctype_digit($x))) {
            return (int) $x;
        }

        if (is_numeric($x)) {
            return (int) round((float) $x);
        }

        $trim = trim((string) $x);
        if (str_starts_with($trim, '[') && str_ends_with($trim, ']')) {
            return 0;
        }

        $onlyDigits = preg_replace('/[^\d\-]/', '', (string) $x);
        return ($onlyDigits === '') ? 0 : (int) $onlyDigits;
    };

    $fmt = function ($v) use ($cleanNumber) {
        if (is_array($v)) {
            $sum = 0;
            foreach ($v as $item) {
                $sum += $cleanNumber($item);
            }
            $v = $sum;
        } else {
            $v = $cleanNumber($v);
        }

        return number_format((int) $v, 0, ',', '.');
    };

    $rp = fn ($v) => 'Rp. ' . $fmt($v);

    $maintenanceTargetYear = $maintenanceTargetYear ?? now()->year;
    $maintenanceAnnualTarget = $maintenanceAnnualTarget ?? 0;
    $maintenanceRealization = $maintenanceRealization ?? 0;
    $maintenanceOutstanding = $maintenanceOutstanding ?? 0;
    $maintenancePrognosis = $maintenancePrognosis ?? 0;
    $maintenanceRemainingTarget = $maintenanceRemainingTarget ?? 0;
    $maintenanceTargetUsagePercentageHundredths = $maintenanceTargetUsagePercentageHundredths ?? 0;
    $maintenanceTargetUsagePercentageLabel = $maintenanceTargetUsagePercentageLabel ?? '0';
    $maintenanceTargetUsageProgressWidth = $maintenanceTargetUsageProgressWidth ?? '0';
    $maintenanceLpjStatusAmount = $maintenanceLpjStatusAmount ?? 0;
    $maintenanceInvoiceStatusAmount = $maintenanceInvoiceStatusAmount ?? 0;
    $emptyCategorySummary = [
        'realization' => 0,
        'outstanding' => 0,
        'prognosis' => 0,
        'outstanding_stages' => [
            'hpp' => 0,
            'purchase_order' => 0,
            'lpj_process' => 0,
        ],
    ];
    $nonMaintenanceSummary = array_replace_recursive($emptyCategorySummary, $nonMaintenanceSummary ?? []);
    $capexSummary = array_replace_recursive($emptyCategorySummary, $capexSummary ?? []);
    $financeKpis = [
        ['label' => 'Total Prognosa Biaya', 'amount' => $totalPrognosaBiaya ?? 0, 'percentage' => $prognosaPercentageLabel ?? '0', 'hundredths' => $prognosaPercentageHundredths ?? 0, 'tone' => 'navy'],
        ['label' => 'Realisasi Biaya', 'amount' => $totalRealisasiBiaya ?? 0, 'percentage' => $realisasiPercentageLabel ?? '0', 'hundredths' => $realisasiPercentageHundredths ?? 0, 'tone' => 'teal'],
        ['label' => 'Outstanding Biaya', 'amount' => $totalOutstandingBiaya ?? 0, 'percentage' => $outstandingPercentageLabel ?? '0', 'hundredths' => $outstandingPercentageHundredths ?? 0, 'tone' => 'blue'],
        ['label' => 'Anggaran Tersedia', 'amount' => $totalAnggaranTersedia ?? 0, 'percentage' => $anggaranTersediaPercentageLabel ?? '0', 'hundredths' => $anggaranTersediaPercentageHundredths ?? 0, 'tone' => ($totalAnggaranTersedia ?? 0) < 0 ? 'negative' : 'gold'],
    ];
    $maintenanceStatuses = [
        ['label' => 'Biaya Status LPJ', 'amount' => $maintenanceLpjStatusAmount, 'tone' => 'teal'],
        ['label' => 'Biaya Status Invoice', 'amount' => $maintenanceInvoiceStatusAmount, 'tone' => 'navy'],
    ];
    $maintenanceStatusTotal = $maintenanceLpjStatusAmount + $maintenanceInvoiceStatusAmount;
@endphp

<div id="dashboardJasaContent" class="dashboard-content">
    <section class="general-cost-section dashboard-panel">
        <h2 class="dashboard-heading dashboard-heading-mark">
            <i data-lucide="wallet-cards" class="h-4 w-4" aria-hidden="true"></i>
            GENERAL BIAYA JASA
        </h2>

        <div class="dashboard-kpis">
            @foreach ($financeKpis as $kpi)
                <article class="dashboard-kpi dashboard-tile-{{ $kpi['tone'] }}">
                    <div class="dashboard-tile-header">
                        <h3>{{ $kpi['label'] }}</h3>
                        <span class="dashboard-percent">{{ $kpi['percentage'] }}% dari pagu</span>
                    </div>
                    <div class="dashboard-kpi-amount">{{ $rp($kpi['amount']) }}</div>
                    <div class="dashboard-kpi-track" aria-hidden="true">
                        <span style="width: {{ max(0, min(100, $kpi['hundredths'] / 100)) }}%"></span>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    <div class="main-cost-grid dashboard-columns">
        <div class="dashboard-column">
            <article class="maintenance-panel dashboard-panel dashboard-panel-mint">
                <h2 class="dashboard-heading">
                    <span class="dashboard-panel-icon" aria-hidden="true"><i data-lucide="wrench" class="h-5 w-5"></i></span>
                    PROGNOSA DAN REALISASI BIAYA JASA OPEX PEMELIHARAAN
                </h2>

                <div class="dashboard-maintenance">
                    <section class="dashboard-target">
                        <div class="dashboard-label">Target Tahunan {{ $maintenanceTargetYear }}</div>
                        <div class="dashboard-target-amount">{{ $rp($maintenanceAnnualTarget) }}</div>

                        <div class="dashboard-gauge" style="--dashboard-usage: {{ $maintenanceTargetUsageProgressWidth }}%;">
                            <div class="dashboard-gauge-center">
                                <div class="dashboard-label">Pemakaian</div>
                                <div @class(['dashboard-usage-amount', 'dashboard-negative' => $maintenanceTargetUsagePercentageHundredths > 10000])>
                                    {{ $maintenanceTargetUsagePercentageLabel }}%
                                </div>
                            </div>
                        </div>

                        <div class="dashboard-label">Sisa Target</div>
                        <div @class(['dashboard-target-amount', 'dashboard-negative' => $maintenanceRemainingTarget < 0])>
                            {{ $rp($maintenanceRemainingTarget) }}
                        </div>
                    </section>

                    <section class="dashboard-maintenance-summary">
                        <h3 class="dashboard-label">Ringkasan Biaya</h3>
                        <dl>
                            <div>
                                <dt>Outstanding Biaya</dt>
                                <dd>{{ $rp($maintenanceOutstanding) }}</dd>
                            </div>
                            <div>
                                <dt>Realisasi Biaya</dt>
                                <dd>{{ $rp($maintenanceRealization) }}</dd>
                            </div>
                            <div>
                                <dt>Total Prognosa Biaya</dt>
                                <dd>{{ $rp($maintenancePrognosis) }}</dd>
                            </div>
                        </dl>
                    </section>
                </div>

                <section class="dashboard-monitoring">
                    <h3>Monitoring Realisasi Anggaran Pemeliharaan</h3>
                    <div class="dashboard-status-tiles">
                        @foreach ($maintenanceStatuses as $status)
                            <div class="dashboard-status-tile dashboard-tile-{{ $status['tone'] }}">
                                <div class="dashboard-tile-header">
                                    <h4>{{ $status['label'] }}</h4>
                                    @if ($maintenanceStatusTotal > 0)
                                        <span class="dashboard-percent">{{ number_format(100 * $status['amount'] / $maintenanceStatusTotal, 2, ',', '.') }}%</span>
                                    @endif
                                </div>
                                <div class="dashboard-status-amount">{{ $rp($status['amount']) }}</div>
                            </div>
                        @endforeach
                    </div>
                </section>
            </article>

            <article class="monthly-realization-panel dashboard-panel">
                <div class="dashboard-monthly-header">
                    <h2 class="dashboard-heading dashboard-heading-mark">Realisasi Per Bulan</h2>
                    <div id="monthlyRealizationTotal" class="dashboard-monthly-total">{{ $rp(collect($realizationChartData ?? [])->sum('general')) }}</div>
                </div>

                <div class="dashboard-month-filters">
                    @foreach (['monthlyStartMonth' => 'Dari Bulan', 'monthlyEndMonth' => 'Sampai Bulan'] as $monthSelectId => $monthLabel)
                        <label class="dashboard-filter">
                            <span>{{ $monthLabel }}</span>
                            <select id="{{ $monthSelectId }}">
                                @foreach (['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $monthName)
                                    <option value="{{ $loop->iteration }}" @selected($monthSelectId === 'monthlyEndMonth' && $loop->last)>{{ $monthName }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    <button id="applyMonthlyRealizationFilter" type="button" disabled class="dashboard-apply">Terapkan</button>
                </div>
                <p id="monthlyRealizationFilterStatus" role="status" class="mt-2 text-xs text-slate-700 empty:hidden"></p>

                <div id="monthlyRealizationChartContainer" class="dashboard-chart dashboard-chart-monthly">
                    <canvas id="monthlyRealizationChart" role="img" aria-label="Grafik garis Realisasi Per Bulan"></canvas>
                </div>
                <div id="monthlyRealizationEmptyState" class="mt-3 hidden min-h-[230px] items-center justify-center px-4 text-center text-xs text-slate-500">
                    Tidak ada data realisasi pada periode ini.
                </div>
            </article>
        </div>

        <div class="right-cost-column dashboard-column">
            @foreach ([
                ['title' => 'PROGNOSA DAN REALISASI BIAYA JASA OPEX NON PEMELIHARAAN', 'icon' => 'building-2', 'theme' => 'blue', 'summary' => $nonMaintenanceSummary, 'canvas' => 'nonMaintenanceOutstandingChart'],
                ['title' => 'PROGNOSA DAN REALISASI BIAYA CAPEX', 'icon' => 'landmark', 'theme' => 'gold', 'summary' => $capexSummary, 'canvas' => 'capexOutstandingChart'],
            ] as $costPanel)
                <article class="dashboard-panel dashboard-panel-{{ $costPanel['theme'] }}">
                    <h2 class="dashboard-heading">
                        <span class="dashboard-panel-icon" aria-hidden="true"><i data-lucide="{{ $costPanel['icon'] }}" class="h-5 w-5"></i></span>
                        {{ $costPanel['title'] }}
                    </h2>

                    <dl class="dashboard-category-totals">
                        <div>
                            <dt class="dashboard-label">Total Prognosa Biaya</dt>
                            <dd>{{ $rp($costPanel['summary']['prognosis']) }}</dd>
                        </div>
                        <div>
                            <dt class="dashboard-label">Total Realisasi Biaya</dt>
                            <dd>{{ $rp($costPanel['summary']['realization']) }}</dd>
                        </div>
                    </dl>

                    <section>
                        <h3 class="dashboard-label">Outstanding Biaya</h3>
                        <div class="dashboard-chart dashboard-chart-outstanding">
                            <canvas
                                id="{{ $costPanel['canvas'] }}"
                                role="img"
                                aria-label="Grafik outstanding {{ $costPanel['title'] }}"
                                data-stages='@json($costPanel['summary']['outstanding_stages'])'
                            ></canvas>
                        </div>
                    </section>
                </article>
            @endforeach
        </div>
    </div>

    <section class="bottom-cost-grid dashboard-columns">
        <article class="top-ten-panel dashboard-panel">
            <h2 class="dashboard-heading dashboard-heading-mark">
                <i data-lucide="bar-chart-3" class="h-4 w-4" aria-hidden="true"></i>
                TOP TEN PEMICU BIAYA
            </h2>

            <div class="grid min-w-0 flex-1 grid-cols-1 xl:grid-cols-2">
                <section class="flex min-w-0 flex-col p-3 xl:pr-4">
                    <div class="flex items-center gap-1.5 text-[9px] font-bold tracking-[0.08em] text-slate-700">
                        <span class="dashboard-chart-key"></span>
                        GENERAL
                    </div>
                    <div id="topTenGeneralCostChartContainer" class="relative mt-2 h-[320px] min-w-0 w-full flex-none overflow-hidden">
                        <canvas
                            id="topTenGeneralCostChart"
                            class="h-full w-full"
                            role="img"
                            aria-label="Grafik Top Ten Pemicu Biaya General"
                        ></canvas>
                    </div>
                    <div id="topTenGeneralCostEmptyState" class="hidden flex-1 items-center justify-center px-3 py-8 text-center text-xs text-slate-500">
                        Belum ada data HPP pada periode ini.
                    </div>
                </section>

                <section class="flex min-w-0 flex-col border-t border-slate-300 p-3 xl:border-l xl:border-t-0 xl:pl-4">
                    <div class="flex items-center gap-1.5 text-[9px] font-bold tracking-[0.08em] text-slate-700">
                        <span class="dashboard-chart-key dashboard-chart-key-teal"></span>
                        PEMELIHARAAN
                    </div>
                    <div id="topTenMaintenanceCostChartContainer" class="relative mt-2 h-[320px] min-w-0 w-full flex-none overflow-hidden">
                        <canvas
                            id="topTenMaintenanceCostChart"
                            class="h-full w-full"
                            role="img"
                            aria-label="Grafik Top Ten Pemicu Biaya Pemeliharaan"
                        ></canvas>
                    </div>
                    <div id="topTenMaintenanceCostEmptyState" class="hidden flex-1 items-center justify-center px-3 py-8 text-center text-xs text-slate-500">
                        Belum ada data HPP kategori Pemeliharaan pada periode ini.
                    </div>
                </section>
            </div>
        </article>

        <article class="overhaul-panel dashboard-panel dashboard-panel-gold">
            <h2 class="dashboard-heading">
                <span class="dashboard-panel-icon" aria-hidden="true"><i data-lucide="trending-up" class="h-5 w-5"></i></span>
                PROGNOSA OVERHAUL
            </h2>

            <div class="relative mt-4 min-h-[240px] min-w-0 w-full flex-1 overflow-hidden">
                <canvas
                    id="overhaulPrognosisChart"
                    class="h-full w-full"
                    role="img"
                    aria-label="Grafik Prognosa Biaya Overhaul"
                ></canvas>
            </div>
        </article>
    </section>
</div>
