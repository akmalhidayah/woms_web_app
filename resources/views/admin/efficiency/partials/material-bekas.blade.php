@php
    $currentSumber = $sumber ?? 'all';
@endphp

<div x-data>
    {{-- Kartu Terpadu Material Bekas & Pekerjaan --}}
    <section class="eff-card shadow-xs">
        {{-- Bar Filter & Ringkasan --}}
        <div class="eff-toolbar flex flex-wrap items-center justify-between gap-3 border-b border-slate-100">
            <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="tab" value="material-bekas">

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

                <select name="tipe" aria-label="Tipe Order" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                    <option value="all" @selected($tipe === 'all')>Semua Tipe</option>
                    <option value="bengkel" @selected($tipe === 'bengkel')>Order Bengkel</option>
                    <option value="jasa" @selected($tipe === 'jasa')>Order Jasa</option>
                </select>

                <select name="sumber" aria-label="Sumber Material" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                    <option value="all" @selected($currentSumber === 'all')>Semua Pekerjaan</option>
                    <option value="material_bekas" @selected($currentSumber === 'material_bekas')>Scrap Bekas</option>
                    <option value="material_baru" @selected($currentSumber === 'material_baru')>Fabrikasi Baru</option>
                </select>

                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute top-1/2 left-3 h-3.5 w-3.5 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="text"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Cari no. order, pekerjaan, material..."
                        class="eff-search-input w-56 border border-slate-200 bg-white text-slate-700 focus:border-blue-500 focus:outline-none sm:w-64"
                    >
                </div>

                <button type="submit" class="eff-btn-navy inline-flex items-center gap-1.5 shadow-xs transition">
                    <i data-lucide="sliders-horizontal" class="h-3.5 w-3.5"></i>
                    Filter
                </button>

                @if ($search !== '' || $tipe !== 'all' || $currentSumber !== 'all')
                    <a
                        href="{{ route('admin.efficiency.index', ['tab' => 'material-bekas', 'year' => $year, 'month' => $month]) }}"
                        class="eff-btn-outline inline-flex items-center transition"
                    >
                        Reset
                    </a>
                @endif
            </form>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-semibold text-slate-700 tabular-nums">
                    <span>{{ number_format($scrapSummary['filtered_count'] ?? $scrapSummary['count']) }} Baris</span>
                    <span class="text-slate-300">&middot;</span>
                    <span>{{ number_format($scrapSummary['total_kg'], 2, ',', '.') }} Kg</span>
                </span>
                @if ((float) ($scrapSummary['total_savings'] ?? 0) > 0)
                    <span class="inline-flex items-center rounded-full border border-emerald-200/80 bg-emerald-50/80 px-3 py-1 text-xs font-bold text-emerald-700 tabular-nums">
                        Rp {{ number_format($scrapSummary['total_savings'], 0, ',', '.') }}
                    </span>
                @endif
            </div>
        </div>

        {{-- Tabel Pemakaian Material Bekas & Pekerjaan --}}
        <div class="overflow-x-auto">
            <table class="eff-table min-w-full divide-y divide-slate-200 text-left text-slate-700">
                <thead>
                    <tr>
                        <th>Order &amp; Tanggal</th>
                        <th>Tipe</th>
                        <th>Pekerjaan &amp; Unit</th>
                        <th>Material &amp; Kategori</th>
                        <th class="text-right">Volume (Kg)</th>
                        <th class="text-right">Harga / Kg</th>
                        <th class="text-right">Potensi / Hemat</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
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
                                'material_contract_id' => $item->material_contract_id,
                                'service_contract_id' => $item->service_contract_id,
                                'kode_harga_snapshot' => $item->kode_harga_snapshot,
                                'contract_year_snapshot' => $item->contract_year_snapshot,
                                'material_contract_name_snapshot' => $item->material_contract_name_snapshot,
                                'service_contract_name_snapshot' => $item->service_contract_name_snapshot,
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
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap">
                                <div class="font-bold text-slate-900">{{ $item->nomor_order ?: '-' }}</div>
                                <div class="mt-0.5 text-[11px] text-slate-500 tabular-nums">{{ $item->tanggal?->format('d/m/Y') }}</div>
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($item->tipe_order === 'jasa')
                                    <span class="inline-flex rounded-full bg-sky-50 px-2.5 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/80">Jasa</span>
                                @else
                                    <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200/80">Bengkel</span>
                                @endif
                            </td>
                            <td>
                                <div class="font-bold text-slate-900">{{ $item->nama_pekerjaan }}</div>
                                @if ($item->unit_kerja || $item->seksi)
                                    <div class="mt-0.5 text-[11px] text-slate-500">{{ collect([$item->seksi, $item->unit_kerja])->filter()->unique()->implode(' · ') }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-bold text-slate-800">{{ $item->nama_material_bekas }}</span>
                                    @if ($item->isScrapMaterial())
                                        <span class="inline-flex rounded-md bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200/80">Scrap</span>
                                    @else
                                        <span class="inline-flex rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">Fabrikasi Baru</span>
                                    @endif
                                </div>
                                <div class="mt-0.5 text-[11px] text-slate-500">
                                    {{ $item->contractSummaryLabel() }} &middot; {{ strtoupper($item->bentuk_material) }}
                                    @if (! $item->usesOfficialContract() && $item->referencePrice && ! $item->referencePrice->is_active)
                                        <span class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[9px] font-semibold text-amber-700 ring-1 ring-amber-200">Ref Nonaktif</span>
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap text-right font-semibold text-slate-800 tabular-nums">{{ number_format((float) $item->berat_kg, 2, ',', '.') }}</td>
                            <td class="whitespace-nowrap text-right text-slate-700 tabular-nums">Rp {{ number_format((float) $item->snapshot_harga_satuan_efektif, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap text-right font-bold text-emerald-600 tabular-nums">Rp {{ number_format((float) $item->total_penghematan, 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap text-center">
                                <div class="inline-flex items-center gap-1">
                                    <button
                                        type="button"
                                        @click='$dispatch("open-scrap-edit", { item: @json($editPayload), updateUrl: @json(route("admin.efficiency.scrap.update", $item)) })'
                                        class="eff-icon-btn border border-slate-200 bg-white text-slate-500 transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700"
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
                                            class="eff-icon-btn border border-rose-200/80 bg-rose-50/70 text-rose-600 transition hover:bg-rose-100"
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
                            <td colspan="8" class="py-10 text-center text-xs text-slate-500">
                                Belum ada catatan pemakaian material pada periode {{ $periodShortLabel ?? ((int) $month === 0 ? 'Setahun Penuh '.$year : (($monthOptions[$month] ?? $month).' '.$year)) }}.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($scrapUsages->isNotEmpty())
                    <tfoot class="border-t border-slate-200 font-bold text-slate-900">
                        <tr>
                            <td colspan="4" class="uppercase tracking-wide text-slate-600">
                                Total Periode ({{ number_format($scrapSummary['filtered_count'] ?? $scrapSummary['count']) }} Baris)
                                @if ((float) ($scrapSummary['new_material_kg'] ?? 0) > 0)
                                    <span class="ml-2 text-[11px] font-medium normal-case text-slate-500">
                                        &middot; Scrap Bekas: {{ number_format($scrapSummary['scrap_only_kg'], 1, ',', '.') }} Kg (Rp {{ number_format($scrapSummary['scrap_only_rp'], 0, ',', '.') }})
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-right text-slate-900 tabular-nums">{{ number_format($scrapSummary['total_kg'], 2, ',', '.') }} Kg</td>
                            <td></td>
                            <td class="whitespace-nowrap text-right text-emerald-600 tabular-nums">Rp {{ number_format($scrapSummary['total_savings'], 0, ',', '.') }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        @if ($scrapUsages->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">
                {{ $scrapUsages->links() }}
            </div>
        @endif
    </section>

    @include('admin.efficiency.partials.scrap-calculator-modal')
</div>
