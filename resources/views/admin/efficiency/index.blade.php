<x-layouts.admin title="Efisiensi & Material Bekas - WOMS">
    @php
        $currentSumber = $sumber ?? 'all';
        $tabs = [
            'dashboard' => ['label' => 'Dashboard', 'icon' => 'bar-chart-3'],
            'material-bekas' => ['label' => 'Material Bekas', 'icon' => 'layers'],
            'consumable' => ['label' => 'Consumable & Biaya OS', 'icon' => 'flame'],
            'rekap-pdf' => ['label' => 'Rekap & PDF', 'icon' => 'file-spreadsheet'],
            'master-harga' => ['label' => 'Master Harga', 'icon' => 'tags'],
        ];
        $flashSuccess = session('success') ?? session('status');
    @endphp

    <div class="space-y-4">
        {{-- Header Executive Banner --}}
        <div class="flex flex-col gap-3 rounded-2xl bg-gradient-to-r from-slate-900 via-slate-800 to-teal-900 p-4 text-white shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/15">
                    <i data-lucide="recycle" class="h-5 w-5 text-emerald-300"></i>
                </span>
                <div>
                    <h1 class="text-base font-extrabold tracking-tight sm:text-lg">EFISIENSI &amp; MATERIAL BEKAS</h1>
                    <p class="text-xs text-slate-200/85">Rekapitulasi Efisiensi Seksi Bengkel Mesin: Material Bekas (Scrap), Fabrikasi BMS, Consumable Bulanan, &amp; Biaya OS</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="inline-flex items-center gap-1.5 rounded-lg bg-white/10 px-3 py-1.5 font-semibold text-teal-100 ring-1 ring-white/15">
                    <i data-lucide="calendar" class="h-3.5 w-3.5"></i>
                    Periode: {{ $monthOptions[$month] ?? $month }} {{ $year }}
                </span>
            </div>
        </div>

        {{-- Segmented Pill Tab Bar --}}
        <div class="grid grid-cols-2 gap-1.5 rounded-xl border border-slate-200 bg-slate-100 p-1.5 sm:grid-cols-5">
            @foreach ($tabs as $tabKey => $tabMeta)
                <a
                    href="{{ route('admin.efficiency.index', ['tab' => $tabKey, 'year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                    class="inline-flex items-center justify-center gap-1.5 rounded-lg px-3 py-2 text-center text-xs font-bold transition {{ $activeTab === $tabKey ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:bg-white hover:text-slate-900' }}"
                >
                    <i data-lucide="{{ $tabMeta['icon'] }}" class="h-3.5 w-3.5"></i>
                    <span>{{ $tabMeta['label'] }}</span>
                </a>
            @endforeach
        </div>

        @if ($flashSuccess)
            <div class="flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800">
                <i data-lucide="check-circle-2" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600"></i>
                <span>{{ $flashSuccess }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-800">
                <i data-lucide="alert-circle" class="mt-0.5 h-4 w-4 shrink-0 text-rose-600"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs text-rose-800">
                <div class="font-bold">Periksa kembali data yang diinput:</div>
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
