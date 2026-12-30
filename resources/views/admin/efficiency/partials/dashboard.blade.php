@php
    $currentSumber = $sumber ?? 'all';
    $kpi = $dashboard['kpi'];
    $trendMonths = $dashboard['trend']['months'] ?? [];
    $topConsumables = $dashboard['top_consumables'] ?? [];
    $latestScraps = $dashboard['latest_scraps'] ?? collect();

    $topCategories = $kpi['top_categories'] ?? [];
    $catOne = $topCategories[0] ?? ['kategori' => 'Belum ada kategori', 'total_rp' => 0];
    $catTwo = $topCategories[1] ?? ['kategori' => 'Kategori lainnya', 'total_rp' => 0];

    $totalHematRp = (float) ($kpi['total_hemat_rp'] ?? 0);
    $hematBengkelRp = (float) ($kpi['hemat_bengkel_rp'] ?? 0);
    $hematJasaRp = (float) ($kpi['hemat_jasa_rp'] ?? 0);
    $totalOsRp = (float) ($kpi['total_os_rp'] ?? 0);
    $totalConsumableRp = (float) ($kpi['total_consumable_rp'] ?? 0);
    $netSavingsRp = (float) ($kpi['net_savings_rp'] ?? 0);
    $osDetail = $kpi['os_detail'] ?? [];
    $bengkelRpShare = $totalHematRp > 0 ? round(($hematBengkelRp / $totalHematRp) * 100) : 0;
    $jasaRpShare = $totalHematRp > 0 ? max(0, 100 - $bengkelRpShare) : 0;

    $osSharePct = $totalHematRp > 0 ? round(($totalOsRp / $totalHematRp) * 100, 1) : 0.0;
    $consumableSharePct = $totalHematRp > 0 ? round(($totalConsumableRp / $totalHematRp) * 100, 1) : 0.0;
    $netSharePct = $totalHematRp > 0 ? round(($netSavingsRp / $totalHematRp) * 100, 1) : 0.0;

    $barOsWidth = 0.0;
    $barConsumableWidth = 0.0;
    $barNetWidth = 0.0;
    if ($totalHematRp > 0 || $totalOsRp > 0 || $totalConsumableRp > 0) {
        if ($netSavingsRp > 0) {
            $barBase = max(1.0, $totalOsRp + $totalConsumableRp + $netSavingsRp);
            $barOsWidth = round(($totalOsRp / $barBase) * 100, 1);
            $barConsumableWidth = $totalConsumableRp > 0 ? max(1.8, round(($totalConsumableRp / $barBase) * 100, 1)) : 0.0;
            $barNetWidth = max(0.0, round(100.0 - $barOsWidth - $barConsumableWidth, 1));
        } else {
            $barBase = max(1.0, $totalOsRp + $totalConsumableRp);
            $barOsWidth = round(($totalOsRp / $barBase) * 100, 1);
            $barConsumableWidth = max(0.0, round(100.0 - $barOsWidth, 1));
        }
    }

    $effRatioPct = max(0.0, min(100.0, (float) ($kpi['efficiency_ratio_percent'] ?? 0)));
    $bengkelKgSharePct = max(0.0, min(100.0, (float) ($kpi['bengkel_kg_share'] ?? 0)));
    $opVsPotensiPct = (float) ($kpi['operational_vs_savings_percent'] ?? 0);
    $opVsPotensiBarPct = max(0.0, min(100.0, $opVsPotensiPct));
    $potensiBarPct = $totalHematRp > 0 ? 100.0 : 0.0;

    $maxTrendPair = 1.0;
    foreach ($trendMonths as $pt) {
        $ptSavings = (float) ($pt['hemat_bengkel'] ?? 0) + (float) ($pt['hemat_jasa'] ?? 0);
        $ptOp = (float) ($pt['total_operasional'] ?? 0);
        $maxTrendPair = max($maxTrendPair, $ptSavings, $ptOp);
    }
@endphp

<div
    x-data="{
        activeInfo: null,
        toggleInfo(key) {
            this.activeInfo = this.activeInfo === key ? null : key;
        },
        closeInfo() {
            this.activeInfo = null;
        }
    }"
    @keydown.escape.window="closeInfo()"
    class="space-y-3.5"
