@php
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    $workshopMonth = $workshopDashboard['filters']['month'];
    $workshopYear = $workshopDashboard['filters']['year'];
    $workshopSummary = $workshopDashboard['summary'];
    $heroTitle = $workshopMonth === null ? 'Periode '.$workshopYear : $months[$workshopMonth].' '.$workshopYear;
    $heroMetricLabel = 'Penyelesaian Order';
    $heroMetric = number_format($workshopSummary['completed'], 0, ',', '.')
        .' / '.number_format($workshopSummary['total'], 0, ',', '.');
    $heroIndicator = number_format($workshopSummary['completion_percentage'], 2, ',', '.').'% Selesai';
@endphp

<style>
    .dashboard-header {
        display: grid;
        align-items: center;
        gap: 0.9rem 1.5rem;
        padding: clamp(0.85rem, 1.15vw, 1.2rem) clamp(0.85rem, 1.65vw, 1.65rem);
        border: 1px solid #1a3455;
        border-radius: 1.15rem;
        color: #fff;
        background-color: #102746;
        background-image:
            linear-gradient(90deg, #102746 0%, #102746 26%, rgb(16 39 70 / 91%) 50%, rgb(20 48 84 / 62%) 78%, rgb(57 47 51 / 52%) 100%),
            url('{{ asset('assets/branding/illustrations/bg-login.jpg') }}');
        background-position: center, right 42%;
        background-repeat: no-repeat;
        background-size: cover;
    }

    .dashboard-header h1 {
        font-size: clamp(1.25rem, 2.15vw, 2.45rem);
        font-weight: 750;
        line-height: 1.12;
        letter-spacing: -0.025em;
        overflow-wrap: anywhere;
    }

    .dashboard-header .dashboard-stat {
        min-width: 0;
        padding: 0.75rem 1rem;
        border: 1px solid rgb(203 220 240 / 19%);
        border-radius: 0.95rem;
        background: rgb(10 24 47 / 84%);
    }

    .dashboard-stat-value {
        font-size: clamp(1.35rem, 2.1vw, 2.35rem);
        font-weight: 750;
        line-height: 1.15;
        letter-spacing: -0.02em;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    .dashboard-header .dashboard-filter {
        color-scheme: dark;
        min-height: 2rem;
        background-color: #1c3759;
        color: #f8fafc;
    }

    .admin-compact .dashboard-header select.dashboard-filter {
        padding: 0.35rem 0.55rem !important;
        font-size: 0.85rem !important;
    }

    .admin-compact .dashboard-header select.dashboard-switch {
        min-height: 2rem;
        padding: 0.33rem 0.5rem !important;
        font-size: 0.83rem !important;
        color: #63e6da;
        background-color: #153254;
        color-scheme: dark;
    }

    .dashboard-header select:focus-visible {
        outline: 2px solid #63e6da;
        outline-offset: 2px;
    }

    @media (min-width: 1024px) {
        .dashboard-header {
            grid-template-columns: minmax(0, 1fr) minmax(13rem, auto);
        }

        .dashboard-header .dashboard-stat {
            text-align: right;
        }
    }

    @media (max-width: 639px) {
        .dashboard-header {
            background-image:
                linear-gradient(105deg, #102746, rgb(16 39 70 / 87%) 72%, rgb(20 48 84 / 74%)),
                url('{{ asset('assets/branding/illustrations/bg-login.jpg') }}');
        }

        .dashboard-header .dashboard-stat {
            padding: 0.65rem 0.75rem;
        }
    }
</style>

<header class="dashboard-header lg:sticky lg:top-[60px] lg:z-10">
    <div class="min-w-0 space-y-1.5">
        <form id="dashboardTypeForm" method="GET" action="{{ route('admin.dashboard') }}" class="flex min-w-0 items-center gap-2">
            <label for="dashboardTypeSelector" class="sr-only">Pilih dashboard</label>
            <select
                id="dashboardTypeSelector"
                name="dashboard"
                class="dashboard-switch min-w-0 max-w-full rounded-lg border border-white/20 font-bold tracking-[0.06em] transition hover:border-teal-300/60"
            >
                <option value="jasa">DASHBOARD BIAYA JASA</option>
                <option value="bengkel" selected>DASHBOARD PEKERJAAN BENGKEL</option>
            </select>
            <noscript><button type="submit">Terapkan</button></noscript>
        </form>

        <h1>{{ $heroTitle }}</h1>
        <p class="text-sm leading-snug text-slate-200">
            Section of Workshop
        </p>

        <form id="dashboardWorkshopFilter" method="GET" action="{{ route('admin.dashboard') }}" class="grid w-full min-w-0 max-w-xs grid-cols-2 items-end gap-2">
            <input type="hidden" name="dashboard" value="bengkel">
            <label for="dashboardWorkshopYear" class="block min-w-0">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-300">Tahun</span>
                <select id="dashboardWorkshopYear" name="workshop_year" class="dashboard-filter mt-1 w-full rounded-lg border border-white/20 font-semibold">
                    @foreach ($workshopDashboard['available_years'] as $year)
                        <option value="{{ $year }}" @selected($workshopYear === $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </label>
            <label for="dashboardWorkshopMonth" class="block min-w-0">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-300">Bulan</span>
                <select id="dashboardWorkshopMonth" name="workshop_month" class="dashboard-filter mt-1 w-full rounded-lg border border-white/20 font-semibold">
                    <option value="all" @selected($workshopMonth === null)>Semua Bulan</option>
                    @foreach ($months as $month => $label)
                        <option value="{{ $month }}" @selected($workshopMonth === $month)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button type="submit">Terapkan</button></noscript>
        </form>
    </div>

    <aside class="dashboard-stat">
        <div class="text-xs font-bold uppercase tracking-wider text-slate-300">{{ $heroMetricLabel }}</div>
        <div class="dashboard-stat-value mt-1.5">{{ $heroMetric }}</div>
        <div class="mt-2 inline-flex items-center gap-2 rounded-full border border-teal-300/35 bg-teal-400/10 px-2.5 py-1 text-xs font-semibold text-teal-200">
            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>
            {{ $heroIndicator }}
        </div>
    </aside>
</header>
