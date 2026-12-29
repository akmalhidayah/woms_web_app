@php
    $currentSumber = $sumber ?? 'all';
    $kpi = $dashboard['kpi'];
    $trendMonths = $dashboard['trend']['months'] ?? [];
    $topConsumables = $dashboard['top_consumables'] ?? [];
    $latestScraps = $dashboard['latest_scraps'] ?? collect();

    $ringCircumference = 2 * M_PI * 26; // r = 26 -> ~163.36
    $ringOffset = static fn (float $pct): float => round($ringCircumference * (1 - (max(0.0, min(100.0, $pct)) / 100)), 2);

    $topCategories = $kpi['top_categories'] ?? [];
    $catOne = $topCategories[0] ?? ['kategori' => 'Belum ada kategori', 'total_rp' => 0];
    $catTwo = $topCategories[1] ?? ['kategori' => 'Kategori lainnya', 'total_rp' => 0];
@endphp

<div class="space-y-4">
    {{-- Filter & Action Bar --}}
    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3.5 shadow-sm">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-end gap-2.5">
                <input type="hidden" name="tab" value="dashboard">
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Tahun</label>
                    <select name="year" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        @foreach ($yearOptions as $yOpt)
                            <option value="{{ $yOpt }}" @selected($year === $yOpt)>{{ $yOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Bulan</label>
                    <select name="month" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        @foreach ($monthOptions as $mNum => $mName)
                            <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mName }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Tipe</label>
                    <select name="tipe" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        <option value="all" @selected($tipe === 'all')>Semua</option>
                        <option value="bengkel" @selected($tipe === 'bengkel')>Bengkel</option>
                        <option value="jasa" @selected($tipe === 'jasa')>Jasa</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Sumber Material</label>
                    <select name="sumber" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        <option value="all" @selected($currentSumber === 'all')>Semua Pekerjaan</option>
                        <option value="material_bekas" @selected($currentSumber === 'material_bekas')>Khusus Material Bekas (Scrap)</option>
                        <option value="material_baru" @selected($currentSumber === 'material_baru')>Material Baru / Fabrikasi</option>
                    </select>
                </div>
                <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700">
                    <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                    Terapkan
                </button>
            </form>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('admin.efficiency.pdf.combined', ['year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
                >
                    <i data-lucide="printer" class="h-3.5 w-3.5 text-blue-600"></i>
                    Cetak PDF
                </a>
                <a
                    href="{{ route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber, 'open_create' => 1]) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700"
                >
                    <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                    Catat Material Bekas
                </a>
            </div>
        </div>
    </div>

    {{-- Baris 1: 3 Kartu KPI Berwarna + SVG Donut Ring --}}
    <div class="grid grid-cols-1 gap-3.5 lg:grid-cols-3">
        {{-- Card 1: Deep Navy — MATERIAL BEKAS (SCRAP) & VOLUME PEKERJAAN --}}
        <article class="flex items-center justify-between gap-3 rounded-2xl bg-slate-900 p-4 text-white shadow-md ring-1 ring-slate-800">
            <div class="min-w-0 flex-1 space-y-2">
                <div class="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-teal-300">
                    <i data-lucide="layers" class="h-3.5 w-3.5"></i>
                    <span>MATERIAL BEKAS (SCRAP)</span>
                </div>
                <div class="space-y-1 text-xs">
                    <div class="flex items-center justify-between text-slate-300">
                        <span>Order Bengkel</span>
                        <span class="font-bold text-white">{{ number_format($kpi['bengkel_kg'], 2, ',', '.') }} Kg</span>
                    </div>
                    <div class="flex items-center justify-between text-slate-300">
                        <span>Order Jasa</span>
                        <span class="font-bold text-white">{{ number_format($kpi['jasa_kg'], 2, ',', '.') }} Kg</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-white/15 pt-1.5">
                        <span class="font-bold text-slate-200">Total Terpakai</span>
                        <span class="text-sm font-black text-emerald-300">{{ number_format($kpi['total_kg'], 2, ',', '.') }} Kg</span>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-1 pt-0.5 text-[10px] text-slate-400">
                        <span>Scrap Murni: <strong class="text-emerald-300">{{ number_format($kpi['scrap_only_kg'], 1, ',', '.') }} Kg</strong> (Rp {{ number_format($kpi['scrap_only_rp'], 0, ',', '.') }})</span>
                    </div>
                </div>
            </div>

            <div class="relative flex h-20 w-20 shrink-0 items-center justify-center" title="Porsi Bengkel terhadap Total Berat">
                <svg class="h-20 w-20 -rotate-90" viewBox="0 0 64 64">
                    <circle cx="32" cy="32" r="26" fill="none" stroke="rgba(255,255,255,0.14)" stroke-width="6"></circle>
                    <circle
                        cx="32"
                        cy="32"
                        r="26"
                        fill="none"
                        stroke="#34d399"
                        stroke-width="6"
                        stroke-linecap="round"
                        stroke-dasharray="{{ round($ringCircumference, 2) }}"
                        stroke-dashoffset="{{ $ringOffset((float) $kpi['bengkel_kg_share']) }}"
                    ></circle>
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span class="text-xs font-black text-white">{{ number_format($kpi['bengkel_kg_share'], 0) }}%</span>
                    <span class="text-[9px] font-semibold text-slate-300">Bengkel</span>
                </div>
            </div>
        </article>

        {{-- Card 2: Deep Teal — PENGHEMATAN BIAYA & EFISIENSI BERSIH (PIVOT EXCEL) --}}
        <article class="flex items-center justify-between gap-3 rounded-2xl bg-teal-700 p-4 text-white shadow-md ring-1 ring-teal-600">
            <div class="min-w-0 flex-1 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-1">
                    <div class="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-amber-200">
                        <i data-lucide="trending-up" class="h-3.5 w-3.5"></i>
                        <span>PENGHEMATAN BIAYA</span>
                    </div>
                    @if (! $kpi['os_is_configured'])
                        <a
                            href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => $month]) }}#panel-biaya-os"
                            class="inline-flex items-center rounded-full bg-amber-300/20 px-2 py-0.5 text-[9px] font-bold text-amber-100 ring-1 ring-amber-200/40 hover:bg-amber-300/30"
                        >
                            Biaya OS belum diinput
                        </a>
                    @endif
                </div>
                <div class="space-y-1 text-xs">
                    <div class="flex items-center justify-between text-teal-100">
                        <span>Potensi Pihak Ke-3</span>
                        <span class="font-bold text-white">Rp {{ number_format($kpi['total_hemat_rp'], 0, ',', '.') }}</span>
                    </div>
                    <div class="flex items-center justify-between text-teal-100">
                        <span>Biaya OS + Consumable</span>
                        <span class="font-bold text-amber-100">- Rp {{ number_format($kpi['total_deductions_rp'], 0, ',', '.') }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-white/15 pt-1.5">
                        <span class="font-bold text-teal-50">Efisiensi Bersih</span>
                        <span class="text-sm font-black text-amber-200">Rp {{ number_format($kpi['net_savings_rp'], 0, ',', '.') }}</span>
                    </div>
                    <div class="pt-0.5 text-[10px] text-teal-100/85">
                        Bengkel: Rp {{ number_format($kpi['hemat_bengkel_rp'], 0, ',', '.') }} · Jasa: Rp {{ number_format($kpi['hemat_jasa_rp'], 0, ',', '.') }}
                    </div>
                </div>
            </div>

            <div class="relative flex h-20 w-20 shrink-0 items-center justify-center" title="Rasio Efisiensi Bersih ((Potensi Pihak Ke-3 - (Biaya OS + Consumable)) / Potensi Pihak Ke-3)">
                <svg class="h-20 w-20 -rotate-90" viewBox="0 0 64 64">
                    <circle cx="32" cy="32" r="26" fill="none" stroke="rgba(255,255,255,0.16)" stroke-width="6"></circle>
                    <circle
                        cx="32"
                        cy="32"
                        r="26"
                        fill="none"
                        stroke="#fde68a"
                        stroke-width="6"
                        stroke-linecap="round"
                        stroke-dasharray="{{ round($ringCircumference, 2) }}"
                        stroke-dashoffset="{{ $ringOffset((float) $kpi['efficiency_ratio_percent']) }}"
                    ></circle>
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span class="text-xs font-black text-white">{{ number_format($kpi['efficiency_ratio_percent'], 0) }}%</span>
                    <span class="text-[9px] font-semibold text-teal-100">Efisiensi</span>
                </div>
            </div>
        </article>

        {{-- Card 3: Warm Cream — CONSUMABLE BULANAN & BIAYA OS --}}
        <article class="flex items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-amber-950 shadow-sm">
            <div class="min-w-0 flex-1 space-y-2">
                <div class="flex items-center gap-1.5 text-[11px] font-extrabold uppercase tracking-wider text-amber-800">
                    <i data-lucide="flame" class="h-3.5 w-3.5"></i>
                    <span>CONSUMABLE BULANAN</span>
                </div>
                <div class="space-y-1 text-xs">
                    <div class="flex items-center justify-between gap-2 text-amber-900/80">
                        <span class="truncate">{{ $catOne['kategori'] }}</span>
                        <span class="shrink-0 font-bold text-amber-950">Rp {{ number_format($catOne['total_rp'], 0, ',', '.') }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-2 text-amber-900/80">
                        <span class="truncate">{{ $catTwo['kategori'] }}</span>
                        <span class="shrink-0 font-bold text-amber-950">Rp {{ number_format($catTwo['total_rp'], 0, ',', '.') }}</span>
                    </div>
                    <div class="flex items-center justify-between border-t border-amber-300/70 pt-1.5">
                        <span class="font-bold text-amber-900">Total Consumable</span>
                        <span class="text-sm font-black text-amber-950">Rp {{ number_format($kpi['total_consumable_rp'], 0, ',', '.') }}</span>
                    </div>
                    <div class="flex items-center justify-between pt-0.5 text-[10px] text-amber-800">
                        <span>Biaya Tenaga Kerja OS</span>
                        @if ($kpi['os_is_configured'])
                            <span class="font-bold text-amber-950">Rp {{ number_format($kpi['total_os_rp'], 0, ',', '.') }}</span>
                        @else
                            <a href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => $month]) }}#panel-biaya-os" class="font-bold text-amber-700 underline">
                                Biaya OS belum diinput
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            <div class="relative flex h-20 w-20 shrink-0 items-center justify-center" title="Rasio Consumable terhadap Potensi Penghematan">
                <svg class="h-20 w-20 -rotate-90" viewBox="0 0 64 64">
                    <circle cx="32" cy="32" r="26" fill="none" stroke="rgba(217,119,6,0.16)" stroke-width="6"></circle>
                    <circle
                        cx="32"
                        cy="32"
                        r="26"
                        fill="none"
                        stroke="#d97706"
                        stroke-width="6"
                        stroke-linecap="round"
                        stroke-dasharray="{{ round($ringCircumference, 2) }}"
                        stroke-dashoffset="{{ $ringOffset((float) $kpi['consumable_ring_percent']) }}"
                    ></circle>
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span class="text-xs font-black text-amber-950">{{ number_format($kpi['consumable_vs_savings_percent'], 0) }}%</span>
                    <span class="text-[9px] font-semibold text-amber-800">vs Potensi</span>
                </div>
            </div>
        </article>
    </div>

    {{-- Baris 2: 2 Panel Grafik (50 / 50 split) --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        {{-- Left Panel: Grouped Bar Chart "TREN PENGHEMATAN VS CONSUMABLE" --}}
        <section class="flex flex-col justify-between rounded-2xl border border-slate-200 border-t-4 border-t-teal-600 bg-white p-4 shadow-sm">
            <div>
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-900">TREN PENGHEMATAN VS CONSUMABLE &amp; OS</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">Perbandingan 6 bulan terakhir (berakhir {{ $monthOptions[$month] ?? $month }} {{ $year }})</p>
            </div>

            <div class="mt-4">
                <div class="grid h-56 grid-cols-6 items-end gap-2 border-b border-slate-200 px-1 pt-6">
                    @foreach ($trendMonths as $point)
                        @php
                            $peakShortLabel = '';
                            $maxMonthVal = max($point['hemat_bengkel'], $point['hemat_jasa'], $point['total_operasional']);
                            if ($maxMonthVal > 0) {
                                $peakShortLabel = \App\Services\WorkshopEfficiency\WorkshopEfficiencyAnalyticsService::formatCompactRupiah($maxMonthVal);
                            }
                        @endphp
                        <div class="flex h-full flex-col items-center justify-end">
                            @if ($peakShortLabel !== '')
                                <span class="mb-1 whitespace-nowrap text-[9px] font-extrabold text-slate-600">{{ $peakShortLabel }}</span>
                            @endif
                            <div class="flex h-40 w-full items-end justify-center gap-1">
                                <div
                                    class="w-2.5 rounded-t transition-all sm:w-3.5"
                                    style="background-color: #0f2a52; height: {{ max($point['hemat_bengkel'] > 0 ? 6 : 2, $point['hemat_bengkel_pct']) }}%"
                                    title="Potensi Bengkel ({{ $point['label'] }}): Rp {{ number_format($point['hemat_bengkel'], 0, ',', '.') }}"
                                ></div>
                                <div
                                    class="w-2.5 rounded-t transition-all sm:w-3.5"
                                    style="background-color: #0d9488; height: {{ max($point['hemat_jasa'] > 0 ? 6 : 2, $point['hemat_jasa_pct']) }}%"
                                    title="Hemat Jasa ({{ $point['label'] }}): Rp {{ number_format($point['hemat_jasa'], 0, ',', '.') }}"
                                ></div>
                                <div
                                    class="w-2.5 rounded-t transition-all sm:w-3.5"
                                    style="background-color: #f59e0b; height: {{ max($point['total_operasional'] > 0 ? 6 : 2, $point['consumable_pct']) }}%"
                                    title="Consumable + OS ({{ $point['label'] }}): Rp {{ number_format($point['total_operasional'], 0, ',', '.') }} (Cons: Rp {{ number_format($point['consumable'], 0, ',', '.') }} | OS: Rp {{ number_format($point['biaya_os'], 0, ',', '.') }}) | Efisiensi Bersih: Rp {{ number_format($point['efisiensi_bersih'], 0, ',', '.') }}"
                                ></div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 grid grid-cols-6 gap-2 text-center text-[10px] font-bold text-slate-600">
                    @foreach ($trendMonths as $point)
                        <div>{{ $point['label'] }}</div>
                    @endforeach
                </div>

                {{-- Legenda di bawah --}}
                <div class="mt-3 flex flex-wrap items-center justify-center gap-4 border-t border-slate-100 pt-2.5 text-[10px] font-bold text-slate-600">
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background-color: #0f2a52;"></span> Hemat Bengkel</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background-color: #0d9488;"></span> Hemat Jasa</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background-color: #f59e0b;"></span> Consumable + OS</span>
                </div>
            </div>
        </section>

        {{-- Right Panel: Deep Teal Card — Horizontal Progress Bar "TOP CONSUMABLE BULAN INI" --}}
        <section
            x-data="{
                metric: 'rp',
                items: @js($topConsumables),
                sortedItems() {
                    const key = this.metric === 'qty' ? 'total_qty' : 'total_rp';
                    return [...this.items]
                        .sort((a, b) => (Number(b[key]) || 0) - (Number(a[key]) || 0))
                        .slice(0, 5);
                },
                maxMetric() {
                    const list = this.sortedItems();
                    if (!list.length) return 1;
                    const key = this.metric === 'qty' ? 'total_qty' : 'total_rp';
                    return Math.max(1, ...list.map((i) => Number(i[key]) || 0));
                },
                barWidth(item) {
                    const key = this.metric === 'qty' ? 'total_qty' : 'total_rp';
                    const val = Number(item[key]) || 0;
                    return Math.max(4, Math.round((val / this.maxMetric()) * 100));
                },
                formatMetric(item) {
                    if (this.metric === 'qty') {
                        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(item.total_qty) || 0) + ' ' + (item.satuan || 'Pcs');
                    }
                    return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(item.total_rp) || 0));
                }
            }"
            class="flex flex-col justify-between rounded-2xl bg-teal-800 p-4 text-white shadow-md ring-1 ring-teal-700"
        >
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-amber-200">TOP CONSUMABLE BULAN INI</h2>
                    <p class="mt-0.5 text-[11px] text-teal-100/85">5 barang habis pakai teratas ({{ $monthOptions[$month] ?? $month }} {{ $year }})</p>
                </div>

                <div class="inline-flex rounded-lg bg-teal-950/70 p-0.5 text-[11px] font-bold ring-1 ring-white/15">
                    <button
                        type="button"
                        @click="metric = 'rp'"
                        class="rounded-md px-2.5 py-1 transition"
                        :class="metric === 'rp' ? 'bg-amber-300 text-slate-950 shadow-sm' : 'text-teal-100 hover:text-white'"
                    >
                        Rp
                    </button>
                    <button
                        type="button"
                        @click="metric = 'qty'"
                        class="rounded-md px-2.5 py-1 transition"
                        :class="metric === 'qty' ? 'bg-amber-300 text-slate-950 shadow-sm' : 'text-teal-100 hover:text-white'"
                    >
                        Qty
                    </button>
                </div>
            </div>

            <div class="mt-4 flex-1 space-y-3">
                <template x-if="sortedItems().length === 0">
                    <div class="flex h-44 items-center justify-center rounded-xl border border-white/10 bg-teal-950/40 px-4 text-center text-xs text-teal-100/85">
                        Belum ada data pemakaian consumable pada bulan ini. Tarik dari History Consumable atau catat manual di tab Consumable &amp; Biaya OS.
                    </div>
                </template>

                <template x-for="(item, idx) in sortedItems()" :key="item.nama_barang + '-' + idx">
                    <div class="space-y-1">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <span class="truncate font-bold text-white" x-text="(idx + 1) + '. ' + item.nama_barang"></span>
                            <span class="shrink-0 font-extrabold text-amber-200" x-text="formatMetric(item)"></span>
                        </div>
                        <div class="h-2.5 w-full overflow-hidden rounded-full bg-teal-950/70">
                            <div
                                class="h-full rounded-full bg-gradient-to-r from-emerald-300 to-amber-300 transition-all duration-300"
                                :style="'width: ' + barWidth(item) + '%'"
                            ></div>
                        </div>
                    </div>
                </template>
            </div>
        </section>
    </div>

    {{-- Baris 3: Tabel Ringkas PEMAKAIAN MATERIAL BEKAS TERBARU (Selaras gaya tabel Create HPP) --}}
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3.5">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-800">PEMAKAIAN MATERIAL BEKAS TERBARU</h2>
                <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-0.5 text-[10px] font-semibold text-blue-700 ring-1 ring-blue-200">
                    {{ number_format($kpi['scrap_orders_count']) }} Order Bulan Ini
                </span>
            </div>
            <a
                href="{{ route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                class="text-xs font-semibold text-blue-600 hover:underline"
            >
                Lihat Semua &rarr;
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-[11px] text-slate-700">
                <thead class="bg-slate-100 text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">
                    <tr>
                        <th class="px-4 py-3">No. Order</th>
                        <th class="px-4 py-3">Tipe</th>
                        <th class="px-4 py-3">Nama Pekerjaan</th>
                        <th class="px-4 py-3">Material &amp; Sumber</th>
                        <th class="px-4 py-3 text-right">Berat</th>
                        <th class="px-4 py-3 text-right">Penghematan / Potensi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($latestScraps as $row)
                        <tr class="hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $row->nomor_order ?: 'NON-ORDER' }}</div>
                                <div class="text-[10px] text-slate-500">{{ $row->tanggal?->format('d/m/Y') }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($row->tipe_order === 'jasa')
                                    <span class="inline-flex rounded-full bg-blue-50 px-2.5 py-0.5 text-[10px] font-semibold text-blue-700 ring-1 ring-blue-200">Jasa</span>
                                @else
                                    <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200">Bengkel</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900">{{ $row->nama_pekerjaan }}</div>
                                @if ($row->unit_kerja || $row->seksi)
                                    <div class="text-[10px] text-slate-500">{{ collect([$row->unit_kerja, $row->seksi])->filter()->implode(' · ') }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-semibold text-slate-800">{{ $row->nama_material_bekas }}</span>
                                    @if ($row->isScrapMaterial())
                                        <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[9px] font-semibold text-emerald-700 ring-1 ring-emerald-200">Scrap</span>
                                    @else
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[9px] font-semibold text-slate-600">Fabrikasi Baru</span>
                                    @endif
                                </div>
                                <div class="text-[10px] text-slate-500">{{ $row->kode_harga_snapshot ?: '-' }} · {{ strtoupper($row->bentuk_material) }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-slate-800">{{ number_format((float) $row->berat_kg, 2, ',', '.') }} Kg</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-bold text-emerald-700">Rp {{ number_format((float) $row->total_penghematan, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">
                                Belum ada catatan pemakaian material pada periode {{ $monthOptions[$month] ?? $month }} {{ $year }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
