@php
    $reguThemes = ['blue', 'gold', 'mint'];
@endphp

<section class="dashboard-panel">
    <div class="workshop-panel-heading">
        <h2 class="dashboard-heading">
            <span class="dashboard-panel-icon" aria-hidden="true">
                <i data-lucide="users-round" class="h-5 w-5"></i>
            </span>
            Ringkasan Per Regu
        </h2>

        @if ($workshopDashboard['unknown_regu_count'] > 0)
            <span class="workshop-badge workshop-badge-gold">
                Regu belum ditentukan: {{ $workshopDashboard['unknown_regu_count'] }}
            </span>
        @endif
    </div>

    <div class="workshop-regu-grid">
        @foreach ($workshopDashboard['regu'] as $regu)
            <article class="dashboard-panel dashboard-panel-{{ $reguThemes[$loop->index] ?? 'blue' }} workshop-regu">
                <div class="workshop-regu-heading">
                    <h3>{{ $regu['name'] }}</h3>
                    <span class="workshop-regu-rate">{{ number_format($regu['completion_percentage'], 2, ',', '.') }}%</span>
                </div>
                <div class="dashboard-chart workshop-regu-chart">
                    <canvas data-workshop-regu-chart="{{ $loop->index }}" role="img" aria-label="Grafik {{ $regu['name'] }}"></canvas>
                </div>
            </article>
        @endforeach
    </div>
</section>
