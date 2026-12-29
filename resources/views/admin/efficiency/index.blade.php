<x-layouts.admin title="Efisiensi & Material Bekas - WOMS">
    @php
        $currentSumber = $sumber ?? 'all';
        $tabs = [
            'dashboard' => ['label' => 'Dashboard', 'icon' => 'bar-chart-3', 'count' => null],
            'material-bekas' => ['label' => 'Material Bekas', 'icon' => 'layers', 'count' => $stats['scrap_usages_count'] ?? 0],
            'consumable' => ['label' => 'Consumable & Biaya OS', 'icon' => 'flame', 'count' => $stats['consumable_usages_count'] ?? 0],
            'rekap-pdf' => ['label' => 'Rekap & PDF', 'icon' => 'file-spreadsheet', 'count' => null],
            'master-harga' => ['label' => 'Master Harga', 'icon' => 'tags', 'count' => ($stats['reference_prices_count'] ?? 0) + ($stats['consumable_prices_count'] ?? 0)],
        ];
        $flashSuccess = session('success') ?? session('status');
    @endphp

    <style>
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

    <div class="order-list-compact space-y-4">
        {{-- Hero Header (Selaras dengan Create HPP & halaman admin WOMS lainnya) --}}
        <section class="order-list-hero rounded-[1.35rem] border border-blue-100 bg-blue-50 px-5 py-4 shadow-sm">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex items-center gap-4">
                    <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-white text-blue-600 shadow-sm ring-1 ring-blue-200">
                        <i data-lucide="recycle" class="h-[18px] w-[18px]"></i>
                    </span>
                    <div>
                        <h1 class="text-[1.3rem] font-bold leading-none tracking-tight text-slate-900">Efisiensi &amp; Material Bekas</h1>
                        <p class="mt-1 text-[11px] text-slate-600">Rekapitulasi Material Bekas (Scrap), Fabrikasi BMS, Consumable Bulanan, &amp; Biaya OS</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-xl border border-blue-200 bg-white px-3 py-2 text-[11px] font-semibold text-blue-700 shadow-xs">
                        <i data-lucide="calendar" class="h-3.5 w-3.5 text-blue-600"></i>
                        {{ $monthOptions[$month] ?? $month }} {{ $year }}
                    </span>
                    <a
                        href="{{ route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber, 'open_create' => 1]) }}"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2 text-[11px] font-semibold text-white shadow-xs transition hover:bg-blue-700"
                    >
                        <i data-lucide="plus-circle" class="h-[13px] w-[13px]"></i>
                        Catat Material Bekas
                    </a>
                </div>
            </div>
        </section>

        {{-- Navigation Tabs (Selaras dengan tab Create HPP) --}}
        <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <nav class="overflow-x-auto" aria-label="Menu Efisiensi & Material Bekas">
                <div class="flex min-w-max items-center gap-1.5">
                    @foreach ($tabs as $tabKey => $tabMeta)
                        @php
                            $isActive = $activeTab === $tabKey;
                        @endphp
                        <a
                            href="{{ route('admin.efficiency.index', ['tab' => $tabKey, 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                            @if ($isActive) aria-current="page" @endif
                            class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-2 text-[11px] font-semibold transition {{ $isActive ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-200 bg-white text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700' }}"
                        >
                            <i data-lucide="{{ $tabMeta['icon'] }}" class="h-3.5 w-3.5"></i>
                            <span>{{ $tabMeta['label'] }}</span>
                            @if ($tabMeta['count'] !== null)
                                <span class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[9px] font-bold {{ $isActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $tabMeta['count'] }}
                                </span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </nav>
        </div>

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
