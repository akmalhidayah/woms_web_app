@php
    $isWorkshopDashboard = $activeDashboard === 'bengkel';

    if ($isWorkshopDashboard) {
        $workshopMonths = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
            7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $workshopYear = $workshopDashboard['filters']['year'];
        $workshopMonth = $workshopDashboard['filters']['month'];
    } else {
        $contractPeriodLabel = collect([$periodeKontrak['start'] ?? null, $periodeKontrak['end'] ?? null])
            ->filter()
            ->map(fn (string $date): string => \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('M Y'))
            ->join(' – ');
    }
@endphp

<header class="dashboard-header dashboard-hero {{ $isWorkshopDashboard ? 'workshop-hero' : 'dashboard-hero-finance' }}">
    <div class="dashboard-hero-intro">
        <span class="dashboard-hero-icon" aria-hidden="true">
            <i data-lucide="layout-dashboard" class="h-6 w-6"></i>
        </span>
        <div class="min-w-0">
            <form id="dashboardTypeForm" method="GET" action="{{ route('admin.dashboard') }}" class="dashboard-picker">
                <label for="dashboardTypeSelector" class="sr-only">Pilih dashboard</label>
                <select id="dashboardTypeSelector" name="dashboard">
                    <option value="jasa" @selected(! $isWorkshopDashboard)>DASHBOARD BIAYA JASA</option>
                    <option value="bengkel" @selected($isWorkshopDashboard)>DASHBOARD PEKERJAAN BENGKEL</option>
                </select>
                <i data-lucide="chevron-down" class="pointer-events-none h-4 w-4" aria-hidden="true"></i>
                <noscript><button type="submit">Terapkan</button></noscript>
            </form>
            @if ($isWorkshopDashboard)
                <p>Monitoring Penyelesaian Order &amp; Penggunaan Material Bengkel</p>
            @else
                <p>Monitoring Pagu, Prognosa &amp; Realisasi Kontrak</p>
            @endif
        </div>
    </div>

    @if ($isWorkshopDashboard)
        <form id="dashboardWorkshopFilter" method="GET" action="{{ route('admin.dashboard') }}" class="dashboard-hero-filters workshop-hero-filters">
            <input type="hidden" name="dashboard" value="bengkel">
            <label for="dashboardWorkshopYear" class="dashboard-filter">
                <span>Tahun</span>
                <select id="dashboardWorkshopYear" name="workshop_year">
                    @foreach ($workshopDashboard['available_years'] as $year)
                        <option value="{{ $year }}" @selected($workshopYear === $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </label>
            <label for="dashboardWorkshopMonth" class="dashboard-filter">
                <span>Bulan</span>
                <select id="dashboardWorkshopMonth" name="workshop_month">
                    <option value="all" @selected($workshopMonth === null)>Semua Bulan</option>
                    @foreach ($workshopMonths as $month => $label)
                        <option value="{{ $month }}" @selected($workshopMonth === $month)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button type="submit">Terapkan</button></noscript>
        </form>
    @else
        <form id="dashboardGlobalFilter" method="GET" action="{{ route('admin.dashboard') }}" class="dashboard-hero-filters">
            <label class="dashboard-filter">
                <span>Outline Agreement</span>
                <select id="dashboardOutlineAgreement" name="oa_id">
                    @forelse ($dashboardOutlineAgreements ?? [] as $agreement)
                        <option value="{{ $agreement->id }}" @selected((int) $selectedOutlineAgreementId === (int) $agreement->id)>
                            {{ $agreement->nomor_oa }} — {{ $agreement->nama_kontrak }} — {{ \App\Models\OutlineAgreement::statusOptions()[$agreement->status] ?? ucfirst($agreement->status) }}
                        </option>
                    @empty
                        <option value="">Belum ada Outline Agreement</option>
                    @endforelse
                </select>
            </label>
            <label class="dashboard-filter">
                <span>Tahun</span>
                <select id="dashboardYear" name="year">
                    <option value="all" @selected($selectedDashboardYear === null)>Semua Tahun</option>
                    @foreach ($dashboardAvailableYears ?? [] as $year)
                        <option value="{{ $year }}" @selected((int) $selectedDashboardYear === (int) $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button type="submit">Terapkan</button></noscript>
        </form>

        <aside class="dashboard-contract">
            <div class="dashboard-contract-label">Pagu Kontrak</div>
            <div class="dashboard-contract-period">{{ $contractPeriodLabel ?: '–' }}</div>
            <div class="dashboard-contract-amount">Rp. {{ number_format($totalPaguKontrak, 0, ',', '.') }}</div>
        </aside>
    @endif
</header>
