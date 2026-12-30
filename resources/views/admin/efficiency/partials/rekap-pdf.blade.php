@php
    $currentSumber = $sumber ?? 'all';
    $totals = $recap['totals'];
    $osDetail = $recap['os_detail'];
    $scrapByOrder = $recap['scrap_by_order'];
    $consumableByItem = $recap['consumable_by_item'];
    $netEfficiency = (float) ($totals['net_efficiency_rp'] ?? 0);
    $potentialTotal = (float) ($totals['scrap_total_rp'] ?? 0);
    $netRatioPct = $potentialTotal > 0 ? round(($netEfficiency / $potentialTotal) * 100) : 0;
@endphp

<div class="space-y-3.5">
    {{-- Pusat Cetak Laporan PDF --}}
    <section class="eff-card eff-toolbar shadow-xs">
        <div class="flex flex-col gap-3.5 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-center gap-3.5">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-slate-600">
                    <i data-lucide="file-text" class="h-4.5 w-4.5"></i>
                </span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-sm font-bold text-slate-900">Pusat Cetak Laporan PDF — {{ $recap['period_label'] }}</h2>
                        @if ($tipe !== 'all')
                            <span class="rounded-full bg-blue-50 px-2.5 py-0.5 text-[10px] font-semibold text-blue-700 ring-1 ring-blue-200">
                                Tipe: {{ $tipe === 'jasa' ? 'Order Jasa' : 'Order Bengkel' }}
                            </span>
                        @endif
                        @if ($currentSumber !== 'all')
                            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[10px] font-semibold text-emerald-700 ring-1 ring-emerald-200">
                                Sumber: {{ $currentSumber === 'material_bekas' ? 'Scrap Bekas' : 'Fabrikasi Baru' }}
                            </span>
                        @endif
                    </div>
                    <p class="mt-0.5 text-xs text-slate-500">Pilih bulan atau <strong>Setahun Penuh</strong> untuk cetak PDF maupun export Excel (.xlsx)</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-center gap-1.5">
                    <input type="hidden" name="tab" value="rekap-pdf">
                    <input type="hidden" name="tipe" value="{{ $tipe }}">
                    <input type="hidden" name="sumber" value="{{ $currentSumber }}">
                    <select name="month" aria-label="Bulan Rekap" onchange="this.form.submit()" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        <option value="0" @selected($month === 0)>Setahun Penuh</option>
                        @foreach ($monthOptions as $mNum => $mName)
                            <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mName }}</option>
                        @endforeach
                    </select>
                    <select name="year" aria-label="Tahun Rekap" onchange="this.form.submit()" class="eff-select-input border border-slate-200 bg-white font-medium text-slate-700 focus:border-blue-500 focus:outline-none">
                        @foreach ($yearOptions as $yOpt)
                            <option value="{{ $yOpt }}" @selected($year === $yOpt)>{{ $yOpt }}</option>
                        @endforeach
                    </select>
                </form>

                <a
                    href="{{ route('admin.efficiency.export.excel', ['year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-800 shadow-xs transition hover:bg-emerald-100"
                >
                    <i data-lucide="file-spreadsheet" class="h-3.5 w-3.5 text-emerald-700"></i>
                    Export Excel (.xlsx)
                </a>
                <a
                    href="{{ route('admin.efficiency.pdf.scrap', ['year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                    target="_blank"
                    rel="noopener"
                    class="eff-btn-outline inline-flex items-center gap-1.5 transition"
                >
                    <i data-lucide="file-text" class="h-3.5 w-3.5 text-blue-600"></i>
                    Cetak PDF Material Bekas per Order
                </a>
                <a
                    href="{{ route('admin.efficiency.pdf.consumable', ['year' => $year, 'month' => $month]) }}"
                    target="_blank"
                    rel="noopener"
                    class="eff-btn-amber-outline inline-flex items-center gap-1.5 transition"
                >
                    <i data-lucide="file-text" class="h-3.5 w-3.5 text-amber-600"></i>
                    Cetak PDF Consumable Bengkel {{ $month === 0 ? 'Tahunan' : 'Bulanan' }}
                </a>
                <a
                    href="{{ route('admin.efficiency.pdf.combined', ['year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                    target="_blank"
                    rel="noopener"
                    class="eff-btn-navy inline-flex items-center gap-1.5 shadow-xs transition"
                >
                    <i data-lucide="printer" class="h-3.5 w-3.5"></i>
                    Cetak PDF Laporan Gabungan
                </a>
            </div>
        </div>
    </section>

    {{-- Lembar Rekapitulasi Terpadu --}}
    <section class="eff-card shadow-xs">
        {{-- 4-Column Summary Strip --}}
        <div class="grid grid-cols-1 divide-y divide-slate-200 border-b border-slate-200 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x">
            <div class="eff-recap-cell bg-white">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Potensi Biaya Pihak Ke-3</div>
                <div class="mt-1 text-lg font-extrabold tracking-tight text-slate-900 tabular-nums">
                    Rp {{ number_format($totals['scrap_total_rp'], 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500">
                    Scrap Bekas: {{ number_format($totals['scrap_only_kg'], 1, ',', '.') }} Kg
                    @if ((float) ($totals['new_material_kg'] ?? 0) > 0)
                        · Fabrikasi: {{ number_format($totals['new_material_kg'], 1, ',', '.') }} Kg
                    @endif
                </div>
            </div>

            <div class="eff-recap-cell bg-white sm:border-l sm:border-slate-200 lg:border-l-0">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Biaya Tenaga Kerja OS</div>
                @if ($totals['os_is_configured'])
                    <div class="mt-1 text-lg font-extrabold tracking-tight text-slate-900 tabular-nums">
                        Rp {{ number_format($totals['os_total_rp'], 0, ',', '.') }}
                    </div>
                    <div class="mt-1 text-[11px] text-slate-500">
                        @if ($month === 0)
                            {{ $osDetail['months_count'] ?? 0 }} Bulan · Lembur Rp {{ number_format($osDetail['total_lembur'], 0, ',', '.') }}
                        @else
                            {{ $osDetail['jumlah_personil'] }} Personil + Lembur Rp {{ number_format($osDetail['total_lembur'], 0, ',', '.') }}
                        @endif
                    </div>
                @else
                    <div class="mt-1 text-base font-extrabold text-amber-600">Biaya OS belum diinput</div>
                    <div class="mt-1 text-[11px] text-slate-500">Rp 0 · Isi di tab Consumable &amp; Biaya OS</div>
                @endif
            </div>

            <div class="eff-recap-cell bg-white sm:border-t sm:border-slate-200 lg:border-t-0">
                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Consumable {{ $month === 0 ? 'Tahunan' : 'Bulanan' }}</div>
                <div class="mt-1 text-lg font-extrabold tracking-tight text-amber-700 tabular-nums">
                    Rp {{ number_format($totals['consumable_total_rp'], 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] text-slate-500">
                    {{ $totals['consumable_items_count'] }} barang · {{ $totals['consumable_rows_count'] }} transaksi
                </div>
            </div>

            <div class="eff-recap-cell bg-[#f0faf6] sm:border-t sm:border-l sm:border-slate-200 lg:border-t-0 lg:border-l-0">
                <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-800">Efisiensi Bersih</div>
                <div class="mt-1 text-lg font-extrabold tracking-tight {{ $netEfficiency < 0 ? 'text-rose-600' : 'text-emerald-700' }} tabular-nums">
                    {{ $netEfficiency < 0 ? '- Rp '.number_format(abs($netEfficiency), 0, ',', '.') : 'Rp '.number_format($netEfficiency, 0, ',', '.') }}
                </div>
                <div class="mt-1 text-[11px] font-medium {{ $netEfficiency < 0 ? 'text-rose-600' : 'text-emerald-700' }}">
                    @if ($potentialTotal > 0)
                        {{ $netRatioPct }}% dari Potensi
                    @else
                        Potensi &minus; (Biaya OS + Consumable)
                    @endif
                </div>
            </div>
        </div>

        {{-- Bagian A: Ringkasan Material Bekas & Pekerjaan per Order --}}
        <div>
            <div class="eff-section-head flex items-center justify-between border-b border-slate-200 bg-white">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-900">
                    A. Ringkasan Material Bekas &amp; Pekerjaan per Order — {{ strtoupper($recap['period_label']) }}
                </h3>
                <span class="text-[11px] font-semibold text-slate-500">{{ $scrapByOrder->count() }} Order</span>
            </div>

            <div class="overflow-x-auto">
                <table class="eff-table min-w-full divide-y divide-slate-200 text-left text-slate-700">
                    <thead>
                        <tr>
                            <th class="w-12">No</th>
                            <th>No. Order</th>
                            <th>Tipe</th>
                            <th>Nama Pekerjaan &amp; Unit</th>
                            <th>Rincian Material &amp; Sumber</th>
                            <th class="text-right">Total Berat (Kg)</th>
                            <th class="text-right">Total Potensi / Hemat (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($scrapByOrder as $idx => $group)
                            <tr class="transition hover:bg-slate-50/70">
                                <td class="text-slate-500 tabular-nums">{{ $idx + 1 }}</td>
                                <td class="whitespace-nowrap font-bold text-slate-900">{{ $group['nomor_order'] ?: '-' }}</td>
                                <td class="whitespace-nowrap">
                                    @if ($group['tipe_order'] === 'jasa')
                                        <span class="inline-flex rounded-full bg-sky-50 px-2.5 py-0.5 text-[10px] font-semibold text-sky-700 ring-1 ring-sky-200/80">Jasa</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-[10px] font-semibold text-amber-700 ring-1 ring-amber-200/80">Bengkel</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="font-bold text-slate-900">{{ $group['nama_pekerjaan'] }}</div>
                                    @if ($group['unit_kerja'] || $group['seksi'])
                                        <div class="mt-0.5 text-[11px] text-slate-500">{{ collect([$group['seksi'], $group['unit_kerja']])->filter()->unique()->implode(' · ') }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="font-medium text-slate-800">{{ $group['materials_summary'] }}</div>
                                    <div class="mt-0.5 text-[11px] text-slate-500">{{ $group['sumber_summary'] }}</div>
                                </td>
                                <td class="whitespace-nowrap text-right font-bold text-slate-900 tabular-nums">
                                    {{ number_format($group['total_berat_kg'], 2, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap text-right font-bold text-emerald-600 tabular-nums">
                                    Rp {{ number_format($group['total_penghematan'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-10 text-center text-xs text-slate-500">
                                    Belum ada data pemakaian material pada periode {{ $recap['period_label'] }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($scrapByOrder->isNotEmpty())
                        <tfoot class="border-t border-slate-200 font-bold text-slate-900">
                            <tr>
                                <td colspan="5" class="text-right uppercase tracking-wide text-slate-700">Total Potensi / Penghematan Material</td>
                                <td class="whitespace-nowrap text-right tabular-nums">{{ number_format($totals['scrap_total_kg'], 2, ',', '.') }} Kg</td>
                                <td class="whitespace-nowrap text-right text-emerald-600 tabular-nums">Rp {{ number_format($totals['scrap_total_rp'], 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- Bagian B: Ringkasan Consumable Bulanan per Barang --}}
        <div class="border-t border-slate-200">
            <div class="eff-section-head flex items-center justify-between border-b border-slate-200 bg-white">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-900">
                    B. Ringkasan Consumable Bulanan per Barang — {{ strtoupper($recap['period_label']) }}
                </h3>
                <span class="text-[11px] font-semibold text-slate-500">{{ $consumableByItem->count() }} Barang</span>
            </div>

            <div class="overflow-x-auto">
                <table class="eff-table min-w-full divide-y divide-slate-200 text-left text-slate-700">
                    <thead>
                        <tr>
                            <th class="w-12">No</th>
                            <th>Nama Barang</th>
                            <th>Kategori / Spesifikasi</th>
                            <th class="text-right">Jumlah / Satuan</th>
                            <th class="text-right">Harga Satuan</th>
                            <th class="text-right">Total Biaya (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($consumableByItem as $idx => $cItem)
                            <tr class="transition hover:bg-slate-50/70">
                                <td class="text-slate-500 tabular-nums">{{ $idx + 1 }}</td>
                                <td>
                                    <div class="font-bold text-slate-900">{{ $cItem['nama_barang'] }}</div>
                                    @if (! empty($cItem['uid_appsheet']))
                                        <div class="mt-0.5 text-[11px] text-slate-400">UID: {{ $cItem['uid_appsheet'] }} · {{ $cItem['transaksi_count'] }}x transaksi</div>
                                    @elseif (($cItem['transaksi_count'] ?? 0) > 1)
                                        <div class="mt-0.5 text-[11px] text-slate-400">{{ $cItem['transaksi_count'] }}x transaksi</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap text-slate-600">{{ $cItem['kategori'] ?: '-' }}</td>
                                <td class="whitespace-nowrap text-right font-semibold text-slate-800 tabular-nums">
                                    {{ number_format($cItem['total_qty'], 2, ',', '.') }} <span class="font-normal text-slate-500">{{ $cItem['satuan'] }}</span>
                                </td>
                                <td class="whitespace-nowrap text-right text-slate-600 tabular-nums">
                                    Rp {{ number_format($cItem['harga_satuan'], 0, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap text-right font-bold text-slate-900 tabular-nums">
                                    Rp {{ number_format($cItem['total_biaya'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-xs text-slate-500">
                                    Belum ada data pemakaian consumable pada periode {{ $recap['period_label'] }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($consumableByItem->isNotEmpty())
                        <tfoot class="border-t border-slate-200 font-bold text-slate-900">
                            <tr>
                                <td colspan="3" class="text-right uppercase tracking-wide text-slate-700">Total Pemakaian Consumable Bulanan</td>
                                <td class="whitespace-nowrap text-right tabular-nums">{{ number_format($totals['consumable_total_qty'], 2, ',', '.') }}</td>
                                <td></td>
                                <td class="whitespace-nowrap text-right text-amber-700 tabular-nums">Rp {{ number_format($totals['consumable_total_rp'], 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </section>
</div>
