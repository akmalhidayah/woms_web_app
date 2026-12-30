@csrf

@php
    $initialUnitKerja = trim((string) old('unit_kerja', $order->unit_kerja));
    $initialSeksi = trim((string) old('seksi', $order->seksi));
    $initialSeksi = $initialSeksi === 'General' ? 'Tidak ada seksi' : $initialSeksi;
    $initialStructureUnit = $structureUnitOptions->firstWhere('name', $initialUnitKerja);
    $initialSectionOptions = $initialStructureUnit?->sections?->pluck('name')->values() ?? collect();
    $isLegacyStructurePair = $order->exists && (
        ! $initialStructureUnit
        || ($initialSeksi !== ''
            && $initialSeksi !== 'Tidak ada seksi'
            && ! $initialSectionOptions->contains($initialSeksi))
    );
@endphp

@if ($errors->any())
    <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-4 text-sm text-rose-700">
        <div class="font-semibold">Periksa kembali data order pekerjaan.</div>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="space-y-6">
    <section class="rounded-3xl border border-slate-200 bg-white p-5">
        <div class="mb-4 flex items-center gap-3">
            <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                <i data-lucide="file-pen-line" class="h-5 w-5"></i>
            </span>
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Informasi Utama</h2>
                <p class="text-sm text-slate-500">Data dasar order pekerjaan yang akan tampil di daftar admin.</p>
            </div>
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            <div class="space-y-2">
                <label for="nomor_order" class="text-sm font-semibold text-slate-700">Nomor Order</label>
                <input
                    id="nomor_order"
                    name="nomor_order"
                    type="text"
                    value="{{ old('nomor_order', $order->nomor_order) }}"
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    placeholder="ORD-2026-0001"
                    required
                >
                @error('nomor_order')
                    <p class="text-sm font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label for="notifikasi" class="text-sm font-semibold text-slate-700">Notifikasi</label>
                <input
                    id="notifikasi"
                    name="notifikasi"
                    type="text"
                    value="{{ old('notifikasi', $order->notifikasi) }}"
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    placeholder="Nomor notifikasi"
                >
                @error('notifikasi')
                    <p class="text-sm font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-2">
                <label for="nama_pekerjaan" class="text-sm font-semibold text-slate-700">Nama Pekerjaan</label>
                <input
                    id="nama_pekerjaan"
                    name="nama_pekerjaan"
                    type="text"
                    value="{{ old('nama_pekerjaan', $order->nama_pekerjaan) }}"
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    placeholder="Contoh: Perbaikan conveyor workshop"
                    required
                >
            </div>

            <div class="order-structure-searchable space-y-2">
                <label for="unit_kerja" class="text-sm font-semibold text-slate-700">Unit Kerja</label>
                <select
                    id="unit_kerja"
                    name="unit_kerja"
                    data-order-unit-select
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    required
                >
                    <option value="">Cari atau pilih Unit Kerja...</option>
                    @foreach ($structureUnitOptions as $unitWork)
                        <option
                            value="{{ $unitWork->name }}"
                            data-seksi='@json($unitWork->sections->pluck('name')->values())'
                            data-official="{{ $unitWork->seniorManager?->name ?? '' }}"
                            data-seksi-officials='@json($unitWork->sections->mapWithKeys(fn ($section) => [$section->name => (string) ($section->manager?->name ?? '')]))'
                            @selected($initialUnitKerja === $unitWork->name)
                        >
                            {{ $unitWork->name }}
                        </option>
                    @endforeach
                    @if ($isLegacyStructurePair && ! $initialStructureUnit && $initialUnitKerja !== '')
                        <option value="{{ $initialUnitKerja }}" data-seksi="[]" selected>{{ $initialUnitKerja }}</option>
                    @endif
                </select>
                @error('unit_kerja')
                    <p class="text-sm font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="order-structure-searchable space-y-2">
                <label for="seksi" class="text-sm font-semibold text-slate-700">Seksi</label>
                <select
                    id="seksi"
                    name="seksi"
                    data-order-section-select
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    required
                >
                    <option value="">Pilih Unit Kerja terlebih dahulu</option>
                    @foreach ($initialSectionOptions as $sectionName)
                        <option value="{{ $sectionName }}" @selected($initialSeksi === $sectionName)>{{ $sectionName }}</option>
                    @endforeach
                    @if ($initialStructureUnit && $initialSectionOptions->isEmpty())
                        <option value="Tidak ada seksi" @selected($initialSeksi === 'Tidak ada seksi')>Tidak ada seksi</option>
                    @elseif ($isLegacyStructurePair && $initialSeksi !== '' && ! $initialSectionOptions->contains($initialSeksi))
                        <option value="{{ $initialSeksi }}" selected>{{ $initialSeksi }}</option>
                    @endif
                </select>
                @error('seksi')
                    <p class="text-sm font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </section>

    <section class="rounded-3xl border border-slate-200 bg-white p-5">
        <div class="mb-4 flex items-center gap-3">
            <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-indigo-50 text-indigo-600">
                <i data-lucide="badge-check" class="h-5 w-5"></i>
            </span>
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Prioritas dan Timeline</h2>
                <p class="text-sm text-slate-500">Tentukan urgensi pekerjaan dan target penyelesaiannya.</p>
            </div>
        </div>

        <div class="grid gap-5 lg:grid-cols-2">
            <div class="space-y-2">
                <label for="prioritas" class="text-sm font-semibold text-slate-700">Prioritas</label>
                <input
                    type="hidden"
                    id="prioritas"
                    name="prioritas"
                    value="{{ old('prioritas', $order->prioritas ?? \App\Models\Order::PRIORITY_LOW) }}"
                >
                <div class="space-y-2">
                    <select
                        id="prioritas_primary"
                        class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                        required
                    >
                        @foreach (\App\Models\Order::priorityPrimaryOptions() as $value => $label)
                            <option value="{{ $value }}" @selected(\App\Models\Order::priorityPrimaryFor(old('prioritas', $order->prioritas ?? \App\Models\Order::PRIORITY_LOW)) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select
                        id="prioritas_emergency"
                        class="hidden w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    >
                        @foreach (\App\Models\Order::priorityEmergencyOptions() as $value => $label)
                            <option value="{{ $value }}" @selected(\App\Models\Order::priorityEmergencyFor(old('prioritas', $order->prioritas ?? \App\Models\Order::PRIORITY_LOW)) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="space-y-2">
                <label for="tanggal_order" class="text-sm font-semibold text-slate-700">Tanggal Order</label>
                <input
                    id="tanggal_order"
                    name="tanggal_order"
                    type="date"
                    value="{{ old('tanggal_order', optional($order->tanggal_order)->format('Y-m-d')) }}"
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    required
                >
            </div>

            <div class="space-y-2">
                <label for="target_selesai" class="text-sm font-semibold text-slate-700">Target Selesai</label>
                <input
                    id="target_selesai"
                    name="target_selesai"
                    type="date"
                    value="{{ old('target_selesai', optional($order->target_selesai)->format('Y-m-d')) }}"
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    required
                >
            </div>
        </div>
    </section>

    <section class="rounded-3xl border border-slate-200 bg-white p-5">
        <div class="mb-4 flex items-center gap-3">
            <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-amber-50 text-amber-600">
                <i data-lucide="sticky-note" class="h-5 w-5"></i>
            </span>
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Deskripsi dan Catatan</h2>
                <p class="text-sm text-slate-500">Berikan konteks pekerjaan agar mudah dipahami di halaman detail.</p>
            </div>
        </div>

        <div class="grid gap-5">
            <div class="space-y-2">
                <label for="deskripsi" class="text-sm font-semibold text-slate-700">Deskripsi</label>
                <textarea
                    id="deskripsi"
                    name="deskripsi"
                    rows="5"
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    placeholder="Deskripsi lengkap order pekerjaan"
                    required
                >{{ old('deskripsi', $order->deskripsi) }}</textarea>
            </div>

            <div class="space-y-2">
                <label for="catatan" class="text-sm font-semibold text-slate-700">Catatan</label>
                <textarea
                    id="catatan"
                    name="catatan"
                    rows="4"
                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm text-slate-900 focus:border-blue-300 focus:outline-none focus:ring-4 focus:ring-blue-100"
                    placeholder="Catatan tambahan admin"
                >{{ old('catatan', $order->catatan) }}</textarea>
            </div>

            @if ($order->exists)
                <div class="rounded-2xl border border-slate-200 bg-slate-50/80 px-4 py-3">
                    <label for="exclude_from_efficiency" class="flex cursor-pointer items-center gap-3 text-sm font-medium text-slate-700">
                        <input type="hidden" name="exclude_from_efficiency" value="0">
                        <input
                            id="exclude_from_efficiency"
                            name="exclude_from_efficiency"
                            type="checkbox"
                            value="1"
                            class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                            @checked((bool) old('exclude_from_efficiency', $order->exclude_from_efficiency))
                        >
                        <span>Order ini pakai material baru (sembunyikan ikon efisiensi)</span>
                    </label>
                </div>
            @endif
        </div>
    </section>

    <div class="flex flex-col gap-3 rounded-3xl border border-slate-200 bg-slate-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-slate-500">Nomor order harus unik. Setelah order dibuat, dokumen pendukung dapat diunggah dari halaman detail.</p>

        <div class="flex gap-3">
            <a href="{{ route('admin.orders.index') }}" class="inline-flex items-center rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-600 transition hover:bg-slate-100">
                Kembali
            </a>
            <button type="submit" class="inline-flex items-center rounded-2xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white transition hover:bg-blue-700">
                {{ $submitLabel }}
            </button>
        </div>
    </div>
</div>

@include('admin.orders.partials.searchable-structure-support')

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const structurePair = window.OrderStructureSelectPair?.create({
            unitSelect: document.querySelector('[data-order-unit-select]'),
            sectionSelect: document.querySelector('[data-order-section-select]'),
            unitPlaceholder: 'Cari atau pilih Unit Kerja...',
            sectionPlaceholder: 'Cari atau pilih Seksi...',
        });

        structurePair?.setValues(
            @json($initialUnitKerja),
            @json($initialSeksi),
            { allowLegacy: @json($isLegacyStructurePair) }
        );

        const hiddenInput = document.getElementById('prioritas');
        const primarySelect = document.getElementById('prioritas_primary');
        const emergencySelect = document.getElementById('prioritas_emergency');

        if (!hiddenInput || !primarySelect || !emergencySelect) {
            return;
        }

        const priorityUrgent = @json(\App\Models\Order::PRIORITY_URGENT);
        const priorityHigh = @json(\App\Models\Order::PRIORITY_HIGH);
        const priorityMedium = @json(\App\Models\Order::PRIORITY_MEDIUM);
        const priorityLow = @json(\App\Models\Order::PRIORITY_LOW);

        const syncPriorityField = (currentPriority = priorityLow) => {
            const primaryValue = currentPriority === priorityUrgent || currentPriority === priorityHigh
                ? 'emergency'
                : currentPriority === priorityMedium
                    ? 'high'
                    : 'medium';

            primarySelect.value = primaryValue;

            if (primaryValue === 'emergency') {
                emergencySelect.classList.remove('hidden');
                emergencySelect.disabled = false;
                emergencySelect.value = currentPriority === priorityUrgent ? priorityUrgent : priorityHigh;
                hiddenInput.value = emergencySelect.value;
                return;
            }

            emergencySelect.classList.add('hidden');
            emergencySelect.disabled = true;
            emergencySelect.value = priorityHigh;
            hiddenInput.value = primaryValue === 'high' ? priorityMedium : priorityLow;
        };

        primarySelect.addEventListener('change', () => {
            if (primarySelect.value === 'emergency') {
                emergencySelect.classList.remove('hidden');
                emergencySelect.disabled = false;
                if (!emergencySelect.value) {
                    emergencySelect.value = priorityHigh;
                }
                hiddenInput.value = emergencySelect.value || priorityHigh;
                return;
            }

            emergencySelect.classList.add('hidden');
            emergencySelect.disabled = true;
            hiddenInput.value = primarySelect.value === 'high' ? priorityMedium : priorityLow;
        });

        emergencySelect.addEventListener('change', () => {
            hiddenInput.value = emergencySelect.value || priorityHigh;
        });

        syncPriorityField(hiddenInput.value || priorityLow);
    });
</script>
