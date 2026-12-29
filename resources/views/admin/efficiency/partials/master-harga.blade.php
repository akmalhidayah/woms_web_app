@php
    $currentMasterStatus = $masterStatus ?? 'all';
    $requestedSection = request('master_section');
    if ($errors->hasAny(['nama_barang', 'harga_satuan', 'uid_appsheet'])) {
        $initialMasterSection = 'consumable';
    } elseif ($errors->hasAny(['kode', 'nama_item', 'harga_material', 'harga_consumable', 'harga_upah'])) {
        $initialMasterSection = 'reference';
    } elseif (in_array($requestedSection, ['reference', 'consumable'], true)) {
        $initialMasterSection = $requestedSection;
    } elseif ($search !== '' && $referencePrices->isEmpty() && $consumablePrices->isNotEmpty()) {
        $initialMasterSection = 'consumable';
    } else {
        $initialMasterSection = 'reference';
    }
@endphp

<div
    x-data="{
        masterSection: @js($initialMasterSection),
        refModalOpen: false,
        refEditMode: false,
        refAction: @js(route('admin.efficiency.reference-prices.store')),
        refForm: { kode: '', kategori: 'Plate Work', nama_item: '', satuan: 'Kg', harga_material: 0, harga_consumable: 0, harga_upah: 0, is_active: true },

        consModalOpen: false,
        consEditMode: false,
        consAction: @js(route('admin.efficiency.consumable-prices.store')),
        consForm: { uid_appsheet: '', nama_barang: '', kategori: 'Kawat Las', satuan: 'Pcs', harga_satuan: 0, is_active: true },

        setSection(section) {
            this.masterSection = section;
            this.$nextTick(() => window.lucide?.createIcons());
        },
        openRefCreate() {
            this.refEditMode = false;
            this.refAction = @js(route('admin.efficiency.reference-prices.store'));
            this.refForm = { kode: '', kategori: 'Plate Work', nama_item: '', satuan: 'Kg', harga_material: 0, harga_consumable: 0, harga_upah: 0, is_active: true };
            this.refModalOpen = true;
        },
        openRefEdit(item, url) {
            this.refEditMode = true;
            this.refAction = url;
            this.refForm = {
                kode: item.kode || '',
                kategori: item.kategori || 'Plate Work',
                nama_item: item.nama_item || '',
                satuan: item.satuan || 'Kg',
                harga_material: item.harga_material ?? 0,
                harga_consumable: item.harga_consumable ?? 0,
                harga_upah: item.harga_upah ?? 0,
                is_active: Boolean(item.is_active),
            };
            this.refModalOpen = true;
        },
        refTotalPreview() {
            return (parseFloat(this.refForm.harga_material) || 0)
                + (parseFloat(this.refForm.harga_consumable) || 0)
                + (parseFloat(this.refForm.harga_upah) || 0);
        },
        openConsCreate() {
            this.consEditMode = false;
            this.consAction = @js(route('admin.efficiency.consumable-prices.store'));
            this.consForm = { uid_appsheet: '', nama_barang: '', kategori: 'Kawat Las', satuan: 'Pcs', harga_satuan: 0, is_active: true };
            this.consModalOpen = true;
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
        },
        formatRupiah(val) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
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
                        {{ $referencePrices->count() }}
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
                <form method="POST" action="{{ route('admin.efficiency.master-prices.seed') }}">
                    @csrf
                    <button type="submit" class="eff-btn-outline inline-flex items-center gap-1.5 transition">
                        <i data-lucide="database" class="h-3.5 w-3.5 text-slate-600"></i>
                        Muat Harga Standar
                    </button>
                </form>

                <button
                    type="button"
                    x-show="masterSection === 'reference'"
                    @click="openRefCreate()"
                    class="eff-btn-blue inline-flex items-center gap-1.5 shadow-xs transition"
                >
                    <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                    Tambah Harga Pembanding
                </button>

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

        {{-- Sub-Toolbar: Pencarian & Filter Status --}}
        <div class="eff-subtoolbar flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-100">
            <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="master-harga">
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="tipe" value="{{ $tipe }}">
                <input type="hidden" name="sumber" value="{{ $sumber ?? 'all' }}">
                <input type="hidden" name="master_section" :value="masterSection">

                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Cari kode, kategori, UID AppSheet, atau nama item..."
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

                @if ($search !== '' || $currentMasterStatus !== 'all')
                    <a
                        :href="@js(route('admin.efficiency.index', ['tab' => 'master-harga', 'year' => $year, 'month' => $month])) + '&master_section=' + masterSection"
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

        {{-- Tabel 1: Master Harga Pembanding Kontrak --}}
        <div x-show="masterSection === 'reference'" class="overflow-x-auto">
            <table class="eff-table min-w-full divide-y divide-slate-200 text-left text-slate-700">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Kategori</th>
                        <th>Uraian Item</th>
                        <th class="text-right">Material</th>
                        <th class="text-right">Consumable</th>
                        <th class="text-right">Upah Kerja</th>
                        <th class="text-right">Total / Satuan</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($referencePrices as $ref)
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap font-bold text-slate-900">{{ $ref->kode }}</td>
                            <td class="whitespace-nowrap">
                                <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-semibold text-slate-600">
                                    {{ $ref->kategori }}
                                </span>
                            </td>
                            <td class="font-medium text-slate-800">{{ $ref->nama_item }}</td>
                            <td class="whitespace-nowrap text-right text-slate-700 tabular-nums">Rp {{ number_format((float) $ref->harga_material, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap text-right text-slate-600 tabular-nums">Rp {{ number_format((float) $ref->harga_consumable, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap text-right text-slate-600 tabular-nums">Rp {{ number_format((float) $ref->harga_upah, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap text-right font-bold text-emerald-600 tabular-nums">
                                Rp {{ number_format($ref->totalCostPerUnit(), 0, ',', '.') }}/{{ $ref->satuan }}
                            </td>
                            <td class="whitespace-nowrap text-center">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-semibold {{ $ref->is_active ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200/80' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $ref->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap text-center">
                                <div class="inline-flex items-center gap-1">
                                    <button
                                        type="button"
                                        @click='openRefEdit(@json($ref), @json(route("admin.efficiency.reference-prices.update", $ref)))'
                                        class="eff-icon-btn border border-slate-200 bg-white text-slate-500 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
                                        title="Edit Harga Pembanding"
                                        aria-label="Edit Harga Pembanding"
                                    >
                                        <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                    </button>
                                    <form method="POST" action="{{ route('admin.efficiency.reference-prices.toggle', $ref) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button
                                            type="submit"
                                            class="eff-icon-btn border transition {{ $ref->is_active ? 'border-slate-200 bg-white text-slate-500 hover:border-amber-300 hover:bg-amber-50 hover:text-amber-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}"
                                            title="{{ $ref->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                            aria-label="{{ $ref->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                        >
                                            <i data-lucide="power" class="h-3.5 w-3.5"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.efficiency.reference-prices.destroy', $ref) }}" onsubmit="return confirm('Hapus item harga pembanding ini? Snapshot transaksi lama tetap aman.')">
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
                            <td colspan="9" class="py-10 text-center text-xs text-slate-500">Belum ada data master harga pembanding.</td>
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

    {{-- Modal Reference Price --}}
    <div
        x-show="refModalOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        class="efficiency-modal-backdrop fixed inset-0 z-50 flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-[2px] sm:p-6"
        @keydown.escape.window="refModalOpen = false"
    >
        <div class="efficiency-modal flex max-h-[90vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" @click.outside="refModalOpen = false">
            <div class="efficiency-modal-header flex shrink-0 items-center justify-between gap-4 bg-gradient-to-r from-[#1e3a8a] via-[#1d4ed8] to-[#2563eb] px-6 py-4 text-white">
                <div class="flex items-center gap-3.5">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white ring-1 ring-white/25">
                        <i data-lucide="tags" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold tracking-tight text-white sm:text-lg" x-text="refEditMode ? 'Edit Harga Pembanding Kontrak' : 'Tambah Harga Pembanding Kontrak'"></h3>
                        <p class="mt-0.5 text-xs text-blue-100">Referensi harga Material, Consumable, &amp; Upah Kerja untuk perhitungan efisiensi</p>
                    </div>
                </div>
                <button type="button" @click="refModalOpen = false" class="efficiency-close-btn flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/10 text-white ring-1 ring-white/20 transition hover:bg-white/20" aria-label="Tutup modal">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>
            <form method="POST" :action="refAction" class="flex min-h-0 flex-1 flex-col">
                @csrf
                <template x-if="refEditMode"><input type="hidden" name="_method" value="PUT"></template>

                <div class="efficiency-modal-body flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-blue-100 bg-blue-50/40 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-blue-100/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">1</span>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Identitas Item Kontrak</h4>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Kode <span class="text-rose-500">*</span></label>
                                <input type="text" name="kode" x-model="refForm.kode" required placeholder="Fab.MS 4-12" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Kategori <span class="text-rose-500">*</span></label>
                                <input type="text" name="kategori" x-model="refForm.kategori" required placeholder="Plate Work / Steel Structure" class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Uraian Item <span class="text-rose-500">*</span></label>
                                <input type="text" name="nama_item" x-model="refForm.nama_item" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Satuan <span class="text-rose-500">*</span></label>
                                <input type="text" name="satuan" x-model="refForm.satuan" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>
                    </div>

                    <div class="efficiency-modal-section space-y-4 rounded-xl border border-slate-200 bg-slate-50/80 p-4 sm:p-5">
                        <div class="flex items-center gap-2 border-b border-slate-200/80 pb-2.5">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-blue-600 text-[11px] font-bold text-white">2</span>
                            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Komponen Harga Satuan (Rp)</h4>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Harga Material <span class="text-rose-500">*</span></label>
                                <input type="number" step="0.01" min="0" name="harga_material" x-model="refForm.harga_material" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Harga Consumable <span class="text-rose-500">*</span></label>
                                <input type="number" step="0.01" min="0" name="harga_consumable" x-model="refForm.harga_consumable" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Harga Upah <span class="text-rose-500">*</span></label>
                                <input type="number" step="0.01" min="0" name="harga_upah" x-model="refForm.harga_upah" required class="w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-800 shadow-xs focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none">
                            </div>
                        </div>
                        <div class="efficiency-summary-bar flex flex-wrap items-center justify-between gap-2 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm">
                            <span class="font-medium text-slate-700">Total Otomatis (Order Bengkel): <strong class="text-blue-700" x-text="formatRupiah(refTotalPreview()) + '/' + (refForm.satuan || 'Kg')"></strong></span>
                            <span class="text-slate-600">Order Jasa: <strong class="text-slate-900" x-text="formatRupiah(refForm.harga_material)"></strong></span>
                        </div>
                        <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" x-model="refForm.is_active" class="h-4 w-4 rounded border-slate-300 text-blue-600">
                            Status Aktif
                        </label>
                    </div>
                </div>

                <div class="efficiency-modal-footer flex shrink-0 justify-end gap-3 border-t border-slate-200 bg-slate-50 px-6 py-4">
                    <button type="button" @click="refModalOpen = false" class="efficiency-btn rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-100">Batal</button>
                    <button type="submit" class="efficiency-btn rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-blue-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>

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
