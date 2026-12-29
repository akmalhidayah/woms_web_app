<x-layouts.admin title="Garansi">
    @php
        $formatRupiah = function ($value): string {
            $normalized = number_format((float) $value, 2, ',', '.');

            return str_ends_with($normalized, ',00')
                ? substr($normalized, 0, -3)
                : rtrim(rtrim($normalized, '0'), ',');
        };
    @endphp

    @if (session('status'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="woms-exec-page space-y-3.5">
        <section class="woms-exec-hero" aria-label="Header & Filter Set Garansi">
            <div class="flex flex-col gap-3.5 xl:flex-row xl:items-center xl:justify-between">
                <div class="flex items-center gap-3.5">
                    <span class="woms-exec-hero-icon inline-flex shrink-0 items-center justify-center">
                        <i data-lucide="shield-check" class="h-5 w-5"></i>
                    </span>
                    <div class="min-w-0 space-y-2">
                        <h1 class="text-base font-extrabold uppercase tracking-tight text-white sm:text-lg">Set Garansi</h1>

                        <form method="GET" action="{{ route('admin.garansi.index') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                            <label class="woms-exec-search-pill">
                                <i data-lucide="search" class="h-3.5 w-3.5 shrink-0 text-slate-400"></i>
                                <input
                                    type="text"
                                    name="search"
                                    value="{{ $search }}"
                                    placeholder="Masukkan Nomor Order..."
                                >
                            </label>

                            <button type="submit" class="woms-exec-pill-submit transition">
                                <i data-lucide="search" class="h-3 w-3"></i>
                                Cari
                            </button>

                            @if ($search !== '')
                                <a href="{{ route('admin.garansi.index', ['tab' => $activeTab]) }}" class="woms-exec-pill-reset transition">
                                    <i data-lucide="rotate-ccw" class="h-3 w-3"></i>
                                    Reset
                                </a>
                            @endif
                        </form>
                    </div>
                </div>
            </div>
        </section>

        <nav class="woms-exec-tab-track no-scrollbar" aria-label="Status set garansi">
            @foreach ($tabOptions as $tabKey => $tabLabel)
                @php
                    $isActiveTab = $activeTab === $tabKey;
                    $tabQuery = array_filter([
                        'tab' => $tabKey,
                        'search' => $search !== '' ? $search : null,
                    ]);
                @endphp
                <a
                    href="{{ route('admin.garansi.index', $tabQuery) }}"
                    @if ($isActiveTab) aria-current="page" @endif
                    class="woms-exec-tab-item transition {{ $isActiveTab ? 'woms-exec-tab-item-active' : '' }}"
                >
                    <span>{{ $tabLabel }}</span>
                    <span class="woms-exec-tab-count">{{ $tabCounts[$tabKey] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>

        <section class="overflow-hidden rounded-[1.25rem] border border-slate-200 bg-white shadow-sm">

            <div class="hidden md:block overflow-x-auto">
                <table class="min-w-full text-[11px] text-slate-700">
                    <thead class="border-b border-slate-200 bg-slate-50 text-slate-600 uppercase tracking-wide">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold">Nomor Order</th>
                            <th class="px-4 py-3 text-left font-semibold">Unit Kerja</th>
                            <th class="px-4 py-3 text-left font-semibold">Mulai Garansi</th>
                            <th class="px-4 py-3 text-left font-semibold">Berakhir Garansi</th>
                            <th class="px-4 py-3 text-left font-semibold">Set Garansi</th>
                            <th class="px-4 py-3 text-left font-semibold">Status</th>
                            <th class="px-4 py-3 text-left font-semibold">Gambar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($garansiList as $g)
                            <tr data-garansi-order="{{ $g['order_id'] }}" class="transition hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">{{ $g['order_number'] }}</div>
                                    <div class="mt-1 max-w-[260px] break-words text-[10px] leading-4 text-slate-600">{{ $g['order_name'] ?? '-' }}</div>
                                    <div class="mt-0.5 text-[10px] font-medium text-blue-600">Notif: {{ $g['notification_number'] ?? '-' }}</div>
                                    <div class="mt-0.5 text-[10px] font-semibold text-slate-700">
                                        Total HPP: {{ $g['hpp_total'] !== null ? 'Rp '.$formatRupiah($g['hpp_total']) : '-' }}
                                    </div>
                                </td>

                                <td class="px-4 py-3 text-slate-700">
                                    {{ $g['unit_kerja'] ?? '-' }}
                                </td>

                                <td class="px-4 py-3 text-slate-700">
                                    @if (($g['ttd_date'] ?? '-') !== '-')
                                        <span class="inline-flex items-center gap-1">
                                            <i data-lucide="calendar-check-2" class="h-3 w-3 text-emerald-600"></i>
                                            {{ $g['ttd_date'] }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>

                                <td class="px-4 py-3 text-slate-700">
                                    @if (array_key_exists('garansi_months', $g) && $g['garansi_months'] !== null)
                                        @if (($g['end_date'] ?? '-') !== '-')
                                            {{ $g['end_date'] }}
                                            <span class="text-[10px] text-slate-500">({{ $g['garansi_months'] }} {{ \Illuminate\Support\Str::plural('Bln', (int) $g['garansi_months']) }})</span>
                                        @else
                                            <span class="text-[10px] text-slate-500">
                                                {{ $g['garansi_months'] }} {{ \Illuminate\Support\Str::plural('Bulan', (int) $g['garansi_months']) }}
                                                <small class="text-slate-400">(Belum ada tanggal akhir)</small>
                                            </span>
                                        @endif
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>

                                <td class="px-4 py-3 text-slate-700">
                                    <form method="POST" action="{{ route('admin.garansi.update', ['order' => $g['order_route_key']]) }}" class="flex min-w-[170px] items-center gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="search" value="{{ $search }}">
                                        <input type="hidden" name="tab" value="{{ $activeTab }}">
                                        <input type="hidden" name="page" value="{{ $garansiList->currentPage() }}">
                                        <select name="garansi_months" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-[11px] text-slate-700">
                                            <option value="">Pilih Garansi</option>
                                            @foreach ([0, 1, 3, 6, 12] as $month)
                                                <option value="{{ $month }}" @selected((string) ($g['garansi_months'] ?? '') === (string) $month)>{{ $month }} Bulan</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="inline-flex h-8 items-center justify-center rounded-lg bg-emerald-600 px-3 text-[10px] font-semibold text-white transition hover:bg-emerald-700">
                                            Simpan
                                        </button>
                                    </form>
                                </td>

                                <td class="px-4 py-3">
                                    @php
                                        $status = $g['status'] ?? null;
                                    @endphp

                                    @if ($status === 'Masih Berlaku')
                                        <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] text-emerald-800">
                                            <i data-lucide="check-circle-2" class="h-3 w-3"></i> Masih Berlaku
                                        </span>
                                    @elseif ($status === 'Sudah Berakhir')
                                        <span class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2 py-0.5 text-[10px] text-rose-800">
                                            <i data-lucide="x-circle" class="h-3 w-3"></i> Sudah Berakhir
                                        </span>
                                    @elseif ($status === 'Tidak Memiliki Garansi')
                                        <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] text-slate-700">
                                            <i data-lucide="ban" class="h-3 w-3"></i> Tidak Memiliki Garansi
                                        </span>
                                    @elseif ($status === 'Belum Diatur')
                                        <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] text-amber-800">
                                            <i data-lucide="clock-3" class="h-3 w-3"></i> Belum Diatur
                                        </span>
                                    @else
                                        <span class="text-[10px] text-slate-400">-</span>
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    @if (!empty($g['gambar']) && is_array($g['gambar']) && count($g['gambar']) > 0)
                                        <button
                                            type="button"
                                            onclick='openGaransiModal(@json($g["gambar"]))'
                                            class="inline-flex items-center gap-2 text-[11px] font-medium text-sky-600 hover:text-sky-700"
                                            title="Lihat gambar pekerjaan">
                                            <i data-lucide="images" class="h-4 w-4"></i>
                                            <span>Lihat</span>
                                            <span class="text-[10px] text-slate-500">({{ count($g['gambar']) }})</span>
                                        </button>
                                    @else
                                        <span class="text-[10px] text-slate-400">Belum ada</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-8 text-center text-gray-500">
                                    {{ $activeTab === 'set' ? 'Belum ada garansi yang sudah diset.' : 'Tidak ada garansi yang perlu tindakan.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="space-y-3 p-4 md:hidden">
                @forelse ($garansiList as $g)
                    <div data-garansi-order="{{ $g['order_id'] }}" class="rounded-lg border border-slate-200 bg-white p-3 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="text-sm font-semibold text-slate-800">{{ $g['order_number'] }}</div>
                                <div class="mt-1 break-words text-[11px] leading-4 text-slate-600">{{ $g['order_name'] ?? '-' }}</div>
                                <div class="mt-0.5 text-[10px] font-medium text-blue-600">Notif: {{ $g['notification_number'] ?? '-' }}</div>
                                <div class="mt-0.5 text-[10px] font-semibold text-slate-700">
                                    Total HPP: {{ $g['hpp_total'] !== null ? 'Rp '.$formatRupiah($g['hpp_total']) : '-' }}
                                </div>
                                <div class="mt-1 text-[11px] text-slate-500">{{ $g['unit_kerja'] ?? '-' }}</div>
                            </div>

                            <div class="text-right">
                                @php
                                    $status = $g['status'] ?? null;
                                @endphp
                                @if ($status === 'Masih Berlaku')
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] text-emerald-800">
                                        <i data-lucide="check-circle-2" class="h-3 w-3"></i> Masih
                                    </span>
                                @elseif ($status === 'Sudah Berakhir')
                                    <span class="inline-flex items-center gap-1 rounded-full bg-rose-100 px-2 py-0.5 text-[10px] text-rose-800">
                                        <i data-lucide="x-circle" class="h-3 w-3"></i> Berakhir
                                    </span>
                                @elseif ($status === 'Tidak Memiliki Garansi')
                                    <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] text-slate-700">
                                        <i data-lucide="ban" class="h-3 w-3"></i> Tanpa
                                    </span>
                                @elseif ($status === 'Belum Diatur')
                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] text-amber-800">
                                        <i data-lucide="clock-3" class="h-3 w-3"></i> Belum
                                    </span>
                                @else
                                    <span class="text-[10px] text-slate-400">-</span>
                                @endif
                            </div>
                        </div>

                        <div class="mt-3 grid grid-cols-2 gap-2 text-[11px] text-slate-700">
                            <div>
                                <div class="text-[10px] text-slate-500">Mulai</div>
                                <div class="mt-1">{{ $g['ttd_date'] ?? '-' }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] text-slate-500">Berakhir</div>
                                @if (array_key_exists('garansi_months', $g) && $g['garansi_months'] !== null)
                                    <div class="mt-1">
                                        {{ $g['end_date'] ?? '-' }}
                                        <div class="text-[10px] text-slate-500">({{ $g['garansi_months'] }} bln)</div>
                                    </div>
                                @else
                                    <div class="mt-1 text-slate-400">-</div>
                                @endif
                            </div>
                        </div>

                        <div class="mt-3 flex items-center justify-between">
                            <div>
                                @if (!empty($g['gambar']) && is_array($g['gambar']) && count($g['gambar']) > 0)
                                    <button type="button" onclick='openGaransiModal(@json($g["gambar"]))' class="inline-flex items-center gap-2 text-[11px] text-sky-600 hover:text-sky-700">
                                        <i data-lucide="images" class="h-4 w-4"></i> Lihat ({{ count($g['gambar']) }})
                                    </button>
                                @else
                                    <span class="text-[10px] text-slate-400">Tidak ada gambar</span>
                                @endif
                            </div>

                            <div class="text-[10px] text-slate-500">
                                {{ $g['garansi_label'] ?? '' }}
                            </div>
                        </div>

                        <form method="POST" action="{{ route('admin.garansi.update', ['order' => $g['order_route_key']]) }}" class="mt-3 flex items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="search" value="{{ $search }}">
                            <input type="hidden" name="tab" value="{{ $activeTab }}">
                            <input type="hidden" name="page" value="{{ $garansiList->currentPage() }}">
                            <select name="garansi_months" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-[11px] text-slate-700">
                                <option value="">Pilih Garansi</option>
                                @foreach ([0, 1, 3, 6, 12] as $month)
                                    <option value="{{ $month }}" @selected((string) ($g['garansi_months'] ?? '') === (string) $month)>{{ $month }} Bulan</option>
                                @endforeach
                            </select>
                            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-lg bg-emerald-600 px-3 text-[11px] font-semibold text-white">
                                Simpan
                            </button>
                        </form>
                    </div>
                @empty
                    <div class="py-8 text-center text-gray-500">
                        {{ $activeTab === 'set' ? 'Belum ada garansi yang sudah diset.' : 'Tidak ada garansi yang perlu tindakan.' }}
                    </div>
                @endforelse
            </div>

            @if (method_exists($garansiList, 'links') && $garansiList->hasPages())
                <div class="mt-4 border-t border-slate-200 px-4 py-4">
                    {{ $garansiList->links() }}
                </div>
            @endif
        </section>
    </div>

    <div id="garansiImageModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/60 p-4">
        <div id="garansiModalContent" class="relative w-full max-w-4xl rounded-lg bg-white p-4 shadow-lg">
            <button id="garansiCloseModalBtn" class="absolute right-3 top-3 text-2xl leading-none text-gray-600 hover:text-red-600" aria-label="Close">&times;</button>

            <div class="relative">
                <div id="garansiCarouselContainer" class="flex transition-transform duration-300 ease-in-out"></div>

                <button id="garansiPrevBtn" class="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-gray-800/60 p-2 text-white hover:bg-gray-800/90" aria-label="Previous">&lt;</button>
                <button id="garansiNextBtn" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-gray-800/60 p-2 text-white hover:bg-gray-800/90" aria-label="Next">&gt;</button>
            </div>
        </div>
    </div>

    <script>
        (function() {
            let currentIndex = 0;
            let images = [];

            function el(id) { return document.getElementById(id); }

            window.openGaransiModal = function(imgList) {
                const modal = el('garansiImageModal');
                const container = el('garansiCarouselContainer');

                images = Array.isArray(imgList) ? imgList : [imgList];
                container.innerHTML = '';
                currentIndex = 0;

                images.forEach((img) => {
                    const wrapper = document.createElement('div');
                    wrapper.className = 'flex w-full flex-shrink-0 items-center justify-center';
                    wrapper.style.minWidth = '100%';

                    const imgEl = document.createElement('img');
                    imgEl.alt = 'Gambar pekerjaan';
                    imgEl.className = 'max-h-96 object-contain';
                    imgEl.src = img;

                    wrapper.appendChild(imgEl);
                    container.appendChild(wrapper);
                });

                updateCarousel();
                modal?.classList.remove('hidden');
                modal?.classList.add('flex');
            };

            window.closeGaransiModal = function() {
                const modal = el('garansiImageModal');
                modal?.classList.add('hidden');
                modal?.classList.remove('flex');
            };

            function updateCarousel() {
                const container = el('garansiCarouselContainer');
                if (!container) return;
                container.style.transform = `translateX(-${currentIndex * 100}%)`;
            }

            el('garansiPrevBtn')?.addEventListener('click', () => {
                if (!images.length) return;
                currentIndex = currentIndex === 0 ? images.length - 1 : currentIndex - 1;
                updateCarousel();
            });

            el('garansiNextBtn')?.addEventListener('click', () => {
                if (!images.length) return;
                currentIndex = currentIndex === images.length - 1 ? 0 : currentIndex + 1;
                updateCarousel();
            });

            el('garansiCloseModalBtn')?.addEventListener('click', () => window.closeGaransiModal());

            el('garansiImageModal')?.addEventListener('click', (event) => {
                const modalContent = el('garansiModalContent');
                if (modalContent && !modalContent.contains(event.target)) {
                    window.closeGaransiModal();
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') window.closeGaransiModal();
            });
        })();
    </script>
</x-layouts.admin>
