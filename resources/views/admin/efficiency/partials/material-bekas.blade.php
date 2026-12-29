@php
    $currentSumber = $sumber ?? 'all';
    $allRefCollection = $allReferencePrices ?? $activeReferencePrices;
    $inactiveReferencePrices = $allRefCollection->where('is_active', false)->values();
    $referencePriceMap = $allRefCollection->mapWithKeys(fn ($p) => [
        $p->id => [
            'id' => $p->id,
            'kode' => $p->kode,
            'nama_item' => $p->nama_item,
            'satuan' => $p->satuan,
            'is_active' => (bool) $p->is_active,
            'harga_material' => (float) $p->harga_material,
            'harga_consumable' => (float) $p->harga_consumable,
            'harga_upah' => (float) $p->harga_upah,
        ],
    ]);
    $prefillScrapOrder = session('prefill_scrap_order');
    $densityPresetList = $densityPresets ?? \App\Services\WorkshopEfficiency\ScrapWeightCalculator::densityPresets();
    $profileGroupCatalog = $standardProfileGroups ?? \App\Services\WorkshopEfficiency\ScrapWeightCalculator::standardProfileGroups();
@endphp

<div
    x-data="{
        modalOpen: false,
        editMode: false,
        originalRefId: '',
        snapshotPrices: null,
        refreshPriceSnapshot: false,
        formAction: @js(route('admin.efficiency.scrap.store')),
        referencePrices: @js($referencePriceMap),
        densityPresets: @js($densityPresetList),
        selectedDensityKey: 'mild_steel',
        profileGroups: @js($profileGroupCatalog),
        orderSearchUrl: @js(route('admin.efficiency.orders.search')),
        orderQuery: '',
        orderResults: [],
        orderLoading: false,
        orderDropdownOpen: false,
        init() {
            const prefill = @js($prefillScrapOrder);
            if (prefill && typeof prefill === 'object') {
                this.openCreateWithPrefill(prefill);
                return;
            }
            if (@js(request()->boolean('open_create'))) {
                this.openCreate();
            }
        },
        form: {
            tanggal: @js(sprintf('%04d-%02d-%02d', $year, $month, min((int) now()->day, 28))),
            order_id: '',
            nomor_order: '',
            tipe_order: 'bengkel',
            sumber_material: 'material_bekas',
            nama_pekerjaan: '',
            unit_kerja: '',
            seksi: '',
            reference_price_id: @js((string) ($activeReferencePrices->first()?->id ?? '')),
            nama_material_bekas: '',
            bentuk_material: 'plat',
            profile_group: 'besi_siku',
            profile_code: 'SIKU_50',
            panjang_mm: '',
            lebar_mm: '',
            tebal_mm: '',
            diameter_luar_mm: '',
            diameter_mm: '',
            qty: 1,
            density: 7.85,
            berat_kg: '',
            catatan: '',
        },
        defaultProfileCodeForGroup(groupKey) {
            const grp = this.profileGroups[groupKey];
            if (!grp || !grp.items) return '';
            const keys = Object.keys(grp.items);
            return keys.length ? keys[0] : '';
        },
        onChangeProfileGroup() {
            this.form.profile_code = this.defaultProfileCodeForGroup(this.form.profile_group);
            const grp = this.profileGroups[this.form.profile_group];
            if (grp && !this.form.panjang_mm) {
                this.form.panjang_mm = grp.default_length_mm || 6000;
            }
        },
        applyProfileNameToMaterial() {
            const grp = this.profileGroups[this.form.profile_group];
            const item = grp && grp.items ? grp.items[this.form.profile_code] : null;
            if (item && item.label) {
                this.form.nama_material_bekas = item.label.replace(/\s*\([^)]*\)\s*$/, '');
            }
        },
        openCreate() {
            this.editMode = false;
            this.originalRefId = '';
            this.snapshotPrices = null;
            this.refreshPriceSnapshot = false;
            this.formAction = @js(route('admin.efficiency.scrap.store'));
            this.orderQuery = '';
            this.orderResults = [];
            this.selectedDensityKey = 'mild_steel';
            this.form = {
                tanggal: @js(now()->format('Y-m-d')),
                order_id: '',
                nomor_order: '',
                tipe_order: 'bengkel',
                sumber_material: 'material_bekas',
                nama_pekerjaan: '',
                unit_kerja: '',
                seksi: '',
                reference_price_id: @js((string) ($activeReferencePrices->first()?->id ?? '')),
                nama_material_bekas: '',
                bentuk_material: 'plat',
                profile_group: 'besi_siku',
                profile_code: 'SIKU_50',
                panjang_mm: '',
                lebar_mm: '',
                tebal_mm: '',
                diameter_luar_mm: '',
                diameter_mm: '',
                qty: 1,
                density: 7.85,
                berat_kg: '',
                catatan: '',
            };
            this.modalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        openCreateWithPrefill(prefill) {
            this.openCreate();
            const grp = prefill.profile_group || 'besi_siku';
            this.form.tanggal = prefill.tanggal || this.form.tanggal;
            this.form.order_id = prefill.order_id || '';
            this.form.nomor_order = prefill.nomor_order || '';
            this.form.tipe_order = prefill.tipe_order || 'bengkel';
            this.form.sumber_material = prefill.sumber_material || 'material_bekas';
            this.form.nama_pekerjaan = prefill.nama_pekerjaan || '';
            this.form.unit_kerja = prefill.unit_kerja || '';
            this.form.seksi = prefill.seksi || '';
            if (prefill.reference_price_id) {
                this.form.reference_price_id = String(prefill.reference_price_id);
            }
            this.form.bentuk_material = prefill.bentuk_material || 'plat';
            this.form.profile_group = grp;
            this.form.profile_code = this.defaultProfileCodeForGroup(grp);
            this.form.density = prefill.density || 7.85;
            this.selectedDensityKey = '';
            this.syncDensityKeyFromValue(this.form.density);
            if (prefill.nomor_order || prefill.nama_pekerjaan) {
                this.orderQuery = [prefill.nomor_order, prefill.nama_pekerjaan].filter(Boolean).join(' — ');
            }
        },
        openEdit(item, updateUrl) {
            this.editMode = true;
            this.formAction = updateUrl;
            this.originalRefId = item.reference_price_id ? String(item.reference_price_id) : '';
            this.snapshotPrices = {
                harga_material: Number(item.snapshot_harga_material) || 0,
                harga_consumable: Number(item.snapshot_harga_consumable) || 0,
                harga_upah: Number(item.snapshot_harga_upah) || 0,
                kode: item.kode_harga_snapshot || 'MANUAL',
            };
            this.refreshPriceSnapshot = false;
            this.orderQuery = item.nomor_order || '';
            this.orderResults = [];
            const dim = item.dimensi_json || {};
            const pGroup = dim.profile_group || 'besi_siku';
            const pCode = dim.profile_code || this.defaultProfileCodeForGroup(pGroup);
            this.form = {
                tanggal: item.tanggal || '',
                order_id: item.order_id ? String(item.order_id) : '',
                nomor_order: item.nomor_order || '',
                tipe_order: item.tipe_order || 'bengkel',
                sumber_material: item.sumber_material || 'material_bekas',
                nama_pekerjaan: item.nama_pekerjaan || '',
                unit_kerja: item.unit_kerja || '',
                seksi: item.seksi || '',
                reference_price_id: item.reference_price_id ? String(item.reference_price_id) : '',
                nama_material_bekas: item.nama_material_bekas || '',
                bentuk_material: item.bentuk_material || 'manual',
                profile_group: pGroup,
                profile_code: pCode,
                panjang_mm: dim.panjang_mm ?? '',
                lebar_mm: dim.lebar_mm ?? '',
                tebal_mm: dim.tebal_mm ?? '',
                diameter_luar_mm: dim.diameter_luar_mm ?? '',
                diameter_mm: dim.diameter_mm ?? '',
                qty: dim.qty ?? 1,
                density: dim.density ?? 7.85,
                berat_kg: item.berat_kg ?? '',
                catatan: item.catatan || '',
            };
            this.selectedDensityKey = '';
            this.syncDensityKeyFromValue(this.form.density);
            this.modalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        async fetchOrders() {
            this.orderLoading = true;
            this.orderDropdownOpen = true;
            try {
                const res = await fetch(`${this.orderSearchUrl}?q=${encodeURIComponent(this.orderQuery)}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const data = await res.json();
                this.orderResults = Array.isArray(data.orders) ? data.orders : [];
            } catch (_) {
                this.orderResults = [];
            } finally {
                this.orderLoading = false;
            }
        },
        selectOrder(order) {
            this.form.order_id = String(order.id);
            this.form.nomor_order = order.nomor_order || '';
            this.form.nama_pekerjaan = order.nama_pekerjaan || '';
            this.form.unit_kerja = order.unit_kerja || '';
            this.form.seksi = order.seksi || '';
            this.form.tipe_order = order.tipe_order || 'bengkel';
            this.orderQuery = `${order.nomor_order} — ${order.nama_pekerjaan}`;
            this.orderDropdownOpen = false;
        },
        clearOrderLink() {
            this.form.order_id = '';
            this.orderQuery = '';
            this.orderResults = [];
        },
        setDensity(val, key = '') {
            this.form.density = val;
            this.selectedDensityKey = key;
        },
        syncDensityKeyFromValue(val) {
            const numeric = Number(val);
            if (!Number.isFinite(numeric)) {
                this.selectedDensityKey = '';
                return;
            }
            const matches = this.densityPresets.filter((p) => Number(p.density) === numeric);
            if (matches.length === 1) {
                this.selectedDensityKey = matches[0].key;
                return;
            }
            if (matches.length > 1) {
                const stillMatchesCurrent = matches.some((p) => p.key === this.selectedDensityKey);
                if (!stillMatchesCurrent) {
                    this.selectedDensityKey = '';
                }
                return;
            }
            this.selectedDensityKey = '';
        },
        computedWeightKg() {
            const qty = Math.max(1, parseFloat(this.form.qty) || 1);
            const density = parseFloat(this.form.density) > 0 ? parseFloat(this.form.density) : 7.85;
            if (this.form.bentuk_material === 'plat') {
                const p = parseFloat(this.form.panjang_mm) || 0;
                const l = parseFloat(this.form.lebar_mm) || 0;
                const t = parseFloat(this.form.tebal_mm) || 0;
                if (p <= 0 || l <= 0 || t <= 0) return 0;
                return Math.round(((p * l * t * density * qty) / 1000000) * 1000) / 1000;
            }
            if (this.form.bentuk_material === 'profil_standar') {
                const grp = this.profileGroups[this.form.profile_group];
                const item = grp && grp.items ? grp.items[this.form.profile_code] : null;
                const p = parseFloat(this.form.panjang_mm) || 0;
                if (!item || p <= 0) return 0;
                return Math.round(((Number(item.kg_per_mm) || 0) * p * qty) * 1000) / 1000;
            }
            if (this.form.bentuk_material === 'pipa') {
                const od = parseFloat(this.form.diameter_luar_mm) || 0;
                const t = parseFloat(this.form.tebal_mm) || 0;
                const p = parseFloat(this.form.panjang_mm) || 0;
                if (od <= 0 || t <= 0 || p <= 0) return 0;
                const id = Math.max(0, od - (2 * t));
                const area = (Math.PI / 4) * ((od * od) - (id * id));
                return Math.round(((area * p * density * qty) / 1000000) * 1000) / 1000;
            }
            if (this.form.bentuk_material === 'round_bar') {
                const d = parseFloat(this.form.diameter_mm) || 0;
                const p = parseFloat(this.form.panjang_mm) || 0;
                if (d <= 0 || p <= 0) return 0;
                const area = (Math.PI / 4) * (d * d);
                return Math.round(((area * p * density * qty) / 1000000) * 1000) / 1000;
            }
            return Math.round(Math.max(0, parseFloat(this.form.berat_kg) || 0) * 1000) / 1000;
        },
        activePriceSource() {
            const useSnapshot = this.editMode
                && this.snapshotPrices !== null
                && String(this.form.reference_price_id) === String(this.originalRefId)
                && !this.refreshPriceSnapshot;

            if (useSnapshot) {
                return this.snapshotPrices;
            }

            return this.referencePrices[this.form.reference_price_id] || null;
        },
        effectiveUnitPrice() {
            const p = this.activePriceSource();
            if (!p) return 0;
            if (this.form.tipe_order === 'jasa') {
                return Math.round(Math.max(0, Number(p.harga_material) || 0) * 100) / 100;
            }
            const sum = Math.max(0, Number(p.harga_material) || 0)
                + Math.max(0, Number(p.harga_consumable) || 0)
                + Math.max(0, Number(p.harga_upah) || 0);
            return Math.round(sum * 100) / 100;
        },
        previewSavings() {
            return Math.round((this.computedWeightKg() * this.effectiveUnitPrice()) * 100) / 100;
        },
        formatRupiah(val) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
        }
    }"
    class="space-y-4"
>
    {{-- Kartu Ringkasan Clean White --}}
    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total Volume Material &amp; Pekerjaan</div>
            <div class="mt-1 text-xl font-bold text-slate-900">{{ number_format($scrapSummary['total_kg'], 2, ',', '.') }} Kg</div>
            <div class="mt-1 text-[11px] text-slate-500">
                Scrap Bekas: <strong class="text-blue-700">{{ number_format($scrapSummary['scrap_only_kg'], 1, ',', '.') }} Kg</strong>
                · Fabrikasi Baru: {{ number_format($scrapSummary['new_material_kg'], 1, ',', '.') }} Kg
            </div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Total Potensi / Penghematan</div>
            <div class="mt-1 text-xl font-bold text-emerald-700">Rp {{ number_format($scrapSummary['total_savings'], 0, ',', '.') }}</div>
            <div class="mt-1 text-[11px] text-slate-500">
                Dari Scrap Bekas: <strong class="text-slate-700">Rp {{ number_format($scrapSummary['scrap_only_rp'], 0, ',', '.') }}</strong>
            </div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Jumlah Catatan Bulan Berjalan</div>
            <div class="mt-1 text-xl font-bold text-slate-900">{{ number_format($scrapSummary['count']) }} Baris</div>
            <div class="mt-1 text-[11px] text-slate-500">
                Periode {{ $monthOptions[$month] ?? $month }} {{ $year }}
                @if ($search !== '' && isset($scrapSummary['filtered_count']))
                    · Hasil cari: {{ number_format($scrapSummary['filtered_count']) }}
                @endif
            </div>
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3.5 shadow-sm">
        <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-end justify-between gap-2.5">
            <input type="hidden" name="tab" value="material-bekas">
            <div class="flex flex-wrap items-end gap-2">
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase text-slate-500">Bulan</label>
                    <select name="month" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        @foreach ($monthOptions as $mNum => $mName)
                            <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mName }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase text-slate-500">Tahun</label>
                    <select name="year" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        @foreach ($yearOptions as $yOpt)
                            <option value="{{ $yOpt }}" @selected($year === $yOpt)>{{ $yOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase text-slate-500">Tipe Order</label>
                    <select name="tipe" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        <option value="all" @selected($tipe === 'all')>Semua Tipe</option>
                        <option value="bengkel" @selected($tipe === 'bengkel')>Order Bengkel</option>
                        <option value="jasa" @selected($tipe === 'jasa')>Order Jasa</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase text-slate-500">Sumber Material</label>
                    <select name="sumber" class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        <option value="all" @selected($currentSumber === 'all')>Semua Pekerjaan</option>
                        <option value="material_bekas" @selected($currentSumber === 'material_bekas')>Khusus Material Bekas (Scrap)</option>
                        <option value="material_baru" @selected($currentSumber === 'material_baru')>Material Baru / Fabrikasi</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-semibold uppercase text-slate-500">Cari</label>
                    <input type="text" name="search" value="{{ $search }}" placeholder="No. order, pekerjaan, material..." class="w-48 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700 focus:border-blue-500 focus:outline-none">
                </div>
                <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-blue-700">
                    <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                    Filter
                </button>
                @if ($search !== '' || $tipe !== 'all' || $currentSumber !== 'all')
                    <a href="{{ route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => $year, 'month' => $month]) }}" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                @endif
            </div>

            <button
                type="button"
                @click="openCreate()"
                class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-blue-700"
            >
                <i data-lucide="plus-circle" class="h-3.5 w-3.5"></i>
                Catat Material / Pekerjaan
            </button>
        </form>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-[11px] text-slate-700">
                <thead class="bg-slate-100 text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-600">
                    <tr>
                        <th class="px-3.5 py-3">Tanggal</th>
                        <th class="px-3.5 py-3">No. Order</th>
                        <th class="px-3.5 py-3">Tipe</th>
                        <th class="px-3.5 py-3">Pekerjaan &amp; Unit</th>
                        <th class="px-3.5 py-3">Material &amp; Sumber</th>
                        <th class="px-3.5 py-3 text-right">Volume (Kg)</th>
                        <th class="px-3.5 py-3 text-right">Harga Efektif</th>
                        <th class="px-3.5 py-3 text-right">Potensi / Hemat</th>
                        <th class="px-3.5 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($scrapUsages as $item)
                        @php
                            $editPayload = [
                                'tanggal' => $item->tanggal?->format('Y-m-d'),
                                'order_id' => $item->order_id,
                                'nomor_order' => $item->nomor_order,
                                'tipe_order' => $item->tipe_order,
                                'sumber_material' => $item->sumber_material ?: 'material_bekas',
                                'nama_pekerjaan' => $item->nama_pekerjaan,
                                'unit_kerja' => $item->unit_kerja,
                                'seksi' => $item->seksi,
                                'reference_price_id' => $item->reference_price_id,
                                'kode_harga_snapshot' => $item->kode_harga_snapshot,
                                'snapshot_harga_material' => (float) $item->snapshot_harga_material,
                                'snapshot_harga_consumable' => (float) $item->snapshot_harga_consumable,
                                'snapshot_harga_upah' => (float) $item->snapshot_harga_upah,
                                'nama_material_bekas' => $item->nama_material_bekas,
                                'bentuk_material' => $item->bentuk_material,
                                'dimensi_json' => $item->dimensi_json,
                                'berat_kg' => (float) $item->berat_kg,
                                'catatan' => $item->catatan,
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-3.5 py-3 font-medium text-slate-600">{{ $item->tanggal?->format('d/m/Y') }}</td>
                            <td class="whitespace-nowrap px-3.5 py-3 font-bold text-slate-900">{{ $item->nomor_order ?: '-' }}</td>
                            <td class="whitespace-nowrap px-3.5 py-3">
                                @if ($item->tipe_order === 'jasa')
                                    <span class="inline-flex rounded-full bg-blue-50 px-2.5 py-0.5 text-[10px] font-semibold text-blue-700 ring-1 ring-blue-200">Jasa</span>
                                @else
                                    <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200">Bengkel</span>
                                @endif
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="font-semibold text-slate-900">{{ $item->nama_pekerjaan }}</div>
                                @if ($item->unit_kerja || $item->seksi)
                                    <div class="text-[10px] text-slate-500">{{ collect([$item->unit_kerja, $item->seksi])->filter()->implode(' · ') }}</div>
                                @endif
                            </td>
                            <td class="px-3.5 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-semibold text-slate-800">{{ $item->nama_material_bekas }}</span>
                                    @if ($item->isScrapMaterial())
                                        <span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[9px] font-semibold text-emerald-700 ring-1 ring-emerald-200">Scrap</span>
                                    @else
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[9px] font-semibold text-slate-600">Fabrikasi Baru</span>
                                    @endif
                                </div>
                                <div class="text-[10px] text-slate-500">
                                    {{ $item->kode_harga_snapshot ?: '-' }} · {{ strtoupper($item->bentuk_material) }}
                                    @if ($item->referencePrice && ! $item->referencePrice->is_active)
                                        <span class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[9px] font-semibold text-amber-700 ring-1 ring-amber-200">Ref Nonaktif</span>
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3.5 py-3 text-right font-semibold text-slate-800">{{ number_format((float) $item->berat_kg, 2, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-3.5 py-3 text-right text-slate-600">Rp {{ number_format((float) $item->snapshot_harga_satuan_efektif, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-3.5 py-3 text-right font-bold text-emerald-700">Rp {{ number_format((float) $item->total_penghematan, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-3.5 py-3 text-center">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click='openEdit(@json($editPayload), @json(route("admin.efficiency.scrap.update", $item)))'
                                        class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
                                        title="Edit Catatan"
                                        aria-label="Edit Catatan"
                                    >
                                        <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                    </button>
                                    <form method="POST" action="{{ route('admin.efficiency.scrap.destroy', $item) }}" onsubmit="return confirm('Hapus catatan material ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 text-rose-700 transition hover:bg-rose-100"
                                            title="Hapus Catatan"
                                            aria-label="Hapus Catatan"
                                        >
                                            <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-10 text-center text-slate-500">
                                Belum ada catatan pemakaian material pada periode {{ $monthOptions[$month] ?? $month }} {{ $year }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($scrapUsages->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">
                {{ $scrapUsages->links() }}
            </div>
        @endif
    </div>

    {{-- Modal Tambah / Edit Material Bekas & Kalkulator Profil Baja Standar --}}
    <div
        x-show="modalOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        class="efficiency-modal-backdrop fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[2px] sm:p-6"
        @keydown.escape.window="modalOpen = false"
    >
        <div class="efficiency-modal flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" @click.outside="modalOpen = false">
            {{-- Modal Header --}}
            <div class="efficiency-modal-header flex shrink-0 items-center justify-between gap-4 bg-gradient-to-r from-[#1e3a8a] via-[#1d4ed8] to-[#2563eb] px-6 py-4 text-white">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white ring-1 ring-white/25">
                        <i data-lucide="layers" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h2 class="text-base font-bold tracking-tight text-white sm:text-lg" x-text="editMode ? 'Edit Pemakaian Material & Pekerjaan' : 'Catat Pemakaian Material Bekas / Pekerjaan BMS'"></h2>
                        <p class="mt-0.5 text-xs text-blue-100">Pilih Order WOMS atau input manual, lalu hitung berat otomatis (Plat, Siku, UNP, CNP, WF, H-Beam, Pipa SCH 40/80)</p>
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
                <input type="hidden" name="order_id" x-model="form.order_id">

                {{-- Scrollable Body --}}
                <div class="efficiency-modal-body flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    <p class="text-xs text-slate-500">
                        <span class="font-bold text-rose-500">*</span> Isian wajib diisi &nbsp;&middot;&nbsp; Berat dan estimasi penghematan dihitung otomatis oleh sistem.
                    </p>

                    {{-- Section 1: Identitas Order & Pekerjaan --}}
                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-blue-100 bg-blue-50/40 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-blue-100/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">1</span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Identitas Order &amp; Pekerjaan</h3>
                        </div>

                        {{-- Pencarian Order WOMS --}}
                        <div class="relative">
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <label class="text-xs font-semibold text-slate-700">Cari &amp; Hubungkan Order / Notifikasi WOMS (Opsional)</label>
                                <button type="button" x-show="form.order_id" @click="clearOrderLink()" class="inline-flex items-center gap-1 rounded-md bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-600 ring-1 ring-rose-200 transition hover:bg-rose-100">
                                    <i data-lucide="unlink" class="h-3 w-3"></i>
                                    Lepas Order
                                </button>
                            </div>
                            <input
                                type="text"
                                x-model="orderQuery"
                                @input.debounce.300ms="fetchOrders()"
                                @focus="fetchOrders()"
                                placeholder="Ketik nomor order, notifikasi SAP, atau nama pekerjaan..."
                                class="w-full rounded-lg border border-blue-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                            >
                            <div x-show="orderDropdownOpen" @click.outside="orderDropdownOpen = false" class="absolute left-0 right-0 z-20 mt-1.5 max-h-56 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl">
                                <div x-show="orderLoading" class="px-4 py-3 text-center text-xs text-slate-500">Mencari order...</div>
                                <div x-show="!orderLoading && orderResults.length === 0" class="px-4 py-3 text-center text-xs text-slate-500">Order tidak ditemukan (bisa isi manual di bawah).</div>
                                <template x-for="ord in orderResults" :key="ord.id">
                                    <button type="button" @click="selectOrder(ord)" class="flex w-full items-start justify-between gap-3 border-b border-slate-100 px-4 py-2.5 text-left transition hover:bg-blue-50">
                                        <div>
                                            <div class="text-sm font-semibold text-slate-900" x-text="ord.nomor_order + ' — ' + ord.nama_pekerjaan"></div>
                                            <div class="mt-0.5 text-xs text-slate-500" x-text="[ord.unit_kerja, ord.seksi].filter(Boolean).join(' · ')"></div>
                                        </div>
                                        <span
                                            class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                            :class="ord.tipe_order === 'jasa' ? 'bg-blue-50 text-blue-700 ring-1 ring-blue-200' : 'bg-amber-50 text-amber-700 ring-1 ring-amber-200'"
                                            x-text="ord.tipe_order === 'jasa' ? 'Jasa' : 'Bengkel'"
                                        ></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-12">
                            <div class="lg:col-span-2">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Tanggal <span class="text-rose-500">*</span></label>
                                <input type="date" name="tanggal" x-model="form.tanggal" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div class="lg:col-span-3">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">No. Order / Notifikasi</label>
                                <input type="text" name="nomor_order" x-model="form.nomor_order" placeholder="Misal: 17050612" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div class="lg:col-span-4">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Tipe Order <span class="text-rose-500">*</span></label>
                                <select name="tipe_order" x-model="form.tipe_order" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    <option value="bengkel">Order Bengkel (Mat + Cons + Upah)</option>
                                    <option value="jasa">Order Jasa (Hanya Material)</option>
                                </select>
                            </div>
                            <div class="lg:col-span-3">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Sumber Material <span class="text-rose-500">*</span></label>
                                <select name="sumber_material" x-model="form.sumber_material" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    <option value="material_bekas">Material Bekas (Scrap)</option>
                                    <option value="material_baru">Material Baru / Fabrikasi BMS</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Nama Pekerjaan <span class="text-rose-500">*</span></label>
                                <input type="text" name="nama_pekerjaan" x-model="form.nama_pekerjaan" required placeholder="Contoh: Pembuatan Chute Hopper Line 4" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Unit Kerja / Seksi</label>
                                <input type="text" name="unit_kerja" x-model="form.unit_kerja" placeholder="Misal: Tonasa 4" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                <input type="hidden" name="seksi" x-model="form.seksi">
                            </div>
                        </div>
                    </div>

                    {{-- Section 2: Kategori Harga & Spesifikasi Material --}}
                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-slate-100 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">2</span>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Kategori Harga Kontrak &amp; Spesifikasi Material</h3>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Job Type / Kategori Harga Kontrak <span class="text-rose-500">*</span></label>
                                <select name="reference_price_id" x-model="form.reference_price_id" :required="!editMode || Boolean(originalRefId)" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    <option
                                        value=""
                                        :disabled="!(editMode && !originalRefId)"
                                        :hidden="!(editMode && !originalRefId)"
                                    >Snapshot Historis (Master Terhapus)</option>
                                    @foreach ($activeReferencePrices as $ref)
                                        <option value="{{ $ref->id }}">{{ $ref->kode }} — {{ $ref->nama_item }}</option>
                                    @endforeach
                                    @foreach ($inactiveReferencePrices as $inactiveRef)
                                        <option
                                            value="{{ $inactiveRef->id }}"
                                            :disabled="!(editMode && String(originalRefId) === '{{ $inactiveRef->id }}')"
                                            :hidden="!(editMode && String(originalRefId) === '{{ $inactiveRef->id }}')"
                                        >{{ $inactiveRef->kode }} — {{ $inactiveRef->nama_item }} (Nonaktif)</option>
                                    @endforeach
                                </select>
                                <template x-if="editMode && String(form.reference_price_id) === String(originalRefId) && originalRefId !== ''">
                                    <label class="mt-2 inline-flex items-center gap-2 text-xs font-medium text-slate-600">
                                        <input type="checkbox" name="refresh_price_snapshot" value="1" x-model="refreshPriceSnapshot" class="h-4 w-4 rounded border-slate-300 text-blue-600">
                                        <span>Perbarui snapshot dengan harga Master terbaru</span>
                                    </label>
                                </template>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Uraian Material / Spesifikasi <span class="text-rose-500">*</span></label>
                                <input type="text" name="nama_material_bekas" x-model="form.nama_material_bekas" required placeholder="Contoh: Plat MS 10mm Bekas / Besi Siku L50" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>
                    </div>

                    {{-- Section 3: Kalkulator Berat Otomatis --}}
                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 sm:p-5">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/80 pb-3">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">3</span>
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Kalkulator Berat Otomatis (Kg)</h3>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'plat' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="plat" x-model="form.bentuk_material" class="sr-only"> Plat
                                </label>
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'profil_standar' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="profil_standar" x-model="form.bentuk_material" @change="onChangeProfileGroup()" class="sr-only"> Profil Standar
                                </label>
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'pipa' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="pipa" x-model="form.bentuk_material" class="sr-only"> Pipa Custom
                                </label>
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'round_bar' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="round_bar" x-model="form.bentuk_material" class="sr-only"> Besi As
                                </label>
                                <label class="efficiency-pill cursor-pointer rounded-lg border px-3.5 py-1.5 text-xs font-semibold transition" :class="form.bentuk_material === 'manual' ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700'">
                                    <input type="radio" name="bentuk_material" value="manual" x-model="form.bentuk_material" class="sr-only"> Input Kg / Jam
                                </label>
                            </div>
                        </div>

                        {{-- Preset BJ --}}
                        <div class="flex flex-wrap items-center gap-2" x-show="['plat', 'pipa', 'round_bar'].includes(form.bentuk_material)">
                            <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Preset BJ:</span>
                            <template x-for="preset in densityPresets" :key="preset.key">
                                <button
                                    type="button"
                                    @click="setDensity(preset.density, preset.key)"
                                    class="efficiency-pill rounded-lg border px-3 py-1 text-xs font-semibold transition"
                                    :class="selectedDensityKey === preset.key ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-300 bg-white text-slate-700 hover:border-blue-300 hover:bg-blue-50'"
                                    x-text="preset.label"
                                ></button>
                            </template>
                        </div>

                        {{-- 1. Plat --}}
                        <div class="grid grid-cols-2 gap-4 sm:grid-cols-5" x-show="form.bentuk_material === 'plat'">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Tebal (mm)</label>
                                <input type="number" step="0.01" min="0" name="tebal_mm" x-model="form.tebal_mm" :disabled="form.bentuk_material !== 'plat'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Lebar (mm)</label>
                                <input type="number" step="0.01" min="0" name="lebar_mm" x-model="form.lebar_mm" :disabled="form.bentuk_material !== 'plat'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Panjang (mm)</label>
                                <input type="number" step="0.01" min="0" name="panjang_mm" x-model="form.panjang_mm" :disabled="form.bentuk_material !== 'plat'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Qty (EA/Lbr)</label>
                                <input type="number" step="1" min="1" name="qty" x-model="form.qty" :disabled="form.bentuk_material !== 'plat'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">BJ (g/cm³)</label>
                                <input type="number" step="0.01" min="0.01" name="density" x-model="form.density" @input="syncDensityKeyFromValue(form.density)" :disabled="form.bentuk_material !== 'plat'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        {{-- 2. Profil Standar --}}
                        <div class="space-y-3" x-show="form.bentuk_material === 'profil_standar'">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold text-slate-600">Jenis Profil Standar</label>
                                    <select name="profile_group" x-model="form.profile_group" @change="onChangeProfileGroup()" :disabled="form.bentuk_material !== 'profil_standar'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm font-medium text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                        <template x-for="(grp, gKey) in profileGroups" :key="gKey">
                                            <option :value="gKey" x-text="grp.label"></option>
                                        </template>
                                    </select>
                                </div>
                                <div class="sm:col-span-2">
                                    <div class="mb-1.5 flex items-center justify-between gap-2">
                                        <label class="text-xs font-semibold text-slate-600">Ukuran / Spesifikasi Profil</label>
                                        <button type="button" @click="applyProfileNameToMaterial()" class="text-xs font-semibold text-blue-600 hover:underline">Isi ke Nama Material</button>
                                    </div>
                                    <select name="profile_code" x-model="form.profile_code" :disabled="form.bentuk_material !== 'profil_standar'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                        <template x-for="(pItem, pCode) in (profileGroups[form.profile_group]?.items || {})" :key="pCode">
                                            <option :value="pCode" x-text="pItem.label"></option>
                                        </template>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="mb-1.5 block text-xs font-semibold text-slate-600">Panjang (mm)</label>
                                        <input type="number" step="0.01" min="0" name="panjang_mm" x-model="form.panjang_mm" :disabled="form.bentuk_material !== 'profil_standar'" placeholder="6000" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-xs font-semibold text-slate-600">Qty (Btg/EA)</label>
                                        <input type="number" step="1" min="1" name="qty" x-model="form.qty" :disabled="form.bentuk_material !== 'profil_standar'" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                                    </div>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="font-semibold text-slate-500">Panjang cepat:</span>
                                <button type="button" @click="form.panjang_mm = 1000" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">1.000 mm (1m)</button>
                                <button type="button" @click="form.panjang_mm = 3000" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">3.000 mm (3m)</button>
                                <button type="button" @click="form.panjang_mm = 6000" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">6.000 mm (6m)</button>
                                <button type="button" @click="form.panjang_mm = 12000" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:border-blue-300 hover:bg-blue-50">12.000 mm (12m)</button>
                            </div>
                        </div>

                        {{-- 3. Pipa Custom --}}
                        <div class="grid grid-cols-2 gap-4 sm:grid-cols-5" x-show="form.bentuk_material === 'pipa'">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Diameter Luar (mm)</label>
                                <input type="number" step="0.01" min="0" name="diameter_luar_mm" x-model="form.diameter_luar_mm" :disabled="form.bentuk_material !== 'pipa'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Tebal (mm)</label>
                                <input type="number" step="0.01" min="0" name="tebal_mm" x-model="form.tebal_mm" :disabled="form.bentuk_material !== 'pipa'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Panjang (mm)</label>
                                <input type="number" step="0.01" min="0" name="panjang_mm" x-model="form.panjang_mm" :disabled="form.bentuk_material !== 'pipa'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Qty</label>
                                <input type="number" step="1" min="1" name="qty" x-model="form.qty" :disabled="form.bentuk_material !== 'pipa'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">BJ (g/cm³)</label>
                                <input type="number" step="0.01" min="0.01" name="density" x-model="form.density" @input="syncDensityKeyFromValue(form.density)" :disabled="form.bentuk_material !== 'pipa'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        {{-- 4. Besi As --}}
                        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4" x-show="form.bentuk_material === 'round_bar'">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Diameter (mm)</label>
                                <input type="number" step="0.01" min="0" name="diameter_mm" x-model="form.diameter_mm" :disabled="form.bentuk_material !== 'round_bar'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Panjang (mm)</label>
                                <input type="number" step="0.01" min="0" name="panjang_mm" x-model="form.panjang_mm" :disabled="form.bentuk_material !== 'round_bar'" placeholder="0" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">Qty</label>
                                <input type="number" step="1" min="1" name="qty" x-model="form.qty" :disabled="form.bentuk_material !== 'round_bar'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-600">BJ (g/cm³)</label>
                                <input type="number" step="0.01" min="0.01" name="density" x-model="form.density" @input="syncDensityKeyFromValue(form.density)" :disabled="form.bentuk_material !== 'round_bar'" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>

                        {{-- 5. Input Langsung --}}
                        <div x-show="form.bentuk_material === 'manual'">
                            <label class="mb-1.5 block text-xs font-semibold text-slate-600">Berat / Volume Langsung (Kg atau Jam Mesin) <span class="text-rose-500">*</span></label>
                            <input type="number" step="0.001" min="0.001" name="berat_kg" x-model="form.berat_kg" :disabled="form.bentuk_material !== 'manual'" placeholder="Contoh: 125.5" class="w-full max-w-sm rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        </div>

                        {{-- Ringkasan Hasil Kalkulasi --}}
                        <div class="efficiency-summary-bar flex flex-wrap items-center justify-between gap-3 rounded-xl px-4 py-3 text-sm ring-1" :class="computedWeightKg() > 0 ? 'bg-blue-50 ring-blue-200' : 'bg-amber-50 ring-amber-200'">
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                                <div>
                                    <span class="text-slate-600">Volume Terhitung:</span>
                                    <span class="ml-1 font-bold text-slate-900" x-text="computedWeightKg().toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 3 }) + ' Kg'"></span>
                                </div>
                                <span class="hidden text-slate-300 sm:inline">|</span>
                                <div>
                                    <span class="text-slate-600">Harga Efektif:</span>
                                    <span class="ml-1 font-semibold text-slate-800" x-text="formatRupiah(effectiveUnitPrice()) + '/Kg'"></span>
                                </div>
                            </div>
                            <div class="font-bold" :class="computedWeightKg() > 0 ? 'text-blue-700' : 'text-amber-800'" x-text="computedWeightKg() > 0 ? ('Estimasi Potensi / Hemat: ' + formatRupiah(previewSavings())) : 'Lengkapi dimensi / berat (> 0 Kg)'"></div>
                        </div>
                    </div>

                    {{-- Section 4: Catatan --}}
                    <div class="efficiency-modal-section space-y-3 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-slate-100 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-slate-500 text-[11px] font-bold text-white">4</span>
                            <label class="text-xs font-bold uppercase tracking-wider text-slate-800">Catatan Tambahan (Opsional)</label>
                        </div>
                        <textarea name="catatan" x-model="form.catatan" rows="2" placeholder="Keterangan tambahan lokasi scrap atau detail ukuran pekerjaan..." class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"></textarea>
                    </div>
                </div>

                {{-- Sticky Footer --}}
                <div class="efficiency-modal-footer flex shrink-0 flex-wrap items-center justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                    <button type="button" @click="modalOpen = false" class="efficiency-btn rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Batal</button>
                    <template x-if="!editMode">
                        <button
                            type="submit"
                            name="save_and_add_more"
                            value="1"
                            class="efficiency-btn rounded-lg border border-blue-600 bg-blue-50 px-4 py-2.5 text-sm font-semibold text-blue-700 transition hover:bg-blue-100"
                        >
                            Simpan &amp; Tambah Baris Lagi untuk Order Ini
                        </button>
                    </template>
                    <button type="submit" class="efficiency-btn rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-blue-700" x-text="editMode ? 'Simpan Perubahan' : 'Simpan Catatan'"></button>
                </div>
            </form>
        </div>
    </div>
</div>