>
    {{-- BARIS 1: GENERAL EFISIENSI & MATERIAL BEKAS (4 Kartu KPI + Ikon Info Rincian Gambar 3) --}}
    <section class="eff-panel shadow-sm">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h2 class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-slate-900">
                <i data-lucide="wallet-cards" class="h-4 w-4 text-[#102846]"></i>
                <span>GENERAL EFISIENSI &amp; MATERIAL BEKAS</span>
            </h2>
            <span class="text-[11px] text-slate-500">Klik ikon <strong class="text-slate-700">(i)</strong> di tiap kartu untuk melihat rincian lengkap</span>
        </div>

        <div class="eff-kpi-grid">
            {{-- KPI 1: POTENSI PIHAK KE-3 --}}
            <article class="eff-kpi-tile eff-kpi-navy" @click.outside="if (activeInfo === 'potensi') closeInfo()">
                <div class="flex items-center justify-between gap-1.5">
                    <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-200">POTENSI PIHAK KE-3</h3>
                    <div class="flex items-center gap-1.5">
                        <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-bold text-slate-100">
                            {{ number_format($kpi['scrap_orders_count']) }} Order
                        </span>
                        <button
                            type="button"
                            @click.stop="toggleInfo('potensi')"
                            class="eff-info-btn bg-white/15 text-teal-200 transition hover:bg-white/25 hover:text-white"
                            title="Lihat rincian Potensi Pihak Ke-3"
                            aria-label="Info Potensi Pihak Ke-3"
                        >
                            <i data-lucide="info" class="h-3.5 w-3.5"></i>
                        </button>
                    </div>
                </div>

                <div class="text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                    Rp {{ number_format($totalHematRp, 0, ',', '.') }}
                </div>

                <div class="h-1.5 w-full overflow-hidden rounded-full bg-white/15">
                    <div class="h-full rounded-full bg-[#5de6d3]" style="width: {{ $potensiBarPct }}%"></div>
                </div>

                {{-- Popover Info KPI 1 --}}
                <div
                    x-show="activeInfo === 'potensi'"
                    x-cloak
                    x-transition.opacity.duration.150ms
                    class="eff-info-popover absolute left-0 right-0 top-full z-10 mt-2 border border-slate-200 bg-white text-xs text-slate-700 shadow-xl sm:left-auto sm:w-72"
                >
                    <div class="mb-2 flex items-center justify-between border-b border-slate-100 pb-1.5">
                        <span class="font-extrabold uppercase tracking-wider text-[#102846]">Rincian Potensi Pihak Ke-3</span>
                        <button type="button" @click="closeInfo()" class="text-slate-400 hover:text-slate-700">&times;</button>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Order Bengkel ({{ $bengkelRpShare }}%)</span>
                            <strong class="text-slate-900">Rp {{ number_format($hematBengkelRp, 0, ',', '.') }}</strong>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Order Jasa ({{ $jasaRpShare }}%)</span>
                            <strong class="text-slate-900">Rp {{ number_format($hematJasaRp, 0, ',', '.') }}</strong>
                        </div>
                        <div class="flex justify-between border-t border-slate-100 pt-1.5">
                            <span class="text-slate-500">Khusus Scrap Murni</span>
                            <strong class="text-emerald-700">Rp {{ number_format($kpi['scrap_only_rp'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="flex justify-between text-[11px] text-slate-500">
                            <span>Total Pekerjaan</span>
                            <span>{{ number_format($kpi['scrap_orders_count']) }} Order ({{ number_format($kpi['scrap_rows_count']) }} item)</span>
                        </div>
                    </div>
                </div>
            </article>

            {{-- KPI 2: EFISIENSI BERSIH (Menyimpan rincian PENGHEMATAN BIAYA dari Gambar 3) --}}
            <article class="eff-kpi-tile eff-kpi-teal" @click.outside="if (activeInfo === 'efisiensi') closeInfo()">
                <div class="flex items-center justify-between gap-1.5">
                    <h3 class="text-[11px] font-bold uppercase tracking-wider text-teal-50">EFISIENSI BERSIH</h3>
                    <div class="flex items-center gap-1.5">
                        <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-bold text-teal-50">
                            {{ number_format($kpi['efficiency_ratio_percent'], 0) }}% Efisiensi
                        </span>
                        <button
                            type="button"
                            @click.stop="toggleInfo('efisiensi')"
                            class="eff-info-btn bg-white/15 text-amber-200 transition hover:bg-white/25 hover:text-white"
                            title="Lihat rincian Penghematan Biaya"
                            aria-label="Info Penghematan Biaya"
                        >
                            <i data-lucide="info" class="h-3.5 w-3.5"></i>
                        </button>
                    </div>
                </div>

                <div class="text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                    {{ $kpi['net_savings_rp'] < 0 ? '- Rp '.number_format(abs((float) $kpi['net_savings_rp']), 0, ',', '.') : 'Rp '.number_format((float) $kpi['net_savings_rp'], 0, ',', '.') }}
                </div>

                <div class="h-1.5 w-full overflow-hidden rounded-full bg-white/20">
                    <div class="h-full rounded-full bg-[#a7f3d7]" style="width: {{ $effRatioPct }}%"></div>
                </div>

                {{-- Popover Info KPI 2 (Persis Rincian Kartu PENGHEMATAN BIAYA di Gambar 3) --}}
                <div
                    x-show="activeInfo === 'efisiensi'"
                    x-cloak
                    x-transition.opacity.duration.150ms
                    class="eff-info-popover absolute left-0 right-0 top-full z-10 mt-2 border border-slate-200 bg-white text-xs text-slate-700 shadow-xl sm:left-auto sm:w-80"
                >
                    <div class="mb-2 flex items-center justify-between border-b border-slate-100 pb-1.5">
                        <span class="font-extrabold uppercase tracking-wider text-[#106f72]">PENGHEMATAN BIAYA</span>
                        <button type="button" @click="closeInfo()" class="text-slate-400 hover:text-slate-700">&times;</button>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Potensi Pihak Ke-3</span>
                            <strong class="text-slate-900">Rp {{ number_format($totalHematRp, 0, ',', '.') }}</strong>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Biaya OS + Consumable</span>
                            <strong class="text-rose-600">- Rp {{ number_format($kpi['total_deductions_rp'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="flex justify-between border-t border-slate-100 pt-1.5">
                            <span class="font-bold text-slate-800">Efisiensi Bersih ({{ number_format($kpi['efficiency_ratio_percent'], 0) }}%)</span>
                            <strong class="text-emerald-700">Rp {{ number_format($kpi['net_savings_rp'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="pt-0.5 text-[11px] text-slate-500">
                            Bengkel: Rp {{ number_format($hematBengkelRp, 0, ',', '.') }} &middot; Jasa: Rp {{ number_format($hematJasaRp, 0, ',', '.') }}
                        </div>
                    </div>
                </div>
            </article>

            {{-- KPI 3: MATERIAL BEKAS (SCRAP) (Menyimpan rincian Kg Bengkel/Jasa/Scrap Murni dari Gambar 3) --}}
            <article class="eff-kpi-tile eff-kpi-blue" @click.outside="if (activeInfo === 'scrap') closeInfo()">
                <div class="flex items-center justify-between gap-1.5">
                    <h3 class="text-[11px] font-bold uppercase tracking-wider text-blue-100">MATERIAL BEKAS (SCRAP)</h3>
                    <div class="flex items-center gap-1.5">
                        <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-bold text-blue-50">
                            {{ number_format($kpi['bengkel_kg_share'], 0) }}% Bengkel
                        </span>
                        <button
                            type="button"
                            @click.stop="toggleInfo('scrap')"
                            class="eff-info-btn bg-white/15 text-sky-200 transition hover:bg-white/25 hover:text-white"
                            title="Lihat rincian berat Material Bekas (Scrap)"
                            aria-label="Info Material Bekas"
                        >
                            <i data-lucide="info" class="h-3.5 w-3.5"></i>
                        </button>
                    </div>
                </div>

                <div class="text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                    {{ number_format($kpi['total_kg'], 2, ',', '.') }} Kg
                </div>

                <div class="h-1.5 w-full overflow-hidden rounded-full bg-white/20">
                    <div class="h-full rounded-full bg-[#a0cbff]" style="width: {{ $bengkelKgSharePct }}%"></div>
                </div>

                {{-- Popover Info KPI 3 (Persis Rincian Kartu MATERIAL BEKAS di Gambar 3) --}}
                <div
                    x-show="activeInfo === 'scrap'"
                    x-cloak
                    x-transition.opacity.duration.150ms
                    class="eff-info-popover absolute left-0 right-0 top-full z-10 mt-2 border border-slate-200 bg-white text-xs text-slate-700 shadow-xl sm:right-0 sm:left-auto sm:w-72"
                >
                    <div class="mb-2 flex items-center justify-between border-b border-slate-100 pb-1.5">
                        <span class="font-extrabold uppercase tracking-wider text-[#1c3b5b]">MATERIAL BEKAS (SCRAP)</span>
                        <button type="button" @click="closeInfo()" class="text-slate-400 hover:text-slate-700">&times;</button>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Order Bengkel</span>
                            <strong class="text-slate-900">{{ number_format($kpi['bengkel_kg'], 2, ',', '.') }} Kg</strong>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Order Jasa</span>
                            <strong class="text-slate-900">{{ number_format($kpi['jasa_kg'], 2, ',', '.') }} Kg</strong>
                        </div>
                        <div class="flex justify-between border-t border-slate-100 pt-1.5">
                            <span class="font-bold text-slate-800">Total Terpakai</span>
                            <strong class="text-[#1c3b5b]">{{ number_format($kpi['total_kg'], 2, ',', '.') }} Kg</strong>
                        </div>
                        <div class="pt-0.5 text-[11px] text-slate-500">
                            Scrap Murni: <strong class="text-emerald-700">{{ number_format($kpi['scrap_only_kg'], 1, ',', '.') }} Kg</strong> (Rp {{ number_format($kpi['scrap_only_rp'], 0, ',', '.') }})
                        </div>
                    </div>
                </div>
            </article>

            {{-- KPI 4: BIAYA OS & CONSUMABLE (Menyimpan rincian CONSUMABLE BULANAN dari Gambar 3) --}}
            <article class="eff-kpi-tile eff-kpi-gold" @click.outside="if (activeInfo === 'operasional') closeInfo()">
                <div class="flex items-center justify-between gap-1.5">
                    <h3 class="text-[11px] font-bold uppercase tracking-wider text-[#88500c]">BIAYA OS &amp; CONSUMABLE</h3>
                    <div class="flex items-center gap-1.5">
                        <span class="rounded-full border border-[#e8cc99] bg-white px-2.5 py-0.5 text-[10px] font-bold text-[#88500c]">
                            {{ number_format($opVsPotensiPct, 0) }}% vs Potensi
                        </span>
                        <button
                            type="button"
                            @click.stop="toggleInfo('operasional')"
                            class="eff-info-btn border border-[#e8cc99] bg-white/90 text-[#88500c] transition hover:bg-white"
                            title="Lihat rincian Consumable Bulanan & Biaya OS"
                            aria-label="Info Consumable Bulanan & Biaya OS"
                        >
                            <i data-lucide="info" class="h-3.5 w-3.5"></i>
                        </button>
                    </div>
                </div>

                <div class="text-xl font-extrabold tracking-tight text-[#10243e] sm:text-2xl">
                    Rp {{ number_format($kpi['total_deductions_rp'], 0, ',', '.') }}
                </div>

                <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#9c6b24]/20">
                    <div class="h-full rounded-full bg-[#c88b27]" style="width: {{ $opVsPotensiBarPct }}%"></div>
                </div>

                {{-- Popover Info KPI 4 (Persis Rincian Kartu CONSUMABLE BULANAN di Gambar 3) --}}
                <div
                    x-show="activeInfo === 'operasional'"
                    x-cloak
                    x-transition.opacity.duration.150ms
                    class="eff-info-popover absolute right-0 top-full z-10 mt-2 w-full border border-slate-200 bg-white text-xs text-slate-700 shadow-xl sm:w-80"
                >
                    <div class="mb-2 flex items-center justify-between border-b border-slate-100 pb-1.5">
                        <span class="font-extrabold uppercase tracking-wider text-[#88500c]">CONSUMABLE BULANAN</span>
                        <button type="button" @click="closeInfo()" class="text-slate-400 hover:text-slate-700">&times;</button>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex justify-between gap-2">
                            <span class="truncate text-slate-500">{{ $catOne['kategori'] }}</span>
                            <strong class="shrink-0 text-slate-900">Rp {{ number_format($catOne['total_rp'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="truncate text-slate-500">{{ $catTwo['kategori'] }}</span>
                            <strong class="shrink-0 text-slate-900">Rp {{ number_format($catTwo['total_rp'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="flex justify-between border-t border-slate-100 pt-1.5">
                            <span class="font-bold text-slate-800">Total Consumable ({{ number_format($kpi['consumable_vs_savings_percent'], 0) }}%)</span>
                            <strong class="text-amber-700">Rp {{ number_format($kpi['total_consumable_rp'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="flex justify-between pt-0.5 text-[11px]">
                            <span class="text-slate-500">Biaya Tenaga Kerja OS</span>
                            @if ($kpi['os_is_configured'])
                                <strong class="text-slate-900">Rp {{ number_format($kpi['total_os_rp'], 0, ',', '.') }}</strong>
                            @else
                                <a href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => $month]) }}#panel-biaya-os" class="font-bold text-amber-700 underline">
                                    Biaya OS belum diinput
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </article>
        </div>
    </section>

    {{-- BARIS 2: GRID UTAMA (Kiri: Ringkasan Efisiensi & Komposisi Biaya | Kanan: 2 Panel Grafik Rata Penuh) --}}
    <div class="eff-main-grid">
        {{-- Panel Kiri: RINGKASAN EFISIENSI & KOMPOSISI BIAYA --}}
        <article class="eff-panel eff-panel-mint relative flex flex-col justify-between shadow-sm" @click.outside="if (activeInfo === 'komposisi') closeInfo()">
            <div class="flex items-center justify-between gap-2">
                <h2 class="flex items-center gap-2.5 text-xs font-extrabold uppercase tracking-wider text-slate-900">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#106f72] text-white">
                        <i data-lucide="wrench" class="h-4 w-4"></i>
                    </span>
                    <span>RINGKASAN EFISIENSI &amp; KOMPOSISI BIAYA</span>
                </h2>
                <button
                    type="button"
                    @click.stop="toggleInfo('komposisi')"
                    class="eff-info-btn border border-[#cce9df] bg-white text-[#106f72] transition hover:bg-[#e3f6ef]"
                    title="Penjelasan rumus efisiensi"
                    aria-label="Info Rumus Efisiensi"
                >
                    <i data-lucide="info" class="h-3.5 w-3.5"></i>
                </button>
            </div>

            {{-- Popover Info Rumus --}}
            <div
                x-show="activeInfo === 'komposisi'"
                x-cloak
                x-transition.opacity.duration.150ms
                class="eff-info-popover absolute right-4 top-12 z-10 w-80 border border-slate-200 bg-white text-xs text-slate-700 shadow-xl"
            >
                <div class="mb-1.5 flex items-center justify-between border-b border-slate-100 pb-1">
                    <span class="font-extrabold uppercase text-[#106f72]">Rumus Perhitungan Efisiensi</span>
                    <button type="button" @click="closeInfo()" class="text-slate-400 hover:text-slate-700">&times;</button>
                </div>
                <p class="leading-relaxed text-slate-600">
                    <strong>Efisiensi Bersih</strong> = Potensi Pihak Ke-3 &minus; (Biaya Tenaga Kerja OS + Pemakaian Consumable Bulanan).
                </p>
                <p class="mt-1.5 leading-relaxed text-slate-500">
                    &bull; <strong>Order Bengkel:</strong> Berat &times; (Material + Consumable + Upah)<br>
                    &bull; <strong>Order Jasa:</strong> Berat &times; Harga Material saja
                </p>
            </div>

            {{-- Highlight Donut Gauge + Alokasi Proporsi Biaya --}}
            <div class="mt-3.5 flex flex-col gap-4 rounded-xl border border-[#cce9df] bg-white/85 px-4 py-3.5 sm:flex-row sm:items-center">
                <div class="flex shrink-0 items-center justify-center">
                    <div class="eff-donut-gauge" style="--eff-gauge-pct: {{ $effRatioPct }}%;">
                        <div class="eff-donut-gauge-inner">
                            <span class="text-[9px] font-bold uppercase tracking-wider text-slate-500">EFISIENSI</span>
                            <span class="mt-0.5 text-xl font-extrabold text-[#106f72]">{{ number_format($kpi['efficiency_ratio_percent'], 0) }}%</span>
                        </div>
                    </div>
                </div>

                <div class="min-w-0 flex-1 space-y-2.5">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Efisiensi Bersih Periode Ini</div>
                            <div class="mt-0.5 text-xl font-extrabold tracking-tight tabular-nums {{ $netSavingsRp < 0 ? 'text-rose-600' : 'text-[#106f72]' }}">
                                {{ $netSavingsRp < 0 ? '- Rp '.number_format(abs($netSavingsRp), 0, ',', '.') : 'Rp '.number_format($netSavingsRp, 0, ',', '.') }}
                            </div>
                        </div>
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-bold {{ $netSavingsRp < 0 ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200' : 'bg-[#e3f6ef] text-[#106f72] ring-1 ring-[#bfe3d6]' }}">
                            {{ $netSavingsRp < 0 ? 'Defisit' : number_format($effRatioPct, 1, ',', '.').'% dari Potensi' }}
                        </span>
                    </div>

                    <div>
                        <div class="flex h-2.5 w-full overflow-hidden rounded-full bg-slate-200/80">
                            @if ($barOsWidth > 0)
                                <div class="h-full bg-[#102846] transition-all" style="width: {{ $barOsWidth }}%" title="Biaya OS: {{ number_format($osSharePct, 1, ',', '.') }}%"></div>
                            @endif
                            @if ($barConsumableWidth > 0)
                                <div class="h-full bg-amber-500 transition-all" style="width: {{ $barConsumableWidth }}%" title="Consumable: {{ number_format($consumableSharePct, 1, ',', '.') }}%"></div>
                            @endif
                            @if ($barNetWidth > 0)
                                <div class="h-full bg-[#106f72] transition-all" style="width: {{ $barNetWidth }}%" title="Efisiensi Bersih: {{ number_format($netSharePct, 1, ',', '.') }}%"></div>
                            @endif
                        </div>
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-[10px] font-semibold text-slate-600">
                            <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-[#102846]"></span> OS ({{ number_format($osSharePct, 1, ',', '.') }}%)</span>
                            <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-500"></span> Consumable ({{ number_format($consumableSharePct, 1, ',', '.') }}%)</span>
                            <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-[#106f72]"></span> Bersih ({{ number_format(max(0, $netSharePct), 1, ',', '.') }}%)</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Tabel Komposisi Biaya Terstruktur --}}
            <div class="my-3.5 overflow-hidden rounded-xl border border-[#cce9df] bg-white shadow-2xs">
                <table class="eff-summary-table min-w-full divide-y divide-[#e3f2ec] text-left text-xs">
                    <thead class="bg-[#eaf6f1] font-extrabold uppercase text-[#106f72]">
                        <tr>
                            <th>Komponen Biaya</th>
                            <th class="text-right">Porsi</th>
                            <th class="text-right">Nilai (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        <tr class="hover:bg-[#f7fcf9]">
                            <td>
                                <div class="flex items-start gap-2">
                                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-[#198284]"></span>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-800">Potensi Pihak Ke-3</div>
                                        <div class="text-[10px] text-slate-500">
                                            {{ number_format($kpi['scrap_orders_count']) }} Order &middot; {{ number_format($kpi['total_kg'], 1, ',', '.') }} Kg
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap text-right align-middle">
                                <span class="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-700">100%</span>
                            </td>
                            <td class="whitespace-nowrap text-right align-middle font-extrabold text-slate-900 tabular-nums">
                                Rp {{ number_format($totalHematRp, 0, ',', '.') }}
                            </td>
                        </tr>
                        <tr class="hover:bg-[#f7fcf9]">
                            <td>
                                <div class="flex items-start gap-2">
                                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-[#102846]"></span>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-bold text-slate-800">Biaya Tenaga Kerja OS</span>
                                            @if (! $kpi['os_is_configured'])
                                                <a href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => $month]) }}#panel-biaya-os" class="rounded-full bg-amber-50 px-2 py-0.5 text-[9px] font-bold text-amber-700 ring-1 ring-amber-200 hover:bg-amber-100">
                                                    Input OS
                                                </a>
                                            @endif
                                        </div>
                                        <div class="text-[10px] text-slate-500">
                                            @if ($kpi['os_is_configured'])
                                                {{ number_format((int) ($osDetail['jumlah_personil'] ?? 0)) }} Personil &middot; Lembur Rp {{ number_format((float) ($osDetail['total_lembur'] ?? 0), 0, ',', '.') }}
                                            @else
                                                Belum ada data gaji/lembur OS periode ini
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap text-right align-middle">
                                <span class="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-700 tabular-nums">
                                    {{ number_format($osSharePct, 1, ',', '.') }}%
                                </span>
                            </td>
                            <td class="whitespace-nowrap text-right align-middle font-bold text-slate-800 tabular-nums">
                                &minus; Rp {{ number_format($totalOsRp, 0, ',', '.') }}
                            </td>
                        </tr>
                        <tr class="hover:bg-[#f7fcf9]">
                            <td>
                                <div class="flex items-start gap-2">
                                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-amber-500"></span>
                                    <div class="min-w-0">
                                        <div class="font-bold text-slate-800">Pemakaian Consumable</div>
                                        <div class="text-[10px] text-slate-500">
                                            Total {{ number_format((float) ($kpi['total_consumable_qty'] ?? 0), 0, ',', '.') }} Qty terpakai
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap text-right align-middle">
                                <span class="inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-800 ring-1 ring-amber-200/70 tabular-nums">
                                    {{ number_format($consumableSharePct, 1, ',', '.') }}%
                                </span>
                            </td>
                            <td class="whitespace-nowrap text-right align-middle font-bold text-amber-700 tabular-nums">
                                &minus; Rp {{ number_format($totalConsumableRp, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t border-[#bfe3d6] bg-[#e6f5ef]">
                        <tr>
                            <td>
                                <div class="font-extrabold text-[#0d585b]">Efisiensi Bersih</div>
                                <div class="text-[10px] text-[#106f72]/80">Potensi &minus; (Biaya OS + Consumable)</div>
                            </td>
                            <td class="whitespace-nowrap text-right align-middle">
                                <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-extrabold tabular-nums {{ $netSavingsRp < 0 ? 'bg-rose-100 text-rose-700' : 'bg-[#106f72] text-white' }}">
                                    {{ number_format($netSharePct, 1, ',', '.') }}%
                                </span>
                            </td>
                            <td class="whitespace-nowrap text-right align-middle text-sm font-extrabold tabular-nums {{ $netSavingsRp < 0 ? 'text-rose-600' : 'text-[#0d585b]' }}">
                                {{ $netSavingsRp < 0 ? '- Rp '.number_format(abs($netSavingsRp), 0, ',', '.') : 'Rp '.number_format($netSavingsRp, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- Split Banner Bawah: ORDER BENGKEL vs ORDER JASA --}}
            <div class="grid grid-cols-1 overflow-hidden rounded-xl border border-[#cce9df] sm:grid-cols-2">
                <div class="eff-split-tile" style="background: linear-gradient(135deg, #10696d, #1c8586); color: #ffffff;">
                    <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-teal-100">
                        <span>ORDER BENGKEL</span>
                        <span>{{ number_format($kpi['bengkel_kg'], 1, ',', '.') }} Kg</span>
                    </div>
                    <div class="mt-1 text-base font-extrabold text-white tabular-nums">
                        Rp {{ number_format($hematBengkelRp, 0, ',', '.') }} <span class="text-xs font-bold text-teal-100">({{ $bengkelRpShare }}%)</span>
                    </div>
                </div>
                <div class="eff-split-tile" style="background: linear-gradient(135deg, #102846, #193c63); color: #ffffff;">
                    <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-slate-300">
                        <span>ORDER JASA</span>
                        <span>{{ number_format($kpi['jasa_kg'], 1, ',', '.') }} Kg</span>
                    </div>
                    <div class="mt-1 text-base font-extrabold text-white tabular-nums">
                        Rp {{ number_format($hematJasaRp, 0, ',', '.') }} <span class="text-xs font-bold text-slate-300">({{ $jasaRpShare }}%)</span>
                    </div>
                </div>
            </div>
        </article>

        {{-- Kolom Kanan: 2 Kartu Grafik Bertumpuk Rata Penuh --}}
        <div class="eff-right-stack">
            {{-- Grafik Kanan Atas: TREN PENGHEMATAN VS OPERASIONAL (6 BULAN) --}}
            <section class="eff-panel eff-panel-blue relative flex flex-col justify-between shadow-sm" @click.outside="if (activeInfo === 'tren') closeInfo()">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-900">TREN PENGHEMATAN VS OPERASIONAL (6 BULAN)</h2>
                    <button
                        type="button"
                        @click.stop="toggleInfo('tren')"
                        class="eff-info-btn border border-slate-200 bg-white text-slate-600 transition hover:text-slate-900"
                        title="Penjelasan grafik tren 6 bulan"
                        aria-label="Info Grafik Tren"
                    >
                        <i data-lucide="info" class="h-3.5 w-3.5"></i>
                    </button>
                </div>

                <div
                    x-show="activeInfo === 'tren'"
                    x-cloak
                    x-transition.opacity.duration.150ms
                    class="eff-info-popover absolute right-4 top-11 z-10 w-72 border border-slate-200 bg-white text-xs text-slate-700 shadow-xl"
                >
                    <div class="mb-1 flex items-center justify-between border-b border-slate-100 pb-1">
                        <span class="font-extrabold uppercase text-slate-800">Info Tren 6 Bulan</span>
                        <button type="button" @click="closeInfo()" class="text-slate-400 hover:text-slate-700">&times;</button>
                    </div>
                    <p class="leading-relaxed text-slate-600">
                        Membandingkan total <strong>Penghematan</strong> (Bengkel + Jasa) terhadap <strong>Biaya Operasional</strong> (Gaji/Lembur OS + Consumable) selama 6 bulan terakhir. Arahkan kursor ke batang untuk angka detail.
                    </p>
                </div>

                <div class="mt-3 flex flex-1 flex-col justify-end">
                    <div class="grid h-32 grid-cols-6 items-end gap-2 border-b border-slate-200/90 px-1 pt-4">
                        @foreach ($trendMonths as $point)
                            @php
                                $monthSavings = round((float) ($point['hemat_bengkel'] ?? 0) + (float) ($point['hemat_jasa'] ?? 0), 2);
                                $monthOp = round((float) ($point['total_operasional'] ?? 0), 2);
                                $savingsHeightPct = round(($monthSavings / $maxTrendPair) * 100, 2);
                                $opHeightPct = round(($monthOp / $maxTrendPair) * 100, 2);
                            @endphp
                            <div class="flex h-full flex-col items-center justify-end">
                                <div class="flex h-24 w-full items-end justify-center gap-1">
                                    <div
                                        class="w-3 rounded-t transition-all sm:w-3.5"
                                        style="background-color: #2b8a87; height: {{ max($monthSavings > 0 ? 10 : 3, $savingsHeightPct) }}%"
                                        title="Penghematan ({{ $point['label'] }}): Rp {{ number_format($monthSavings, 0, ',', '.') }} (Bengkel: Rp {{ number_format($point['hemat_bengkel'], 0, ',', '.') }} | Jasa: Rp {{ number_format($point['hemat_jasa'], 0, ',', '.') }})"
                                    ></div>
                                    <div
                                        class="w-3 rounded-t transition-all sm:w-3.5"
                                        style="background-color: #132c4e; height: {{ max($monthOp > 0 ? 10 : 3, $opHeightPct) }}%"
                                        title="Biaya Operasional ({{ $point['label'] }}): Rp {{ number_format($monthOp, 0, ',', '.') }} (OS: Rp {{ number_format($point['biaya_os'], 0, ',', '.') }} | Consumable: Rp {{ number_format($point['consumable'], 0, ',', '.') }})"
                                    ></div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="mt-1.5 grid grid-cols-6 gap-1 text-center text-[10px] font-semibold text-slate-500">
                        @foreach ($trendMonths as $point)
                            <div>{{ $point['label'] }}</div>
                        @endforeach
                    </div>

                    <div class="mt-2.5 flex items-center justify-center gap-4 text-[10px] font-bold text-slate-600">
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full" style="background-color: #2b8a87;"></span> Penghematan</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full" style="background-color: #132c4e;"></span> Biaya Operasional</span>
                    </div>
                </div>
            </section>

            {{-- Grafik Kanan Bawah: TOP 5 CONSUMABLE BULAN INI (Warm Gold/Cream Card Selaras Gambar 1) --}}
            <section
                x-data="{
                    metric: 'rp',
                    items: @js($topConsumables),
                    failedImages: {},
                    markImageFailed(url) {
                        if (url) {
                            this.failedImages[url] = true;
                        }
                    },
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
                        return Math.max(5, Math.round((val / this.maxMetric()) * 100));
                    },
                    formatMetric(item) {
                        if (this.metric === 'qty') {
                            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(item.total_qty) || 0) + ' ' + (item.satuan || 'Pcs');
                        }
                        return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(item.total_rp) || 0));
                    }
                }"
                class="eff-panel eff-panel-gold flex flex-col justify-between shadow-sm"
            >
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-900">TOP 5 CONSUMABLE BULAN INI</h2>

                    <div class="inline-flex rounded-full border border-[#e8cc99] bg-white p-0.5 text-[10px] font-bold">
                        <button
                            type="button"
                            @click="metric = 'rp'"
                            class="rounded-full px-2.5 py-0.5 transition"
                            :class="metric === 'rp' ? 'bg-[#102846] text-white' : 'text-slate-600 hover:text-slate-900'"
                        >
                            Rp
                        </button>
                        <button
                            type="button"
                            @click="metric = 'qty'"
                            class="rounded-full px-2.5 py-0.5 transition"
                            :class="metric === 'qty' ? 'bg-[#102846] text-white' : 'text-slate-600 hover:text-slate-900'"
                        >
                            Qty
                        </button>
                    </div>
                </div>

                <div class="mt-3 flex-1 space-y-2.5">
                    <template x-if="sortedItems().length === 0">
                        <div class="flex h-36 items-center justify-center rounded-xl border border-dashed border-[#e8cc99] bg-white/60 px-4 text-center text-xs text-slate-500">
                            Belum ada data pemakaian consumable pada bulan ini.
                        </div>
                    </template>

                    <template x-for="(item, idx) in sortedItems()" :key="item.nama_barang + '-' + idx">
                        <div class="flex items-center gap-2.5">
                            <div class="flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-[#e8cc99]/90 bg-white/90">
                                <template x-if="item.image_url && !failedImages[item.image_url]">
                                    <img
                                        :src="item.image_url"
                                        :alt="item.nama_barang"
                                        loading="lazy"
                                        decoding="async"
                                        referrerpolicy="no-referrer"
                                        class="h-full w-full object-cover"
                                        x-on:error="markImageFailed(item.image_url)"
                                    >
                                </template>
                                <template x-if="!item.image_url || failedImages[item.image_url]">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="h-4 w-4 text-[#9c6b24]/55" aria-hidden="true">
                                        <path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z" />
                                        <path d="M12 22V12" />
                                        <path d="m3.3 7 7.703 4.734a2 2 0 0 0 1.994 0L20.7 7" />
                                    </svg>
                                </template>
                            </div>

                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex items-center justify-between gap-2 text-[11px]">
                                    <span class="truncate font-semibold text-slate-800" x-text="(idx + 1) + '. ' + item.nama_barang"></span>
                                    <span class="shrink-0 font-extrabold text-slate-900" x-text="formatMetric(item)"></span>
                                </div>
                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-[#9c6b24]/15">
                                    <div
                                        class="h-full rounded-full bg-[#7c8a9e] transition-all duration-300"
                                        :style="'width: ' + barWidth(item) + '%'"
                                    ></div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </section>
        </div>
    </div>

    {{-- BARIS 3: Tabel Ringkas PEMAKAIAN MATERIAL BEKAS TERBARU --}}
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3.5">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-900">PEMAKAIAN MATERIAL BEKAS TERBARU</h2>
                <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-bold text-slate-700">
                    {{ number_format($kpi['scrap_orders_count']) }} Order Bulan Ini
                </span>
            </div>
            <a
                href="{{ route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                class="text-xs font-bold text-[#106f72] hover:underline"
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
                                Belum ada catatan pemakaian material pada periode {{ $periodShortLabel ?? ((int) $month === 0 ? 'Setahun Penuh '.$year : (($monthOptions[$month] ?? $month).' '.$year)) }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
