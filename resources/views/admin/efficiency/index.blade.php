<x-layouts.admin title="Efisiensi & Material Bekas - WOMS">
    @php
        $currentSumber = $sumber ?? 'all';
        $netSavingsHeader = (float) ($dashboard['kpi']['net_savings_rp'] ?? 0);
        $tabs = [
            'dashboard' => ['label' => 'Dashboard', 'icon' => 'layout-grid', 'count' => null],
            'material-bekas' => ['label' => 'Material Bekas', 'icon' => 'layers', 'count' => $stats['scrap_usages_count'] ?? 0],
            'consumable' => ['label' => 'Consumable & Biaya OS', 'icon' => 'wrench', 'count' => $stats['consumable_usages_count'] ?? 0],
            'rekap-pdf' => ['label' => 'Rekap & PDF', 'icon' => 'file-text', 'count' => null],
            'master-harga' => ['label' => 'Master Harga', 'icon' => 'credit-card', 'count' => ($stats['reference_prices_count'] ?? 0) + ($stats['consumable_prices_count'] ?? 0)],
        ];
        $flashSuccess = session('success') ?? session('status');
    @endphp

    <style>
        main:has(.eff-exec-shell) {
            background: #f2f5fa;
        }
        .eff-exec-shell {
            --eff-navy: #102846;
            --eff-navy-2: #193c63;
            --eff-teal: #106f72;
            --eff-teal-2: #137d7e;
            --eff-blue: #1c3b5b;
            --eff-blue-2: #2a517b;
            --eff-gold-bg: #fcf6e9;
            --eff-gold-border: #ebd7af;
            --eff-mint-bg: #f0faf6;
            --eff-mint-border: #cce9df;
        }
        .admin-compact .eff-hero {
            padding: 0.95rem 1.3rem !important;
            border-radius: 1.05rem !important;
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: #ffffff;
            background-color: #0d1f38;
            background-image:
                linear-gradient(90deg, #0d1f38 0%, #102645 38%, rgba(19, 44, 78, 0.94) 72%, rgba(25, 56, 96, 0.85) 100%),
                url('{{ asset('assets/branding/illustrations/bg-login.jpg') }}');
            background-position: center, right 40%;
            background-size: cover;
            box-shadow: 0 6px 18px -10px rgba(13, 31, 56, 0.42);
        }
        @media (min-width: 48rem) and (max-width: 63.99rem) {
            .admin-compact .eff-hero {
                position: -webkit-sticky;
                position: sticky;
                top: 6.1rem;
                z-index: 15;
                box-shadow: 0 -0.5rem 0 0 #ffffff, 0 8px 20px -10px rgba(13, 31, 56, 0.45);
            }
        }
        @media (min-width: 64rem) {
            .admin-compact .eff-hero {
                position: -webkit-sticky;
                position: sticky;
                top: 4.1rem;
                z-index: 15;
                box-shadow: 0 -0.5rem 0 0 #ffffff, 0 8px 20px -10px rgba(13, 31, 56, 0.45);
            }
        }
        .admin-compact .eff-hero-icon {
            width: 2.75rem !important;
            height: 2.75rem !important;
            border-radius: 0.75rem !important;
            border: 1px solid rgba(255, 255, 255, 0.16);
            background: rgba(255, 255, 255, 0.1);
            color: #62e9da;
        }
        .admin-compact .eff-pill-filter {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            border-radius: 9999px !important;
            background: #ffffff;
            padding: 0.25rem 0.7rem !important;
            color: #0f172a;
            font-size: 0.7rem !important;
            font-weight: 700;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.12);
        }
        .admin-compact .eff-pill-filter select {
            border: 0 !important;
            background: transparent !important;
            padding: 0 1.15rem 0 0.15rem !important;
            min-height: 1.25rem !important;
            height: 1.25rem !important;
            font-size: 0.7rem !important;
            font-weight: 700 !important;
            color: #0f172a !important;
            cursor: pointer;
        }
        .admin-compact .eff-pill-filter select:focus {
            outline: none !important;
            box-shadow: none !important;
        }
        .admin-compact .eff-hero-btn-light {
            border-radius: 0.65rem !important;
            background: #ffffff;
            color: #0f172a;
            padding: 0.5rem 0.9rem !important;
            font-size: 0.75rem !important;
            font-weight: 700;
        }
        .admin-compact .eff-hero-btn-primary {
            border-radius: 0.65rem !important;
            background: #3b82f6;
            color: #ffffff;
            padding: 0.5rem 0.95rem !important;
            font-size: 0.75rem !important;
            font-weight: 700;
        }
        .admin-compact .eff-hero-btn-primary:hover {
            background: #2563eb;
        }
        .admin-compact .eff-tab-track {
            display: flex;
            align-items: center;
            gap: 0.35rem;
            width: 100%;
            overflow-x: auto;
            border-radius: 0.8rem !important;
            border: 1px solid #dbe4ef;
            background: #eef3f9;
            padding: 0.3rem !important;
        }
        .admin-compact .eff-tab-item {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            min-width: 9.25rem;
            white-space: nowrap;
            border-radius: 0.55rem !important;
            padding: 0.52rem 1.35rem !important;
            font-size: 0.76rem !important;
            font-weight: 700;
            color: #163052;
            background: transparent;
            border: 0 !important;
        }
        .admin-compact .eff-tab-item:hover {
            background: rgba(255, 255, 255, 0.65);
            color: #0d1f38;
        }
        .admin-compact .eff-tab-item-active,
        .admin-compact .eff-tab-item-active:hover {
            background-color: #0d1f38 !important;
            color: #ffffff !important;
            box-shadow: 0 1px 3px rgba(13, 31, 56, 0.2);
        }
        .admin-compact .eff-tab-count {
            display: inline-flex;
            min-width: 1.35rem;
            align-items: center;
            justify-content: center;
            border-radius: 999px !important;
            padding: 0.1rem 0.42rem !important;
            font-size: 0.65rem !important;
            font-weight: 800;
            line-height: 1rem;
            background: rgba(13, 31, 56, 0.1);
            color: #163052;
        }
        .admin-compact .eff-tab-item-active .eff-tab-count {
            background: rgba(255, 255, 255, 0.22);
            color: #ffffff;
        }
        .admin-compact .eff-panel {
            padding: 1.05rem 1.2rem !important;
            border-radius: 1.05rem !important;
            background: #ffffff;
            border: 1px solid #dce4ee;
        }
        .admin-compact .eff-panel-mint {
            background: var(--eff-mint-bg);
            border-color: var(--eff-mint-border);
        }
        .admin-compact .eff-panel-blue {
            background: #f4f7fc;
            border-color: #d5e1ef;
        }
        .admin-compact .eff-panel-gold {
            background: var(--eff-gold-bg);
            border-color: var(--eff-gold-border);
        }
        .admin-compact .eff-kpi-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.85rem;
        }
        @media (min-width: 640px) {
            .admin-compact .eff-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (min-width: 1024px) {
            .admin-compact .eff-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }
        .admin-compact .eff-kpi-tile {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 0.65rem;
            padding: 0.95rem 1.05rem !important;
            border-radius: 0.85rem !important;
            color: #ffffff;
        }
        .admin-compact .eff-kpi-navy {
            background: linear-gradient(135deg, #102846, #193c63);
        }
        .admin-compact .eff-kpi-teal {
            background: linear-gradient(135deg, #10696d, #137d7e);
        }
        .admin-compact .eff-kpi-blue {
            background: linear-gradient(135deg, #1c3b5b, #2a517b);
        }
        .admin-compact .eff-kpi-gold {
            background: linear-gradient(135deg, #fbf1dd, #f5e4c2);
            border: 1px solid #e8cc99;
            color: #10243e;
        }
        .admin-compact .eff-info-btn {
            padding: 0 !important;
            width: 1.45rem !important;
            height: 1.45rem !important;
            border-radius: 9999px !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .admin-compact .eff-info-popover {
            padding: 0.9rem 1rem !important;
            border-radius: 0.85rem !important;
        }
        .admin-compact .eff-main-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 0.95rem;
        }
        @media (min-width: 1024px) {
            .admin-compact .eff-main-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .admin-compact .eff-right-stack {
            display: grid;
            gap: 0.95rem;
            grid-template-rows: auto minmax(0, 1fr);
        }
        .eff-donut-gauge {
            display: grid;
            place-items: center;
            width: 7.25rem;
            height: 7.25rem;
            padding: 0.72rem;
            border-radius: 9999px;
            background: conic-gradient(#106f72 var(--eff-gauge-pct, 0%), #d3ece3 0);
        }
        .eff-donut-gauge-inner {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
            border-radius: 9999px;
            background: #f0faf6;
        }
        .admin-compact .eff-summary-table th {
            padding: 0.52rem 0.85rem !important;
            font-size: 0.64rem !important;
            letter-spacing: 0.06em;
        }
        .admin-compact .eff-summary-table td {
            padding: 0.62rem 0.85rem !important;
        }
        .admin-compact .eff-split-tile {
            padding: 0.82rem 1rem !important;
        }
        .admin-compact .eff-card {
            border-radius: 1.05rem !important;
            background: #ffffff;
            border: 1px solid #dce4ee;
            overflow: hidden;
        }
        .admin-compact .eff-toolbar {
            padding: 0.85rem 1.25rem !important;
        }
        .admin-compact .eff-subtoolbar {
            padding: 0.72rem 1.25rem !important;
            background: #fafbfd;
        }
        .admin-compact .eff-search-input {
            padding: 0.46rem 0.85rem 0.46rem 2.15rem !important;
            border-radius: 0.6rem !important;
            font-size: 0.76rem !important;
            min-height: 2.15rem;
        }
        .admin-compact .eff-select-input {
            padding: 0.46rem 2rem 0.46rem 0.75rem !important;
            border-radius: 0.6rem !important;
            font-size: 0.76rem !important;
            min-height: 2.15rem;
        }
        .admin-compact .eff-btn-navy {
            border-radius: 0.6rem !important;
            background: #102846;
            color: #ffffff;
            padding: 0.48rem 0.9rem !important;
            font-size: 0.75rem !important;
            font-weight: 600;
            min-height: 2.15rem;
        }
        .admin-compact .eff-btn-navy:hover {
            background: #193c63;
        }
        .admin-compact .eff-btn-blue {
            border-radius: 0.6rem !important;
            background: #2563eb;
            color: #ffffff;
            padding: 0.48rem 0.95rem !important;
            font-size: 0.75rem !important;
            font-weight: 600;
            min-height: 2.15rem;
        }
        .admin-compact .eff-btn-blue:hover {
            background: #1d4ed8;
        }
        .admin-compact .eff-btn-outline {
            border-radius: 0.6rem !important;
            border: 1px solid #d5dee9;
            background: #ffffff;
            color: #1e293b;
            padding: 0.48rem 0.85rem !important;
            font-size: 0.75rem !important;
            font-weight: 600;
            min-height: 2.15rem;
        }
        .admin-compact .eff-btn-outline:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
        }
        .admin-compact .eff-btn-amber-outline {
            border-radius: 0.6rem !important;
            border: 1px solid #eed6a1;
            background: #fdf8ec;
            color: #422006;
            padding: 0.48rem 0.85rem !important;
            font-size: 0.75rem !important;
            font-weight: 600;
            min-height: 2.15rem;
        }
        .admin-compact .eff-btn-amber-outline:hover {
            background: #faefd7;
        }
        .admin-compact .eff-seg-group {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            border-radius: 0.65rem !important;
            border: 1px solid #dbe4ef;
            background: #eef3f9;
            padding: 0.22rem !important;
        }
        .admin-compact .eff-seg-item {
            border-radius: 0.48rem !important;
            padding: 0.36rem 0.85rem !important;
            font-size: 0.74rem !important;
            font-weight: 700;
        }
        .admin-compact .eff-seg-active {
            background: #0d1f38 !important;
            color: #ffffff !important;
            box-shadow: 0 1px 2px rgba(13, 31, 56, 0.16);
        }
        .admin-compact .eff-table th {
            padding: 0.72rem 1.15rem !important;
            font-size: 0.67rem !important;
            font-weight: 700;
            letter-spacing: 0.06em;
            color: #64748b;
            background: #f8fafc;
        }
        .admin-compact .eff-table td {
            padding: 0.8rem 1.15rem !important;
            font-size: 0.76rem !important;
            line-height: 1.25rem;
        }
        .admin-compact .eff-table tfoot td {
            padding: 0.8rem 1.15rem !important;
            font-size: 0.74rem !important;
            background: #f8fafc;
        }
        .admin-compact .eff-recap-cell {
            padding: 1rem 1.25rem !important;
        }
        .admin-compact .eff-section-head {
            padding: 0.78rem 1.25rem !important;
        }
        .admin-compact .eff-icon-btn {
            padding: 0 !important;
            width: 1.85rem !important;
            height: 1.85rem !important;
            border-radius: 0.5rem !important;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        /* Modal Anti-Crushing Rules */
        .admin-compact .efficiency-modal-backdrop {
            padding: 1rem !important;
        }
        @media (min-width: 640px) {
            .admin-compact .efficiency-modal-backdrop {
                padding: 1.5rem !important;
            }
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal {
            border-radius: 1rem !important;
            font-size: 0.875rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-modal-header {
            padding: 1.15rem 1.5rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-modal-body {
            padding: 1.5rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-modal-section {
            padding: 1.25rem !important;
            border-radius: 0.875rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-modal-footer {
            padding: 1rem 1.5rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-summary-bar {
            padding: 0.9rem 1.2rem !important;
            border-radius: 0.75rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal input:not([type="checkbox"]):not([type="radio"]),
        .admin-compact .efficiency-modal-backdrop .efficiency-modal select,
        .admin-compact .efficiency-modal-backdrop .efficiency-modal textarea,
        .admin-compact .efficiency-os-panel input:not([type="checkbox"]):not([type="radio"]),
        .admin-compact .efficiency-os-panel select,
        .admin-compact .efficiency-os-panel textarea {
            font-size: 0.875rem !important;
            line-height: 1.35rem !important;
            padding: 0.625rem 0.875rem !important;
            border-radius: 0.5rem !important;
            min-height: 2.65rem;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal select,
        .admin-compact .efficiency-os-panel select {
            padding-right: 2.25rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal textarea {
            min-height: 4.75rem;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-btn {
            padding: 0.625rem 1.2rem !important;
            font-size: 0.85rem !important;
            line-height: 1.25rem !important;
            border-radius: 0.5rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-pill {
            padding: 0.45rem 0.9rem !important;
            font-size: 0.78rem !important;
            line-height: 1.15rem !important;
        }
        .admin-compact .efficiency-modal-backdrop .efficiency-modal .efficiency-close-btn {
            padding: 0 !important;
            width: 2.25rem !important;
            height: 2.25rem !important;
        }
        .admin-compact .efficiency-os-panel .efficiency-os-header {
            padding: 1rem 1.25rem !important;
        }
        .admin-compact .efficiency-os-panel .efficiency-os-body {
            padding: 1.25rem !important;
        }
    </style>

    <div class="eff-exec-shell order-list-compact space-y-3.5">
        {{-- Dark Navy Sticky Executive Hero Banner --}}
        <section class="eff-hero">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="eff-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="recycle" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">Efisiensi &amp; Material Bekas</h1>

                        {{-- Inline Pill Filters --}}
                        <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                            @if ($activeTab === 'consumable' && ! empty($consumableView))
                                <input type="hidden" name="consumable_view" value="{{ $consumableView }}">
                            @endif
                            @if ($activeTab === 'master-harga' && request()->filled('master_section'))
                                <input type="hidden" name="master_section" value="{{ request('master_section') }}">
                            @endif
                            <label class="eff-pill-filter">
                                <span class="text-slate-500">TAHUN:</span>
                                <select name="year" onchange="this.form.submit()">
                                    @foreach ($yearOptions as $yOpt)
                                        <option value="{{ $yOpt }}" @selected($year === $yOpt)>{{ $yOpt }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="eff-pill-filter">
                                <span class="text-slate-500">BULAN:</span>
                                <select name="month" onchange="this.form.submit()">
                                    <option value="0" @selected($month === 0)>Setahun Penuh</option>
                                    @foreach ($monthOptions as $mNum => $mName)
                                        <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mName }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="eff-pill-filter">
                                <span class="text-slate-500">TIPE:</span>
                                <select name="tipe" onchange="this.form.submit()">
                                    <option value="all" @selected($tipe === 'all')>Semua</option>
                                    <option value="bengkel" @selected($tipe === 'bengkel')>Bengkel</option>
                                    <option value="jasa" @selected($tipe === 'jasa')>Jasa</option>
                                </select>
                            </label>
                            <label class="eff-pill-filter">
                                <span class="text-slate-500">SUMBER:</span>
                                <select name="sumber" onchange="this.form.submit()">
                                    <option value="all" @selected($currentSumber === 'all')>Semua</option>
                                    <option value="material_bekas" @selected($currentSumber === 'material_bekas')>Scrap Bekas</option>
                                    <option value="material_baru" @selected($currentSumber === 'material_baru')>Fabrikasi Baru</option>
                                </select>
                            </label>
                            <noscript>
                                <button type="submit" class="rounded-full bg-white px-3 py-1 text-xs font-bold text-slate-900">Terapkan</button>
                            </noscript>
                        </form>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-4 border-t border-white/10 pt-3 xl:justify-end xl:border-t-0 xl:pt-0">
                    <div class="xl:border-r xl:border-white/15 xl:pr-4 xl:text-right">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-amber-300">EFISIENSI BERSIH ({{ strtoupper($periodShortLabel ?? (($month === 0 ? 'Setahun Penuh' : ($monthOptions[$month] ?? $month)).' '.$year)) }}):</div>
                        <div class="mt-0.5 text-lg font-extrabold tracking-tight {{ $netSavingsHeader < 0 ? 'text-rose-300' : 'text-white' }} sm:text-xl">
                            {{ $netSavingsHeader < 0 ? '- Rp '.number_format(abs($netSavingsHeader), 0, ',', '.') : 'Rp '.number_format($netSavingsHeader, 0, ',', '.') }}
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            href="{{ route('admin.efficiency.pdf.combined', ['year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                            target="_blank"
                            rel="noopener"
                            class="eff-hero-btn-light inline-flex items-center gap-1.5 shadow-xs transition hover:bg-slate-100"
                        >
                            <i data-lucide="file-text" class="h-3.5 w-3.5 text-slate-700"></i>
                            Cetak PDF
                        </a>
                        @if ($activeTab === 'material-bekas')
                            <button
                                type="button"
                                x-data
                                @click="$dispatch('open-scrap-create')"
                                class="eff-hero-btn-primary inline-flex items-center gap-1.5 shadow-xs transition"
                            >
                                <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                                Catat Material
                            </button>
                        @else
                            <a
                                href="{{ route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber, 'open_create' => 1]) }}"
                                class="eff-hero-btn-primary inline-flex items-center gap-1.5 shadow-xs transition"
                            >
                                <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                                Catat Material
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </section>

        {{-- Full-Width Segmented Navigation Tabs --}}
        <nav class="eff-tab-track no-scrollbar" aria-label="Menu Efisiensi & Material Bekas">
            @foreach ($tabs as $tabKey => $tabMeta)
                @php
                    $isActive = $activeTab === $tabKey;
                @endphp
                <a
                    href="{{ route('admin.efficiency.index', ['tab' => $tabKey, 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                    @if ($isActive) aria-current="page" @endif
                    class="eff-tab-item transition {{ $isActive ? 'eff-tab-item-active' : '' }}"
                >
                    <span>{{ $tabMeta['label'] }}</span>
                    @if ($tabMeta['count'] !== null)
                        <span class="eff-tab-count">{{ $tabMeta['count'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>

        @if ($flashSuccess)
            <div class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800">
                <i data-lucide="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600"></i>
                <span>{{ $flashSuccess }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-800">
                <i data-lucide="alert-circle" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
                <div class="font-semibold">Periksa kembali data yang diinput:</div>
                <ul class="mt-1 list-disc space-y-0.5 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($activeTab === 'material-bekas')
            @include('admin.efficiency.partials.material-bekas')
        @elseif ($activeTab === 'consumable')
            @include('admin.efficiency.partials.consumable')
        @elseif ($activeTab === 'rekap-pdf')
            @include('admin.efficiency.partials.rekap-pdf')
        @elseif ($activeTab === 'master-harga')
            @include('admin.efficiency.partials.master-harga')
        @else
            @include('admin.efficiency.partials.dashboard')
        @endif
    </div>
</x-layouts.admin>
