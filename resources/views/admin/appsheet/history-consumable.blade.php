<x-layouts.admin title="History Consumable">
    @php
        $hasHistoryFilter = filled($filters['search'] ?? null)
            || filled($filters['input_type'] ?? null)
            || filled($filters['category'] ?? null)
            || filled($filters['date'] ?? null);
    @endphp
    <div
        class="woms-exec-page min-w-0 space-y-3.5"
        x-data="{
            previewImageUrl: '',
            previewImageAlt: '',
            openImagePreview(url, alt) {
                this.previewImageUrl = url;
                this.previewImageAlt = alt;
            },
            closeImagePreview() {
                this.previewImageUrl = '';
                this.previewImageAlt = '';
            },
        }"
        x-on:keydown.escape.window="closeImagePreview()"
    >
        <section class="woms-exec-hero" aria-label="Header & Filter History Consumable">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="history" class="h-5 w-5" aria-hidden="true"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">History Consumable</h1>

                        <form method="GET" action="{{ route('admin.appsheet.history-consumable.index') }}" class="flex flex-wrap items-center gap-2">
                            <label for="history-consumable-search" class="woms-exec-search-pill">
                                <i data-lucide="search" class="h-3.5 w-3.5 shrink-0 text-slate-400" aria-hidden="true"></i>
                                <input
                                    id="history-consumable-search"
                                    name="search"
                                    value="{{ $filters['search'] }}"
                                    type="search"
                                    placeholder="UID, consumable, requester, tujuan..."
                                    autocomplete="off"
                                    x-on:input.debounce.500ms="$el.form.requestSubmit()"
                                >
                            </label>

                            <label for="history-consumable-type" class="woms-exec-pill">
                                <span class="uppercase text-slate-500">Tipe:</span>
                                <select id="history-consumable-type" name="input_type" onchange="this.form.submit()">
                                    <option value="">Semua</option>
                                    <option value="STOCK IN" @selected($filters['input_type'] === 'STOCK IN')>STOCK IN</option>
                                    <option value="STOCK OUT" @selected($filters['input_type'] === 'STOCK OUT')>STOCK OUT</option>
                                </select>
                            </label>

                            <label for="history-consumable-category" class="woms-exec-pill">
                                <span class="uppercase text-slate-500">Kategori:</span>
                                <select id="history-consumable-category" name="category" onchange="this.form.submit()">
                                    <option value="">Semua</option>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category }}" @selected($filters['category'] === $category)>{{ $category }}</option>
                                    @endforeach
                                </select>
                            </label>

                            <label for="history-consumable-date" class="woms-exec-pill">
                                <span class="uppercase text-slate-500">Tanggal:</span>
                                <input id="history-consumable-date" name="date" value="{{ $filters['date'] }}" type="date" onchange="this.form.submit()">
                            </label>

                            <button type="submit" class="woms-exec-pill-submit transition">
                                <i data-lucide="search" class="h-3 w-3" aria-hidden="true"></i>
                                Filter
                            </button>

                            @if ($hasHistoryFilter)
                                <a href="{{ route('admin.appsheet.history-consumable.index') }}" class="woms-exec-pill-reset transition">
                                    <i data-lucide="rotate-ccw" class="h-3 w-3" aria-hidden="true"></i>
                                    Reset
                                </a>
                            @endif
                        </form>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-white/10 pt-3 xl:border-t-0 xl:pt-0">
                    @include('admin.appsheet.partials.google-connection', ['googleReturnTo' => 'history'])
                    <button
                        type="button"
                        @disabled($transactionItems->isEmpty())
                        x-on:click="$dispatch('open-consumable-transaction')"
                        class="woms-exec-btn-primary inline-flex items-center gap-1.5 shadow-xs transition"
                        title="{{ $transactionItems->isEmpty() ? ($transactionStockError ?: 'Daftar consumable belum tersedia') : 'Tambah transaksi consumable' }}"
                    >
                        <i data-lucide="plus" class="h-3.5 w-3.5" aria-hidden="true"></i>
                        Tambah Transaksi
                    </button>
                </div>
            </div>
        </section>

        @include('admin.appsheet.partials.google-messages')

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3.5 sm:px-5">
                <div>
                    <p class="text-xs font-bold text-slate-800">Riwayat transaksi</p>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1.5 text-[10px] font-semibold text-slate-600">
                    <i data-lucide="arrow-down-narrow-wide" class="h-3.5 w-3.5" aria-hidden="true"></i>
                    Terbaru lebih dahulu
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1060px] text-xs">
                    <caption class="sr-only">History Consumable</caption>
                    <thead class="border-b border-slate-200 bg-slate-50/80 text-[10px] uppercase tracking-[0.12em] text-slate-500">
                        <tr>
                            <th scope="col" class="whitespace-nowrap px-5 py-3.5 text-left font-semibold">Tanggal</th>
                            <th scope="col" class="px-4 py-3.5 text-left font-semibold">Requester</th>
                            <th scope="col" class="px-4 py-3.5 text-left font-semibold">Consumable</th>
                            <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-left font-semibold">Transaksi</th>
                            <th scope="col" class="px-4 py-3.5 text-left font-semibold">Tujuan Penggunaan</th>
                            <th scope="col" class="px-4 py-3.5 text-left font-semibold">Jenis Permintaan</th>
                            <th scope="col" class="px-4 py-3.5 text-left font-semibold">Category</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $row)
                            @php
                                $requester = $row['_requester'];
                                $requesterMeta = collect([
                                    $requester['position'],
                                    $requester['regu'] !== '' ? 'Regu '.$requester['regu'] : '',
                                    $requester['shift'] !== '' ? 'Shift '.$requester['shift'] : '',
                                ])->filter()->join(' · ');
                                $isStockIn = mb_strtoupper(trim((string) $row['INPUT TYPE'])) === 'STOCK IN';
                            @endphp
                            <tr class="group align-middle text-slate-700 transition-colors hover:bg-blue-50/40">
                                <td class="whitespace-nowrap px-5 py-3.5 text-left align-top">
                                    <div class="font-semibold tabular-nums text-slate-800">{{ $row['_date_display'] ?: '-' }}</div>
                                    @if ($row['_time_display'])
                                        <div class="mt-1 inline-flex items-center gap-1 text-[10px] tabular-nums text-slate-400">
                                            <i data-lucide="clock-3" class="h-3 w-3" aria-hidden="true"></i>
                                            {{ $row['_time_display'] }}
                                        </div>
                                    @endif
                                </td>
                                <td class="min-w-60 px-4 py-3.5 text-left align-top">
                                    <div class="flex items-center gap-3">
                                        @if ($row['_requester_avatar_url'])
                                            <button
                                                type="button"
                                                class="group relative inline-flex h-12 w-12 shrink-0 cursor-zoom-in items-center justify-center overflow-hidden rounded-xl bg-gradient-to-br from-blue-100 to-indigo-100 text-xs font-black text-blue-700 shadow-sm ring-1 ring-blue-200 transition hover:ring-2 hover:ring-blue-400 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2"
                                                aria-label="Lihat foto {{ $requester['name'] }}"
                                                title="Klik untuk melihat foto"
                                                x-on:click="openImagePreview(@js($row['_requester_avatar_url']), @js('Foto '.$requester['name']))"
                                            >
                                                {{ $requester['initials'] }}
                                                <img src="{{ $row['_requester_avatar_url'] }}" alt="Avatar {{ $requester['name'] }}" loading="lazy" class="absolute inset-0 h-full w-full bg-white object-contain object-center p-0.5" onerror="this.remove()">
                                                <span class="pointer-events-none absolute inset-0 flex items-center justify-center bg-slate-950/35 text-white opacity-0 transition group-hover:opacity-100" aria-hidden="true">
                                                    <i data-lucide="maximize-2" class="h-4 w-4"></i>
                                                </span>
                                            </button>
                                        @else
                                            <span class="relative inline-flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-gradient-to-br from-blue-100 to-indigo-100 text-xs font-black text-blue-700 shadow-sm ring-1 ring-blue-200">
                                                {{ $requester['initials'] }}
                                            </span>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="font-semibold leading-snug text-slate-900">{{ $requester['name'] }}</p>
                                            @if ($requesterMeta !== '')
                                                <p class="mt-1 max-w-48 text-[10px] leading-relaxed text-slate-400">{{ $requesterMeta }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="min-w-64 px-4 py-3.5 text-left align-top">
                                    <p class="text-sm font-bold leading-relaxed text-slate-900">{{ $row['DESC.'] ?: '-' }}</p>
                                    <p class="mt-1 font-mono text-[11px] font-semibold text-blue-600">{{ $row['UID'] ?: 'Tanpa UID' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-left align-top">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-bold {{ $isStockIn ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-1 ring-amber-200' }}">
                                        <i data-lucide="{{ $isStockIn ? 'arrow-down-to-line' : 'arrow-up-from-line' }}" class="h-3 w-3" aria-hidden="true"></i>
                                        {{ $row['INPUT TYPE'] ?: '-' }}
                                        <span class="opacity-40" aria-hidden="true">•</span>
                                        <span class="tabular-nums">Qty {{ $row['QTY'] }}</span>
                                    </span>
                                </td>
                                <td class="min-w-48 max-w-xs break-words px-4 py-3.5 align-top leading-relaxed">{{ $row['TUJUAN PENGGUNAAN'] ?: '-' }}</td>
                                <td class="px-4 py-3.5 align-top">
                                    <span class="inline-flex rounded-full bg-violet-50 px-2.5 py-1 text-[10px] font-semibold text-violet-700 ring-1 ring-violet-200">{{ $row['JENIS PERMINTAAN'] ?: 'Tidak diketahui' }}</span>
                                </td>
                                <td class="px-4 py-3.5 align-top">
                                    <span class="inline-flex rounded-full bg-sky-50 px-2.5 py-1 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200">{{ $row['CATEGORY'] ?: 'Tanpa category' }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-16 text-center">
                                    <span class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-400"><i data-lucide="package-search" class="h-6 w-6" aria-hidden="true"></i></span>
                                    <p class="mt-4 text-sm font-semibold text-slate-700">History belum dapat ditampilkan</p>
                                    <p class="mx-auto mt-1 max-w-sm text-xs leading-relaxed text-slate-500">
                                        @if ($sheetError || $googleConnectionError)
                                            Data History Consumable belum dapat dimuat. Coba perbarui koneksi atau muat ulang halaman.
                                        @elseif (! $googleConnected)
                                            Hubungkan Google untuk menampilkan History Consumable.
                                        @elseif ($totalRows > 0)
                                            Tidak ada transaksi yang sesuai dengan filter saat ini.
                                        @else
                                            Data History Consumable belum tersedia.
                                        @endif
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($rows->hasPages())
                <div class="border-t border-slate-200 bg-slate-50/40 px-4 py-3">{{ $rows->links() }}</div>
            @endif
        </section>

        @include('admin.appsheet.partials.image-preview-modal', ['compactPreview' => true])
        @include('admin.appsheet.partials.consumable-transaction-modal')
    </div>
</x-layouts.admin>
