@php
    $currentMasterStatus = $masterStatus ?? 'all';
    $currentContractYear = $contractYearFilter ?? '';
    $currentContractJenis = $contractJenisFilter ?? 'all';
    $officialContractsList = $officialContracts ?? collect();
    $contractYearOptions = $masterContractYears ?? [];
    $requestedSection = request('master_section');
    if ($errors->hasAny(['nama_barang', 'harga_satuan', 'uid_appsheet'])) {
        $initialMasterSection = 'consumable';
    } elseif (in_array($requestedSection, ['reference', 'consumable'], true)) {
        $initialMasterSection = $requestedSection;
    } elseif ($search !== '' && $officialContractsList->isEmpty() && $consumablePrices->isNotEmpty()) {
        $initialMasterSection = 'consumable';
    } else {
        $initialMasterSection = 'reference';
    }
    $hasReferenceFilter = $search !== '' || $currentContractYear !== '' || $currentContractJenis !== 'all';
    $hasConsumableFilter = $search !== '' || $currentMasterStatus !== 'all';
@endphp

<div
    x-data="{
        masterSection: @js($initialMasterSection),

        consModalOpen: false,
        consEditMode: false,
        consAction: @js(route('admin.efficiency.consumable-prices.store')),
        consForm: { uid_appsheet: '', nama_barang: '', kategori: 'Kawat Las', satuan: 'Pcs', harga_satuan: 0, is_active: true },

        setSection(section) {
            this.masterSection = section;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        openConsCreate() {
            this.consEditMode = false;
            this.consAction = @js(route('admin.efficiency.consumable-prices.store'));
            this.consForm = { uid_appsheet: '', nama_barang: '', kategori: 'Kawat Las', satuan: 'Pcs', harga_satuan: 0, is_active: true };
            this.consModalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        openConsEdit(item, url) {
            this.consEditMode = true;
            this.consAction = url;
            this.consForm = {
                uid_appsheet: item.uid_appsheet || '',
                nama_barang: item.nama_barang || '',
                kategori: item.kategori || 'Consumable Bengkel',
                satuan: item.satuan || 'Pcs',
                harga_satuan: item.harga_satuan ?? 0,
                is_active: Boolean(item.is_active),
            };
            this.consModalOpen = true;
            this.$nextTick(() => window.lucide?.createIcons());
        }
    }"
>
    {{-- Kartu Terpadu Master Harga --}}
    <section class="eff-card shadow-xs">
        {{-- Header Bar: Sub-Tab Segmented Switcher & Tombol Aksi --}}
        <div class="eff-toolbar flex flex-wrap items-center justify-between gap-3 border-b border-slate-100">
            <div class="eff-seg-group" role="tablist" aria-label="Kategori Master Harga">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="masterSection === 'reference'"
                    @click="setSection('reference')"
                    class="eff-seg-item inline-flex items-center gap-1.5 transition"
                    :class="masterSection === 'reference' ? 'eff-seg-active' : 'text-slate-600 hover:text-slate-900'"
                >
                    <span>Harga Pembanding Kontrak</span>
                    <span
                        class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] font-bold"
                        :class="masterSection === 'reference' ? 'bg-white/20 text-white' : 'bg-white text-slate-600'"
                    >
                        {{ $officialContractsList->count() }}
                    </span>
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="masterSection === 'consumable'"
                    @click="setSection('consumable')"
                    class="eff-seg-item inline-flex items-center gap-1.5 transition"
                    :class="masterSection === 'consumable' ? 'eff-seg-active' : 'text-slate-600 hover:text-slate-900'"
                >
                    <span>Harga Consumable</span>
                    <span
                        class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] font-bold"
                        :class="masterSection === 'consumable' ? 'bg-white/20 text-white' : 'bg-white text-slate-600'"
                    >
                        {{ $consumablePrices->count() }}
                    </span>
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if ($canManageMasterContracts ?? false)
                    <a
                        href="{{ route('admin.fabrication-construction-contracts.index') }}"
                        x-show="masterSection === 'reference'"
                        class="eff-btn-blue inline-flex items-center gap-1.5 shadow-xs transition"
                    >
                        <span>Kelola di Master Data Kontrak &rarr;</span>
                    </a>
                @endif

                <button
                    type="button"
                    x-show="masterSection === 'consumable'"
                    x-cloak
                    @click="openConsCreate()"
                    class="eff-btn-blue inline-flex items-center gap-1.5 shadow-xs transition"
                >
                    <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                    Tambah Harga Consumable
                </button>
            </div>
        </div>

        {{-- Sub-Toolbar 1: Filter Live Master Data Kontrak --}}
        <div x-show="masterSection === 'reference'" class="eff-subtoolbar flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-100">
            <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="master-harga">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="tipe" value="{{ $tipe }}">
                <input type="hidden" name="sumber" value="{{ $sumber ?? 'all' }}">
                <input type="hidden" name="master_section" value="reference">

                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Cari uraian item, sub jenis, atau kategori..."
                        class="eff-search-input w-60 border border-slate-200 bg-white text-slate-700 focus:border-blue-500 focus:outline-none sm:w-72"
                    >
                </div>

                <select name="contract_year" aria-label="Tahun Kontrak" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                    <option value="">Semua Tahun</option>
                    @foreach ($contractYearOptions as $yrOpt)
                        <option value="{{ $yrOpt }}" @selected((string) $currentContractYear === (string) $yrOpt)>Tahun {{ $yrOpt }}</option>
                    @endforeach
                </select>

                <select name="contract_jenis" aria-label="Jenis Item Kontrak" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                    <option value="all" @selected($currentContractJenis === 'all')>Semua Jenis</option>
                    <option value="{{ \App\Models\FabricationConstructionContract::JENIS_MATERIAL }}" @selected($currentContractJenis === \App\Models\FabricationConstructionContract::JENIS_MATERIAL)>MATERIAL</option>
                    <option value="{{ \App\Models\FabricationConstructionContract::JENIS_JASA_FABRIKASI }}" @selected($currentContractJenis === \App\Models\FabricationConstructionContract::JENIS_JASA_FABRIKASI)>JASA FABRIKASI</option>
                    <option value="{{ \App\Models\FabricationConstructionContract::JENIS_JASA_KONSTRUKSI }}" @selected($currentContractJenis === \App\Models\FabricationConstructionContract::JENIS_JASA_KONSTRUKSI)>JASA PEKERJAAN KONSTRUKSI</option>
                </select>

                <button type="submit" class="eff-btn-navy inline-flex items-center gap-1.5 transition">
                    <i data-lucide="search" class="h-3.5 w-3.5"></i>
                    Cari
                </button>

                @if ($hasReferenceFilter)
                    <a
                        href="{{ route('admin.efficiency.index', ['tab' => 'master-harga', 'year' => $year, 'month' => $month, 'master_section' => 'reference']) }}"
                        class="eff-btn-outline inline-flex items-center transition"
                    >
                        Reset
                    </a>
                @endif
            </form>

            <span class="text-[11px] italic text-slate-500">
                Harga resmi dikelola terpusat di Master Data &rarr; Kontrak Jasa Fabrikasi Konstruksi. Perubahan tidak mengubah snapshot transaksi historis.
            </span>
        </div>

        {{-- Sub-Toolbar 2: Filter Master Harga Consumable --}}
        <div x-show="masterSection === 'consumable'" x-cloak class="eff-subtoolbar flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-100">
            <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="master-harga">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="tipe" value="{{ $tipe }}">
                <input type="hidden" name="sumber" value="{{ $sumber ?? 'all' }}">
                <input type="hidden" name="master_section" value="consumable">

                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Cari UID AppSheet, kategori, atau nama barang..."
                        class="eff-search-input w-64 border border-slate-200 bg-white text-slate-700 focus:border-blue-500 focus:outline-none sm:w-80"
                    >
                </div>

                <select name="status" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                    <option value="all" @selected($currentMasterStatus === 'all')>Semua Status</option>
                    <option value="active" @selected($currentMasterStatus === 'active')>Aktif Saja</option>
                    <option value="inactive" @selected($currentMasterStatus === 'inactive')>Nonaktif Saja</option>
                </select>

                <button type="submit" class="eff-btn-navy inline-flex items-center gap-1.5 transition">
                    <i data-lucide="search" class="h-3.5 w-3.5"></i>
                    Cari
                </button>

                @if ($hasConsumableFilter)
                    <a
                        href="{{ route('admin.efficiency.index', ['tab' => 'master-harga', 'year' => $year, 'month' => $month, 'master_section' => 'consumable']) }}"
                        class="eff-btn-outline inline-flex items-center transition"
                    >
                        Reset
                    </a>
                @endif
            </form>

            <span class="text-[11px] italic text-slate-400">
                Perubahan tidak mengubah snapshot transaksi historis
            </span>
        </div>

        {{-- Tabel 1: Data Live Master Kontrak Jasa Fabrikasi & Konstruksi (Read-Only) --}}
        <div x-show="masterSection === 'reference'" class="overflow-x-auto">
            <table class="eff-table min-w-full divide-y divide-slate-200 text-left text-slate-700">
                <thead>
                    <tr>
                        <th>Tahun</th>
                        <th>Jenis</th>
                        <th>Sub Jenis</th>
                        <th>Uraian Item</th>
                        <th>Satuan</th>
                        <th class="text-right">Harga Satuan (Rp)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($officialContractsList as $contract)
                        @php
                            $isMaterialJenis = strtoupper(trim((string) $contract->jenis_item)) === \App\Models\FabricationConstructionContract::JENIS_MATERIAL;
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap font-bold text-slate-900 tabular-nums">{{ $contract->tahun }}</td>
                            <td class="whitespace-nowrap">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ $isMaterialJenis ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-200/80' : 'bg-amber-50 text-amber-700 ring-1 ring-amber-200/80' }}">
                                    {{ $contract->jenis_item }}
                                </span>
                            </td>
                            <td class="text-slate-600">
                                {{ $contract->sub_jenis_item ?: '-' }}
                                @if (filled($contract->kategori_item))
                                    <div class="mt-0.5 text-[10px] text-slate-400">{{ $contract->kategori_item }}</div>
                                @endif
                            </td>
                            <td class="font-medium text-slate-800">{{ $contract->nama_item }}</td>
                            <td class="whitespace-nowrap text-slate-600">{{ $contract->satuan }}</td>
                            <td class="whitespace-nowrap text-right font-bold text-emerald-600 tabular-nums">
                                Rp {{ number_format((float) $contract->harga_satuan, 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-xs text-slate-500">
                                Belum ada data item Kontrak Jasa Fabrikasi &amp; Konstruksi yang sesuai filter.
                                @if ($canManageMasterContracts ?? false)
                                    <a href="{{ route('admin.fabrication-construction-contracts.index') }}" class="ml-1 font-semibold text-blue-600 underline hover:text-blue-700">
                                        Buka Master Data Kontrak &rarr;
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Tabel 2: Master Harga Consumable Bengkel --}}
        <div x-show="masterSection === 'consumable'" x-cloak class="overflow-x-auto">
            <table class="eff-table min-w-full divide-y divide-slate-200 text-left text-slate-700">
                <thead>
                    <tr>
                        <th>UID AppSheet</th>
                        <th>Kategori</th>
                        <th>Nama Barang</th>
                        <th>Satuan</th>
                        <th class="text-right">Harga Satuan</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($consumablePrices as $cp)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap font-mono text-xs text-slate-600">{{ $cp->uid_appsheet ?: '-' }}</td>
                            <td class="whitespace-nowrap">
                                <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-semibold text-slate-600">
                                    {{ $cp->kategori ?: 'Consumable' }}
                                </span>
                            </td>
                            <td class="font-bold text-slate-900">{{ $cp->nama_barang }}</td>
                            <td class="whitespace-nowrap text-slate-600">{{ $cp->satuan }}</td>
                            <td class="whitespace-nowrap text-right font-bold text-emerald-600 tabular-nums">
                                Rp {{ number_format((float) $cp->harga_satuan, 0, ',', '.') }}
                            </td>
                            <td class="whitespace-nowrap text-center">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ $cp->is_active ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/80' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $cp->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap text-center">
                                <div class="inline-flex items-center gap-1">
                                    <button
                                        type="button"
                                        @click='openConsEdit(@json($cp), @json(route("admin.efficiency.consumable-prices.update", $cp)))'
                                        class="eff-icon-btn border border-slate-200 bg-white text-slate-500 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
                                        title="Edit Harga Consumable"
                                        aria-label="Edit Harga Consumable"
                                    >
                                        <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                    </button>
                                    <form method="POST" action="{{ route('admin.efficiency.consumable-prices.toggle', $cp) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="eff-icon-btn border transition {{ $cp->is_active ? 'border-slate-200 bg-white text-slate-500 hover:border-amber-300 hover:bg-amber-50 hover:text-amber-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}"
                                            title="{{ $cp->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                            aria-label="{{ $cp->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                        >
                                            <i data-lucide="power" class="h-3.5 w-3.5"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.efficiency.consumable-prices.destroy', $cp) }}" onsubmit="return confirm('Hapus harga consumable ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="eff-icon-btn border border-rose-200/80 bg-rose-50/70 text-rose-600 transition hover:bg-rose-100"
                                            title="Hapus"
                                            aria-label="Hapus"
                                        >
                                            <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-10 text-center text-xs text-slate-500">Belum ada data master harga consumable.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Modal Consumable Price --}}
    <div
        x-show="consModalOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        class="efficiency-modal-backdrop fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[2px] sm:p-6"
        @keydown.escape.window="consModalOpen = false"
    >
        <div class="efficiency-modal flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" @click.outside="consModalOpen = false">
            <div class="efficiency-modal-header flex shrink-0 items-center justify-between gap-4 bg-gradient-to-r from-[#1e3a8a] via-[#1d4ed8] to-[#2563eb] px-6 py-4 text-white">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white ring-1 ring-white/25">
                        <i data-lucide="package" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold tracking-tight text-white sm:text-lg" x-text="consEditMode ? 'Edit Harga Consumable' : 'Tambah Harga Consumable'"></h3>
                        <p class="mt-0.5 text-xs text-blue-100">Master harga barang habis pakai bengkel untuk pencocokan otomatis History Consumable</p>
                    </div>
                </div>
                <button type="button" @click="consModalOpen = false" class="efficiency-close-btn flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/10 text-white ring-1 ring-white/20 transition hover:bg-white/20" aria-label="Tutup modal">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
            <form method="POST" :action="consAction" class="flex min-h-0 flex-1 flex-col">
                @csrf
                <template x-if="consEditMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="efficiency-modal-body flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-blue-100 bg-blue-50/40 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-blue-100/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">1</span>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Identitas Barang Consumable</h4>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">UID AppSheet (Opsional)</label>
                                <input type="text" name="uid_appsheet" x-model="consForm.uid_appsheet" placeholder="SI00013378" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Kategori</label>
                                <input type="text" name="kategori" x-model="consForm.kategori" placeholder="Kawat Las / Gerinda / Gas" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>
                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700">Nama Barang Consumable <span class="text-rose-500">*</span></label>
                            <input type="text" name="nama_barang" x-model="consForm.nama_barang" required placeholder="KAPUR BESI" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                        </div>
                    </div>

                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-slate-200/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">2</span>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Satuan &amp; Harga Referensi</h4>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Satuan <span class="text-rose-500">*</span></label>
                                <input type="text" name="satuan" x-model="consForm.satuan" required placeholder="Pcs / Kg / Tabung" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Harga Satuan (Rp) <span class="text-rose-500">*</span></label>
                                <input type="number" step="0.01" min="0" name="harga_satuan" x-model="consForm.harga_satuan" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>
                        <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" x-model="consForm.is_active" class="h-4 w-4 rounded border-slate-300 text-blue-600">
                            Status Aktif
                        </label>
                    </div>
                </div>

                <div class="efficiency-modal-footer flex shrink-0 justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                    <button type="button" @click="consModalOpen = false" class="efficiency-btn rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Batal</button>
                    <button type="submit" class="efficiency-btn rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-blue-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
