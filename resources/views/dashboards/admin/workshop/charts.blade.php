@php
    $workshopSummary = $workshopDashboard['summary'];
    $workshopMaterialsTotal = collect($workshopDashboard['monthly_work_values'])
        ->sum(fn (array $month): float => array_sum($month['regu']));
@endphp

<div class="workshop-completion-grid">
    <section class="dashboard-panel dashboard-panel-mint">
        <h2 class="dashboard-heading">
            <span class="dashboard-panel-icon" aria-hidden="true">
                <i data-lucide="trending-up" class="h-5 w-5"></i>
            </span>
            Persentase Penyelesaian Order per Seksi
        </h2>

        @if ($workshopDashboard['has_orders'])
            <div class="dashboard-chart workshop-completion-chart">
                <canvas id="workshopCompletionChart" role="img" aria-label="Donut penyelesaian Order Pekerjaan Bengkel"></canvas>
            </div>
        @else
            <div class="workshop-empty-chart">
                Belum ada Order Pekerjaan Bengkel pada periode ini.
            </div>
        @endif
    </section>

    @include('dashboards.admin.workshop.regu-summary')
</div>

<div class="workshop-trend-grid">
    <section class="dashboard-panel">
        <div class="workshop-panel-heading">
            <h2 class="dashboard-heading">
                <span class="dashboard-panel-icon workshop-icon-blue" aria-hidden="true">
                    <i data-lucide="chart-spline" class="h-5 w-5"></i>
                </span>
                Grafik Penyelesaian Pekerjaan Bengkel
            </h2>
            <span class="workshop-badge workshop-badge-target">Target {{ $workshopSummary['completion_target'] }}%</span>
        </div>

        @if ($workshopDashboard['trend_has_orders'])
            <div class="dashboard-chart workshop-trend-chart">
                <canvas id="workshopCompletionTrendChart" role="img" aria-label="Grafik penyelesaian Pekerjaan Bengkel"></canvas>
            </div>
        @else
            <div class="workshop-empty-chart">
                Belum ada data penyelesaian Pekerjaan Bengkel pada periode ini.
            </div>
        @endif
    </section>

    <section class="dashboard-panel">
        <div class="workshop-panel-heading">
            <h2 class="dashboard-heading">
                <span class="dashboard-panel-icon workshop-icon-mint" aria-hidden="true">
                    <i data-lucide="layers" class="h-5 w-5"></i>
                </span>
                Nilai Penggunaan Material
            </h2>
            @if ($workshopDashboard['work_values_has_data'])
                <span class="workshop-badge workshop-badge-mint">Total Rp {{ number_format($workshopMaterialsTotal, 0, ',', '.') }}</span>
            @endif
        </div>

        @if ($workshopDashboard['work_values_has_data'])
            <div class="dashboard-chart workshop-trend-chart">
                <canvas id="workshopWorkValueChart" role="img" aria-label="Grafik Nilai Penggunaan Material per Regu"></canvas>
            </div>
        @else
            <div class="workshop-empty-chart">
                Belum ada data nilai pekerjaan pada periode ini.
            </div>
        @endif
    </section>
</div>
