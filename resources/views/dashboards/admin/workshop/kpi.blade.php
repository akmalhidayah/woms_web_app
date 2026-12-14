@php
    $workshopSummary = $workshopDashboard['summary'];
    $workshopYear = $workshopDashboard['filters']['year'];
    $workshopMonth = $workshopDashboard['filters']['month'];
    $workshopMonthLabel = $workshopMonth === null
        ? 'Semua Bulan'
        : \Illuminate\Support\Carbon::createFromDate($workshopYear, $workshopMonth, 1)->locale('id')->translatedFormat('F');

    $workshopKpis = [
        ['label' => 'Total Order', 'value' => $workshopSummary['total'], 'caption' => 'total order', 'tone' => 'navy'],
        ['label' => 'Dalam Proses', 'value' => $workshopSummary['in_progress'], 'caption' => 'dari total', 'tone' => 'gold'],
        ['label' => 'Selesai', 'value' => $workshopSummary['completed'], 'caption' => 'selesai', 'tone' => 'teal'],
        ['label' => 'Belum Selesai', 'value' => $workshopSummary['incomplete'], 'caption' => 'tersisa', 'tone' => 'blue'],
        ['label' => 'Order Dijasakan', 'value' => $workshopSummary['outsourced'], 'caption' => 'dijasakan', 'tone' => 'ocean'],
    ];
@endphp

<section class="dashboard-panel">
    <div class="workshop-panel-heading">
        <h2 class="dashboard-heading">
            <span class="dashboard-panel-icon workshop-icon-mint" aria-hidden="true">
                <i data-lucide="chart-column" class="h-5 w-5"></i>
            </span>
            Ringkasan Pekerjaan Bengkel
        </h2>
        <span class="workshop-badge">Periode: {{ $workshopYear }} · {{ $workshopMonthLabel }}</span>
    </div>

    <div class="dashboard-kpis workshop-kpis">
        @foreach ($workshopKpis as $kpi)
            @php
                $percentage = $workshopSummary['total'] > 0 ? $kpi['value'] / $workshopSummary['total'] * 100 : 0;
                $percentageLabel = number_format($percentage, $percentage === 0 || $percentage === 100 ? 0 : 2, ',', '.');
            @endphp
            <article class="dashboard-kpi workshop-kpi dashboard-tile-{{ $kpi['tone'] }}">
                <h3>{{ $kpi['label'] }}</h3>
                <div class="workshop-kpi-figures">
                    <div class="dashboard-kpi-amount">{{ number_format($kpi['value'], 0, ',', '.') }}</div>
                    <span>{{ $percentageLabel }}% {{ $kpi['caption'] }}</span>
                </div>
                <div class="dashboard-kpi-track" aria-hidden="true">
                    <span style="width: {{ min(100, max(0, $percentage)) }}%"></span>
                </div>
            </article>
        @endforeach
    </div>
</section>
