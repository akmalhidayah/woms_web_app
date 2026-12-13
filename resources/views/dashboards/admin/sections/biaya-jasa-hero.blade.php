@php
    $contractPeriodLabel = collect([$periodeKontrak['start'] ?? null, $periodeKontrak['end'] ?? null])
        ->filter()
        ->map(fn (string $date): string => \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('M Y'))
        ->join(' – ');
@endphp

<header class="dashboard-header finance-hero">
    <div class="finance-hero-intro">
        <span class="finance-hero-icon" aria-hidden="true">
            <i data-lucide="layout-dashboard" class="h-6 w-6"></i>
        </span>
        <div class="min-w-0">
            <form id="dashboardTypeForm" method="GET" action="{{ route('admin.dashboard') }}" class="finance-dashboard-picker">
                <label for="dashboardTypeSelector" class="sr-only">Pilih dashboard</label>
                <select id="dashboardTypeSelector" name="dashboard">
                    <option value="jasa" selected>DASHBOARD BIAYA JASA</option>
                    <option value="bengkel">DASHBOARD PEKERJAAN BENGKEL</option>
                </select>
                <i data-lucide="chevron-down" class="pointer-events-none h-4 w-4" aria-hidden="true"></i>
                <noscript><button type="submit">Terapkan</button></noscript>
            </form>
            <p>Monitoring Pagu, Prognosa &amp; Realisasi Kontrak</p>
        </div>
    </div>

    <form id="dashboardGlobalFilter" method="GET" action="{{ route('admin.dashboard') }}" class="finance-hero-filters">
        <label class="finance-filter">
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
        <label class="finance-filter">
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

    <aside class="finance-contract">
        <div class="finance-contract-label">Pagu Kontrak</div>
        <div class="finance-contract-period">{{ $contractPeriodLabel ?: '–' }}</div>
        <div class="finance-contract-amount">Rp. {{ number_format($totalPaguKontrak, 0, ',', '.') }}</div>
    </aside>
</header>
