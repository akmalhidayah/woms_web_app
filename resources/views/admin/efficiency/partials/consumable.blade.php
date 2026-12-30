@php
    $isYearlyMode = (int) $month === 0;
    $activePeriodTitle = $periodShortLabel ?? ($isYearlyMode ? 'Setahun Penuh '.$year : (($monthOptions[$month] ?? $month).' '.$year));
    $currentConsumableView = ($consumableView ?? 'grouped') === 'detail' ? 'detail' : 'grouped';
    $groupedRows = $consumableGrouped ?? collect();
    $groupedBadgeCount = (int) ($consumableGroupedCount ?? $groupedRows->count());
    $detailBadgeCount = (int) ($consumableDetailCount ?? $consumableUsages->total());
    $consumablePriceMap = $activeConsumablePrices->mapWithKeys(fn ($p) => [
        $p->id => [
            'id' => $p->id,
            'nama_barang' => $p->nama_barang,
            'kategori' => $p->kategori ?: 'Consumable Bengkel',
            'satuan' => $p->satuan ?: 'Pcs',
            'harga_satuan' => (float) $p->harga_satuan,
        ],
    ]);
    $currentOs = $osLaborCost ?? null;
    $prevOs = $previousOsLaborCost ?? null;
    $yearlyOs = $osSummaryDetail ?? null;
    $osConfigured = $isYearlyMode
        ? (bool) ($yearlyOs['is_configured'] ?? false)
        : ($currentOs !== null && (float) $currentOs->total_biaya_os > 0);
    $osDisplayTotal = $isYearlyMode
        ? (float) ($yearlyOs['total_biaya_os'] ?? 0)
        : (float) ($currentOs?->total_biaya_os ?? 0);
    $hasOsErrors = $errors->hasAny(['jumlah_personil', 'gaji_pokok_per_personil', 'lembur_fabrikasi', 'lembur_refurbish']);
    $totalPengurangRp = (float) ($consumableSummary['total_cost'] ?? 0) + $osDisplayTotal;
    $osInitial = [
        'jumlah_personil' => $currentOs ? (int) $currentOs->jumlah_personil : 25,
        'gaji_pokok_per_personil' => $currentOs ? (float) $currentOs->gaji_pokok_per_personil : 0,
        'lembur_fabrikasi' => $currentOs ? (float) $currentOs->lembur_fabrikasi : 0,
        'lembur_refurbish' => $currentOs ? (float) $currentOs->lembur_refurbish : 0,
        'catatan' => $currentOs?->catatan ?? '',
    ];
@endphp

<div
    x-data="{
        osPanelOpen: @js(! $isYearlyMode && ($hasOsErrors || ! $osConfigured)),
        modalOpen: false,
        editMode: false,
        formAction: @js(route('admin.efficiency.consumable.store')),
        priceModalOpen: false,
        priceForm: {
            nama_barang: '',
            uid_appsheet: '',
            kategori: 'Consumable Bengkel',
            satuan: 'Pcs',
            harga_satuan: 0,
            total_qty: 0,
            transaksi_count: 0,
        },
        priceList: @js($consumablePriceMap),
        osForm: @js($osInitial),
        form: {
            tanggal: @js(now()->format('Y-m-d')),
            consumable_price_id: '',
            nama_barang: '',
            kategori: 'Consumable Bengkel',
            satuan: 'Pcs',
            qty: 1,
            harga_satuan: 0,
            tujuan_penggunaan: '',
            catatan: '',
            sync_to_master: true,
        },
        openGroupPriceModal(group) {
            this.priceForm = {
                nama_barang: group.nama_barang || '',
                uid_appsheet: group.uid_appsheet || '',
                kategori: group.kategori || 'Consumable Bengkel',
                satuan: group.satuan || 'Pcs',
                harga_satuan: group.harga_satuan ?? 0,
                total_qty: group.total_qty ?? 0,
                transaksi_count: group.transaksi_count ?? 0,
            };
            this.priceModalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        groupPreviewTotal() {
            return Math.round(((parseFloat(this.priceForm.total_qty) || 0) * (parseFloat(this.priceForm.harga_satuan) || 0)) * 100) / 100;
        },
        osTotalGaji() {
            return Math.round((Math.max(0, parseInt(this.osForm.jumlah_personil) || 0)) * (Math.max(0, parseFloat(this.osForm.gaji_pokok_per_personil) || 0)));
        },
        osTotalLembur() {
            return Math.round((Math.max(0, parseFloat(this.osForm.lembur_fabrikasi) || 0)) + (Math.max(0, parseFloat(this.osForm.lembur_refurbish) || 0)));
        },
        osGrandTotal() {
            return this.osTotalGaji() + this.osTotalLembur();
        },
        openCreate() {
            this.editMode = false;
            this.formAction = @js(route('admin.efficiency.consumable.store'));
            this.form = {
                tanggal: @js(now()->format('Y-m-d')),
                consumable_price_id: '',
                nama_barang: '',
                kategori: 'Consumable Bengkel',
                satuan: 'Pcs',
                qty: 1,
                harga_satuan: 0,
                tujuan_penggunaan: '',
                catatan: '',
            };
            this.modalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        openEdit(item, updateUrl) {
            this.editMode = true;
            this.formAction = updateUrl;
            this.form = {
                tanggal: item.tanggal || '',
                consumable_price_id: item.consumable_price_id ? String(item.consumable_price_id) : '',
                nama_barang: item.nama_barang || '',
                kategori: item.kategori || 'Consumable Bengkel',
                satuan: item.satuan || 'Pcs',
                qty: item.qty ?? 1,
                harga_satuan: item.harga_satuan ?? 0,
                tujuan_penggunaan: item.tujuan_penggunaan || '',
                catatan: item.catatan || '',
                sync_to_master: true,
            };
            this.modalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        onSelectMaster() {
            const p = this.priceList[this.form.consumable_price_id];
            if (!p) return;
            this.form.nama_barang = p.nama_barang;
            this.form.kategori = p.kategori;
            this.form.satuan = p.satuan;
            this.form.harga_satuan = p.harga_satuan;
        },
        previewTotal() {
            return Math.round(((parseFloat(this.form.qty) || 0) * (parseFloat(this.form.harga_satuan) || 0)) * 100) / 100;
        },
        formatRupiah(val) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
        }
    }"
    class="space-y-3.5"
>
    {{-- Kartu Ringkas & Expandable Biaya Tenaga Kerja OS --}}
    <section id="panel-biaya-os" class="efficiency-os-panel eff-card shadow-xs">
        <div class="eff-toolbar flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5 sm:items-center">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#102846] text-white shadow-xs">
                    <i data-lucide="users" class="h-4.5 w-4.5"></i>
                </span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-900 sm:text-sm">
                            Biaya Tenaga Kerja OS — {{ strtoupper($activePeriodTitle) }}
                        </h2>
                        @if ($osConfigured)
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-bold text-emerald-700 ring-1 ring-emerald-200/80">
                                <i data-lucide="check" class="h-3 w-3"></i>
                                {{ $isYearlyMode ? (($yearlyOs['months_count'] ?? 0).' Bulan Terinput') : 'Tersimpan' }}
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-bold text-amber-700 ring-1 ring-amber-200/80">
                                Biaya OS belum diinput
                            </span>
                        @endif
                    </div>
                    <div class="mt-0.5 text-xs text-slate-500">
                        @if ($isYearlyMode)
                            Mode Setahun Penuh hanya menampilkan akumulasi Biaya OS ({{ (int) ($yearlyOs['months_count'] ?? 0) }} bulan terinput). Input/salin Biaya OS &amp; Sync AppSheet dilakukan per bulan.
                        @elseif ($osConfigured)
                            {{ $currentOs->jumlah_personil }} Personil &times; Rp {{ number_format((float) $currentOs->gaji_pokok_per_personil, 0, ',', '.') }}
                            &middot; Lembur Rp {{ number_format($currentOs->totalLembur(), 0, ',', '.') }}
                            &middot; Total Pengurang (OS + Cons): <strong class="font-semibold text-slate-700">Rp {{ number_format($totalPengurangRp, 0, ',', '.') }}</strong>
                            @if ($currentOs->catatan)
                                &middot; <span class="italic">{{ $currentOs->catatan }}</span>
                            @endif
                        @else
                            Isi gaji pokok &amp; lembur personil OS di bawah atau salin otomatis dari bulan sebelumnya &middot; Total Pengurang saat ini: Rp {{ number_format($totalPengurangRp, 0, ',', '.') }}
                        @endif
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2.5 sm:justify-end">
                <div class="text-base font-extrabold tracking-tight text-slate-900 tabular-nums sm:mr-1.5 sm:text-lg">
                    Rp {{ number_format($osDisplayTotal, 0, ',', '.') }}
                </div>

                @if ($isYearlyMode)
                    <a
                        href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => now()->month, 'tipe' => $tipe, 'sumber' => $sumber ?? 'all', 'consumable_view' => $currentConsumableView]) }}"
                        class="eff-btn-outline inline-flex items-center gap-1.5 transition"
                    >
                        <i data-lucide="calendar" class="h-3.5 w-3.5 text-blue-600"></i>
                        Pilih Bulan Berjalan untuk Input OS
                    </a>
                @else
                    <form method="POST" action="{{ route('admin.efficiency.os-cost.copy-previous') }}">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="month" value="{{ $month }}">
                        <input type="hidden" name="_return_tab" value="consumable">
                        <button
                            type="submit"
                            class="eff-btn-outline inline-flex items-center gap-1.5 transition"
                            @if ($prevOs)
                                title="Salin dari {{ $monthOptions[$prevOs->month] ?? $prevOs->month }} {{ $prevOs->year }} (Rp {{ number_format((float) $prevOs->total_biaya_os, 0, ',', '.') }})"
                            @endif
                        >
                            <i data-lucide="copy" class="h-3.5 w-3.5 text-slate-500"></i>
                            Salin Bulan Lalu
                        </button>
                    </form>

                    <button
                        type="button"
                        @click="osPanelOpen = !osPanelOpen"
                        class="eff-btn-outline inline-flex items-center gap-1.5 transition"
                        :aria-expanded="osPanelOpen"
                    >
                        <span x-text="osPanelOpen ? 'Tutup Form OS' : 'Ubah Biaya OS'"></span>
                        <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-slate-500 transition-transform duration-150" :class="osPanelOpen ? 'rotate-180' : ''"></i>
                    </button>
                @endif
            </div>
        </div>

        @if (! $isYearlyMode)
        <form
            x-show="osPanelOpen"
            x-cloak
            x-transition.opacity.duration.150ms
            method="POST"
            action="{{ route('admin.efficiency.os-cost.upsert') }}"
            class="efficiency-os-body border-t border-slate-200 bg-slate-50/70 text-xs"
        >
            @csrf
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="month" value="{{ $month }}">
            <input type="hidden" name="_return_tab" value="consumable">

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label class="mb-1 block text-[11px] font-semibold text-slate-700">Jumlah Personil OS <span class="text-rose-500">*</span></label>
                    <input type="number" min="0" step="1" name="jumlah_personil" x-model="osForm.jumlah_personil" required class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-[11px] font-semibold text-slate-700">Gaji Pokok / Personil (Rp) <span class="text-rose-500">*</span></label>
                    <input type="number" min="0" step="0.01" name="gaji_pokok_per_personil" x-model="osForm.gaji_pokok_per_personil" required placeholder="3400000" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-[11px] font-semibold text-slate-700">Lembur Fabrikasi (Rp)</label>
                    <input type="number" min="0" step="0.01" name="lembur_fabrikasi" x-model="osForm.lembur_fabrikasi" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-[11px] font-semibold text-slate-700">Lembur Refurbish (Rp)</label>
                    <input type="number" min="0" step="0.01" name="lembur_refurbish" x-model="osForm.lembur_refurbish" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 focus:border-blue-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-[11px] font-semibold text-slate-700">Catatan Regu (Opsional)</label>
                    <input type="text" name="catatan" x-model="osForm.catatan" placeholder="Misal: Fabrikasi 23, Refurbish 2" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 focus:border-blue-500 focus:outline-none">
                </div>
            </div>

            <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5">
                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600">
                    <span>Gaji Pokok: <strong class="text-slate-900" x-text="formatRupiah(osTotalGaji())"></strong></span>
                    <span>+ Total Lembur: <strong class="text-slate-900" x-text="formatRupiah(osTotalLembur())"></strong></span>
                    <span>= Total Biaya OS: <strong class="text-sm font-extrabold text-blue-700" x-text="formatRupiah(osGrandTotal())"></strong></span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="osPanelOpen = false" class="eff-btn-outline inline-flex items-center transition">
                        Tutup
                    </button>
                    <button type="submit" class="eff-btn-blue inline-flex items-center gap-1.5 shadow-xs transition">
                        <i data-lucide="save" class="h-3.5 w-3.5"></i>
                        Simpan Biaya OS
                    </button>
                </div>
            </div>
        </form>
        @endif
    </section>

    {{-- Kartu Terpadu Pemakaian Consumable Bulanan --}}
    <section class="eff-card shadow-xs">
        {{-- Header Bar: Segmented Toggle, Status Harga, & Tombol Aksi --}}
        <div class="eff-toolbar flex flex-wrap items-center justify-between gap-3 border-b border-slate-100">
            <div class="flex flex-wrap items-center gap-3">
                <div class="eff-seg-group">
                    <a
                        href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $sumber ?? 'all', 'search' => $search, 'consumable_view' => 'grouped']) }}"
                        class="eff-seg-item inline-flex items-center gap-1.5 transition {{ $currentConsumableView === 'grouped' ? 'eff-seg-active' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        <span>Rekap per Barang</span>
                        <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $currentConsumableView === 'grouped' ? 'bg-white/20 text-white' : 'bg-white text-slate-600' }}">
                            {{ $groupedBadgeCount }}
                        </span>
                    </a>
                    <a
                        href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $sumber ?? 'all', 'search' => $search, 'consumable_view' => 'detail']) }}"
                        class="eff-seg-item inline-flex items-center gap-1.5 transition {{ $currentConsumableView === 'detail' ? 'eff-seg-active' : 'text-slate-600 hover:text-slate-900' }}"
                    >
                        <span>Rincian Harian</span>
                        <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] font-bold {{ $currentConsumableView === 'detail' ? 'bg-white/20 text-white' : 'bg-white text-slate-600' }}">
                            {{ number_format($detailBadgeCount) }}
                        </span>
                    </a>
                </div>

                @if ($consumableSummary['missing_price_count'] > 0)
                    <span class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700 ring-1 ring-rose-200/80">
                        <i data-lucide="alert-circle" class="h-3.5 w-3.5"></i>
                        {{ $consumableSummary['missing_price_count'] }} Item Rp 0
                    </span>
                    @if (! $isYearlyMode)
                        <form method="POST" action="{{ route('admin.efficiency.consumable.apply-prices') }}">
                            @csrf
                            <input type="hidden" name="year" value="{{ $year }}">
                            <input type="hidden" name="month" value="{{ $month }}">
                            <button type="submit" class="eff-btn-amber-outline inline-flex items-center gap-1.5 transition">
                                <i data-lucide="check-check" class="h-3.5 w-3.5 text-amber-700"></i>
                                Terapkan Harga dari Master
                            </button>
                        </form>
                    @endif
                @else
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 ring-1 ring-emerald-200/80">
                        <i data-lucide="check" class="h-3.5 w-3.5"></i>
                        Harga Lengkap
                    </span>
                @endif

                <span class="text-xs text-slate-600">
                    Total Consumable: <strong class="font-extrabold text-slate-900 tabular-nums">Rp {{ number_format($consumableSummary['total_cost'], 0, ',', '.') }}</strong>
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($isYearlyMode)
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-[11px] font-semibold text-amber-800" title="Sinkronisasi History Consumable dilakukan per bulan">
                        <i data-lucide="info" class="h-3.5 w-3.5"></i>
                        Sync AppSheet dilakukan per bulan
                    </span>
                @else
                    <form method="POST" action="{{ route('admin.efficiency.consumable.sync') }}" onsubmit="return confirm('Tarik transaksi keluar dari History Consumable (AppSheet) untuk {{ $monthOptions[$month] ?? $month }} {{ $year }}? Data yang sudah ada tidak akan diduplikat.')">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <input type="hidden" name="month" value="{{ $month }}">
                        <button type="submit" class="eff-btn-outline inline-flex items-center gap-1.5 transition">
                            <i data-lucide="refresh-cw" class="h-3.5 w-3.5 text-slate-600"></i>
                            Tarik History Consumable
                        </button>
                    </form>
                @endif

                <button
                    type="button"
                    @click="openCreate()"
                    class="eff-btn-blue inline-flex items-center gap-1.5 shadow-xs transition"
                >
                    <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                    Catat Manual
                </button>
            </div>
        </div>

        {{-- Sub-Toolbar: Filter Periode & Pencarian Barang --}}
        <div class="eff-subtoolbar flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-100">
            <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="consumable">
                <input type="hidden" name="consumable_view" value="{{ $currentConsumableView }}">
                <input type="hidden" name="tipe" value="{{ $tipe }}">
                <input type="hidden" name="sumber" value="{{ $sumber ?? 'all' }}">

                <select name="month" aria-label="Bulan" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                    <option value="0" @selected($month === 0)>Setahun Penuh</option>
                    @foreach ($monthOptions as $mNum => $mName)
                        <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mName }}</option>
                    @endforeach
                </select>

                <select name="year" aria-label="Tahun" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                    @foreach ($yearOptions as $yOpt)
                        <option value="{{ $yOpt }}" @selected($year === $yOpt)>{{ $yOpt }}</option>
                    @endforeach
                </select>

                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Cari nama barang, kategori, UID..."
                        class="eff-search-input w-56 border border-slate-200 bg-white text-slate-700 focus:border-blue-500 focus:outline-none sm:w-64"
                    >
                </div>

                <button type="submit" class="eff-btn-navy inline-flex items-center gap-1.5 shadow-xs transition">
                    <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                    Filter
                </button>

                @if ($search !== '')
                    <a
                        href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => $month, 'consumable_view' => $currentConsumableView]) }}"
                        class="eff-btn-outline inline-flex items-center transition"
                    >
                        Reset
                    </a>
                @endif
            </form>

            <span class="text-[11px] italic text-slate-400">
                @if ($currentConsumableView === 'grouped')
                    {{ $isYearlyMode ? 'Atur harga satuan sekaligus tersedia pada mode bulanan' : 'Klik ikon pensil untuk atur harga satuan sekaligus' }}
                @else
                    Menampilkan rincian transaksi harian ({{ $consumableSummary['synced_count'] }} Sync &middot; {{ $consumableSummary['manual_count'] }} Manual)
                @endif
            </span>
        </div>

        @if ($currentConsumableView === 'grouped')
            <div class="overflow-x-auto">
                <table class="eff-table min-w-full divide-y divide-slate-200 text-left text-slate-700">
                    <thead>
                        <tr>
                            <th>Barang Consumable</th>
                            <th>Kategori</th>
                            <th>Sumber</th>
                            <th>Frekuensi</th>
                            <th class="text-right">Total Qty</th>
                            <th class="text-right">Harga Satuan</th>
                            <th class="text-right">Total Biaya</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($groupedRows as $group)
                            @php
                                $hasMissing = $group['has_missing_price'];
                                $allMissing = $group['zero_price_count'] === $group['transaksi_count'];
                            @endphp
                            <tr class="transition {{ $hasMissing ? 'bg-rose-50/35 hover:bg-rose-50/60' : 'hover:bg-slate-50/70' }}">
                                <td>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-slate-900">{{ $group['nama_barang'] }}</span>
                                        @if ($allMissing)
                                            <span class="inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700 ring-1 ring-rose-200">
                                                Belum Ada Harga
                                            </span>
                                        @elseif ($hasMissing)
                                            <span class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800 ring-1 ring-amber-200">
                                                {{ $group['zero_price_count'] }}/{{ $group['transaksi_count'] }} Rp 0
                                            </span>
                                        @endif
                                    </div>
                                    @if ($group['uid_appsheet'])
                                        <div class="mt-0.5 text-[11px] text-slate-400">UID: {{ $group['uid_appsheet'] }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-xs font-medium text-slate-600">{{ $group['kategori'] ?: '-' }}</td>
                                <td class="whitespace-nowrap">
                                    <div class="flex flex-wrap gap-1">
                                        @if (in_array('history_consumable', $group['sources'], true))
                                            <span class="inline-flex rounded-full bg-sky-50 px-2.5 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/80">History Cons.</span>
                                        @endif
                                        @if (in_array('manual', $group['sources'], true))
                                            <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-semibold text-slate-700">Manual</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap text-slate-600 tabular-nums">
                                    <span class="font-semibold text-slate-800">{{ $group['transaksi_count'] }}x</span>
                                    <span class="text-slate-400">&middot; {{ $group['latest_date'] }}</span>
                                </td>
                                <td class="whitespace-nowrap text-right font-semibold text-slate-800 tabular-nums">
                                    {{ number_format((float) $group['total_qty'], 2, ',', '.') }} <span class="font-normal text-slate-500">{{ $group['satuan'] }}</span>
                                </td>
                                <td class="whitespace-nowrap text-right tabular-nums {{ $hasMissing ? 'font-bold text-rose-600' : 'text-slate-700' }}">
                                    Rp {{ number_format((float) $group['harga_satuan'], 0, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap text-right font-bold tabular-nums {{ $allMissing ? 'text-rose-600' : 'text-slate-900' }}">
                                    Rp {{ number_format((float) $group['total_biaya'], 0, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="inline-flex items-center gap-1">
                                        @if (! $isYearlyMode)
                                            <button
                                                type="button"
                                                @click='openGroupPriceModal(@json($group))'
                                                class="eff-icon-btn border transition {{ $hasMissing ? 'border-rose-300 bg-rose-600 text-white hover:bg-rose-700' : 'border-slate-200 bg-white text-slate-500 hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700' }}"
                                                title="{{ $hasMissing ? 'Isi Harga & Terapkan ke Semua Transaksi' : 'Ubah Harga Barang Ini' }}"
                                                aria-label="{{ $hasMissing ? 'Isi Harga & Terapkan ke Semua Transaksi' : 'Ubah Harga Barang Ini' }}"
                                            >
                                                <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                            </button>
                                        @endif
                                        <a
                                            href="{{ route('admin.efficiency.index', ['tab' => 'consumable', 'year' => $year, 'month' => $month, 'search' => $group['nama_barang'], 'consumable_view' => 'detail']) }}"
                                            class="eff-icon-btn border border-slate-200 bg-white text-slate-500 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
                                            title="Lihat {{ $group['transaksi_count'] }} Rincian Harian"
                                            aria-label="Lihat Rincian Harian"
                                        >
                                            <i data-lucide="eye" class="h-3.5 w-3.5"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-10 text-center text-xs text-slate-500">
                                    Belum ada catatan pemakaian consumable bengkel pada {{ $activePeriodTitle }}. Klik <strong>Tarik History Consumable</strong> atau <strong>Catat Manual</strong>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($groupedRows->isNotEmpty())
                        <tfoot class="border-t border-slate-200 font-bold text-slate-900">
                            <tr>
                                <td colspan="4" class="uppercase tracking-wide text-slate-600">
                                    Total Consumable {{ strtoupper($activePeriodTitle) }} ({{ $groupedRows->count() }} Barang &middot; {{ number_format($consumableSummary['count']) }} Transaksi)
                                </td>
                                <td class="whitespace-nowrap text-right text-slate-700 tabular-nums">{{ number_format($consumableSummary['total_qty'], 2, ',', '.') }}</td>
                                <td></td>
                                <td class="whitespace-nowrap text-right text-slate-900 tabular-nums">Rp {{ number_format($consumableSummary['total_cost'], 0, ',', '.') }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="eff-table min-w-full divide-y divide-slate-200 text-left text-slate-700">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Barang Consumable</th>
                            <th>Kategori</th>
                            <th>Sumber</th>
                            <th class="text-right">Qty</th>
                            <th class="text-right">Harga Satuan</th>
                            <th class="text-right">Total Biaya</th>
                            <th>Tujuan / Keterangan</th>
                            <th class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($consumableUsages as $item)
                            @php
                                $isZeroPrice = (float) $item->harga_satuan <= 0;
                                $editPayload = [
                                    'tanggal' => $item->tanggal?->format('Y-m-d'),
                                    'consumable_price_id' => $item->consumable_price_id,
                                    'nama_barang' => $item->nama_barang,
                                    'kategori' => $item->kategori,
                                    'satuan' => $item->satuan,
                                    'qty' => (float) $item->qty,
                                    'harga_satuan' => (float) $item->harga_satuan,
                                    'tujuan_penggunaan' => $item->tujuan_penggunaan,
                                    'catatan' => $item->catatan,
                                ];
                            @endphp
                            <tr class="transition {{ $isZeroPrice ? 'bg-rose-50/35 hover:bg-rose-50/60' : 'hover:bg-slate-50/70' }}">
                                <td class="whitespace-nowrap font-medium text-slate-600 tabular-nums">{{ $item->tanggal?->format('d/m/Y') }}</td>
                                <td>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-slate-900">{{ $item->nama_barang }}</span>
                                        @if ($isZeroPrice)
                                            <span class="inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700 ring-1 ring-rose-200">
                                                Belum Ada Harga
                                            </span>
                                        @endif
                                    </div>
                                    @if ($item->uid_appsheet)
                                        <div class="mt-0.5 text-[11px] text-slate-400">UID: {{ $item->uid_appsheet }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-xs font-medium text-slate-600">{{ $item->kategori ?: '-' }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($item->sumber === 'history_consumable')
                                        <span class="inline-flex rounded-full bg-sky-50 px-2.5 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/80">History Cons.</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-semibold text-slate-700">Manual</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-right font-semibold text-slate-800 tabular-nums">
                                    {{ number_format((float) $item->qty, 2, ',', '.') }} <span class="font-normal text-slate-500">{{ $item->satuan }}</span>
                                </td>
                                <td class="whitespace-nowrap text-right tabular-nums {{ $isZeroPrice ? 'font-bold text-rose-600' : 'text-slate-700' }}">
                                    Rp {{ number_format((float) $item->harga_satuan, 0, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap text-right font-bold tabular-nums {{ $isZeroPrice ? 'text-rose-600' : 'text-slate-900' }}">
                                    Rp {{ number_format((float) $item->total_biaya, 0, ',', '.') }}
                                </td>
                                <td class="text-slate-600">
                                    <div>{{ $item->tujuan_penggunaan ?: '-' }}</div>
                                    @if ($item->catatan)
                                        <div class="text-[11px] text-slate-400">{{ $item->catatan }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="inline-flex items-center gap-1">
                                        <button
                                            type="button"
                                            @click='openEdit(@json($editPayload), @json(route("admin.efficiency.consumable.update", $item)))'
                                            class="eff-icon-btn border transition {{ $isZeroPrice ? 'border-rose-300 bg-rose-600 text-white hover:bg-rose-700' : 'border-slate-200 bg-white text-slate-500 hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700' }}"
                                            title="{{ $isZeroPrice ? 'Isi Harga Consumable' : 'Edit Consumable' }}"
                                            aria-label="{{ $isZeroPrice ? 'Isi Harga Consumable' : 'Edit Consumable' }}"
                                        >
                                            <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                        </button>
                                        <form method="POST" action="{{ route('admin.efficiency.consumable.destroy', $item) }}" onsubmit="return confirm('Hapus catatan consumable ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                class="eff-icon-btn border border-rose-200/80 bg-rose-50/70 text-rose-600 transition hover:bg-rose-100"
                                                title="Hapus Consumable"
                                                aria-label="Hapus Consumable"
                                            >
                                                <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-10 text-center text-xs text-slate-500">
                                    Belum ada catatan pemakaian consumable bengkel pada {{ $activePeriodTitle }}. Klik <strong>Tarik History Consumable</strong> atau <strong>Catat Manual</strong>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($consumableUsages->isNotEmpty())
                        <tfoot class="border-t border-slate-200 font-bold text-slate-900">
                            <tr>
                                <td colspan="4" class="uppercase tracking-wide text-slate-600">
                                    Total Consumable {{ strtoupper($activePeriodTitle) }} ({{ number_format($consumableSummary['count']) }} Transaksi)
                                </td>
                                <td class="whitespace-nowrap text-right text-slate-700 tabular-nums">{{ number_format($consumableSummary['total_qty'], 2, ',', '.') }}</td>
                                <td></td>
                                <td class="whitespace-nowrap text-right text-slate-900 tabular-nums">Rp {{ number_format($consumableSummary['total_cost'], 0, ',', '.') }}</td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            @if ($consumableUsages->hasPages())
                <div class="border-t border-slate-200 px-4 py-3">
                    {{ $consumableUsages->links() }}
                </div>
            @endif
        @endif
    </section>

    {{-- Modal Tambah / Edit Consumable --}}
    <div
        x-show="modalOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        class="efficiency-modal-backdrop fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[2px] sm:p-6"
        @keydown.escape.window="modalOpen = false"
    >
        <div class="efficiency-modal flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" @click.outside="modalOpen = false">
            <div class="efficiency-modal-header flex shrink-0 items-center justify-between gap-4 bg-gradient-to-r from-[#1e3a8a] via-[#1d4ed8] to-[#2563eb] px-6 py-4 text-white">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white ring-1 ring-white/25">
                        <i data-lucide="flame" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h2 class="text-base font-bold tracking-tight text-white sm:text-lg" x-text="editMode ? 'Edit Pemakaian Consumable' : 'Catat Pemakaian Consumable Bengkel'"></h2>
                        <p class="mt-0.5 text-xs text-blue-100">Pilih barang dari Master Harga atau ketik manual untuk mencatat consumable harian bengkel</p>
                    </div>
                </div>
                <button type="button" @click="modalOpen = false" class="efficiency-close-btn flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/10 text-white ring-1 ring-white/20 transition hover:bg-white/20" aria-label="Tutup modal">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <form method="POST" :action="formAction" class="flex min-h-0 flex-1 flex-col">
                @csrf
                <template x-if="editMode">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="efficiency-modal-body flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    <p class="text-xs text-slate-500"><span class="font-bold text-rose-500">*</span> Isian wajib diisi &nbsp;&middot;&nbsp; Total biaya dihitung otomatis dari Qty &times; Harga Satuan.</p>

                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-blue-100 bg-blue-50/40 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-blue-100/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">1</span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Detail Barang Consumable</h3>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Tanggal <span class="text-rose-500">*</span></label>
                                <input type="date" name="tanggal" x-model="form.tanggal" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Pilih dari Master Harga (Opsional)</label>
                                <select name="consumable_price_id" x-model="form.consumable_price_id" @change="onSelectMaster()" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    <option value="">-- Ketik Manual / Pilih Barang --</option>
                                    @foreach ($activeConsumablePrices as $cp)
                                        <option value="{{ $cp->id }}">{{ $cp->nama_barang }} (Rp {{ number_format((float) $cp->harga_satuan, 0, ',', '.') }}/{{ $cp->satuan }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Nama Barang Consumable <span class="text-rose-500">*</span></label>
                                <input type="text" name="nama_barang" x-model="form.nama_barang" required placeholder="Contoh: KAPUR BESI / G.STONE 4 INCH" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Kategori</label>
                                <input type="text" name="kategori" x-model="form.kategori" placeholder="Kawat Las, Gerinda, Gas, Perlengkapan Las" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>
                    </div>

                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-slate-200/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">2</span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Jumlah &amp; Perhitungan Biaya</h3>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Qty <span class="text-rose-500">*</span></label>
                                <input type="number" step="0.001" min="0.001" name="qty" x-model="form.qty" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Satuan <span class="text-rose-500">*</span></label>
                                <input type="text" name="satuan" x-model="form.satuan" required placeholder="Pcs / Kg / Tabung" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Harga Satuan (Rp) <span class="text-rose-500">*</span></label>
                                <input type="number" step="0.01" min="0" name="harga_satuan" x-model="form.harga_satuan" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        <div class="efficiency-summary-bar flex items-center justify-between rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm">
                            <span class="font-medium text-slate-700">Estimasi Total Biaya Consumable</span>
                            <span class="text-base font-bold text-blue-700" x-text="formatRupiah(previewTotal())"></span>
                        </div>

                        <template x-if="editMode">
                            <label class="flex items-start gap-2.5 rounded-lg border border-blue-100 bg-white px-3.5 py-2.5 text-xs text-slate-700">
                                <input type="hidden" name="_consumable_view" value="{{ $currentConsumableView }}">
                                <input type="checkbox" name="sync_to_master" value="1" x-model="form.sync_to_master" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600">
                                <span><strong>Simpan ke Master Harga</strong> &amp; terapkan otomatis ke semua transaksi barang yang sama yang masih Rp 0 pada bulan ini.</span>
                            </label>
                        </template>
                    </div>

                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-slate-100 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-slate-500 text-[11px] font-bold text-white">3</span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Keterangan Penggunaan</h3>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700">Tujuan Penggunaan</label>
                            <input type="text" name="tujuan_penggunaan" x-model="form.tujuan_penggunaan" placeholder="Contoh: Operasional harian Regu Fabrikasi" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700">Catatan</label>
                            <textarea name="catatan" x-model="form.catatan" rows="2" placeholder="Catatan tambahan bila diperlukan..." class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"></textarea>
                        </div>
                    </div>
                </div>

                <div class="efficiency-modal-footer flex shrink-0 items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                    <button type="button" @click="modalOpen = false" class="efficiency-btn rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Batal</button>
                    <button type="submit" class="efficiency-btn rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-blue-700" x-text="editMode ? 'Simpan Perubahan' : 'Simpan Consumable'"></button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Atur Harga Sekaligus per Barang (Rekap Bulanan) --}}
    @if (! $isYearlyMode)
    <div
        x-show="priceModalOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        class="efficiency-modal-backdrop fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[2px] sm:p-6"
        @keydown.escape.window="priceModalOpen = false"
    >
        <div class="efficiency-modal flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" @click.outside="priceModalOpen = false">
            <div class="efficiency-modal-header flex shrink-0 items-center justify-between gap-4 bg-gradient-to-r from-[#1e3a8a] via-[#1d4ed8] to-[#2563eb] px-6 py-4 text-white">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white ring-1 ring-white/25">
                        <i data-lucide="tags" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h2 class="text-base font-bold tracking-tight text-white sm:text-lg">Atur Harga Barang Consumable</h2>
                        <p class="mt-0.5 text-xs text-blue-100">Otomatis disimpan ke Master Harga &amp; diterapkan ke semua transaksi barang ini pada {{ $activePeriodTitle }}</p>
                    </div>
                </div>
                <button type="button" @click="priceModalOpen = false" class="efficiency-close-btn flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/10 text-white ring-1 ring-white/20 transition hover:bg-white/20" aria-label="Tutup modal">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('admin.efficiency.consumable.set-item-price') }}" class="flex min-h-0 flex-1 flex-col">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="_consumable_view" value="{{ $currentConsumableView }}">
                <input type="hidden" name="nama_barang" x-model="priceForm.nama_barang">
                <input type="hidden" name="uid_appsheet" x-model="priceForm.uid_appsheet">

                <div class="efficiency-modal-body flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    <div class="efficiency-modal-section space-y-3 rounded-xl border border-blue-100 bg-blue-50/40 p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-2 border-b border-blue-100/80 pb-2.5">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">1</span>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Ringkasan Barang Bulan Ini</h3>
                            </div>
                            <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-700" x-text="priceForm.transaksi_count + ' Transaksi'"></span>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <div class="text-xs font-medium text-slate-500">Nama Barang</div>
                                <div class="mt-0.5 text-sm font-bold text-slate-900" x-text="priceForm.nama_barang"></div>
                                <div class="mt-0.5 text-xs text-slate-500" x-show="priceForm.uid_appsheet" x-text="'UID AppSheet: ' + priceForm.uid_appsheet"></div>
                            </div>
                            <div class="sm:text-right">
                                <div class="text-xs font-medium text-slate-500">Total Qty ({{ $activePeriodTitle }})</div>
                                <div class="mt-0.5 text-sm font-bold text-slate-900" x-text="(Number(priceForm.total_qty) || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' ' + (priceForm.satuan || 'Pcs')"></div>
                            </div>
                        </div>
                    </div>

                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-slate-200/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">2</span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Harga Satuan &amp; Kategori</h3>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Harga Satuan (Rp) <span class="text-rose-500">*</span></label>
                                <input type="number" step="0.01" min="0" name="harga_satuan" x-model="priceForm.harga_satuan" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Satuan <span class="text-rose-500">*</span></label>
                                <input type="text" name="satuan" x-model="priceForm.satuan" required placeholder="Pcs / Kg / Tabung" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Kategori</label>
                                <input type="text" name="kategori" x-model="priceForm.kategori" placeholder="Perlengkapan Las / Gerinda" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        <div class="efficiency-summary-bar flex items-center justify-between rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm">
                            <span class="font-medium text-slate-700">Estimasi Total Biaya Bulan Ini</span>
                            <span class="text-base font-bold text-blue-700" x-text="formatRupiah(groupPreviewTotal())"></span>
                        </div>
                    </div>
                </div>

                <div class="efficiency-modal-footer flex shrink-0 items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                    <button type="button" @click="priceModalOpen = false" class="efficiency-btn rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Batal</button>
                    <button type="submit" class="efficiency-btn rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-blue-700">Simpan &amp; Terapkan ke Semua</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
