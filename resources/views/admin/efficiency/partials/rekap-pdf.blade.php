@php
    $currentSumber = $sumber ?? 'all';
    $totals = $recap['totals'];
    $osDetail = $recap['os_detail'];
    $scrapByOrder = $recap['scrap_by_order'];
    $consumableByItem = $recap['consumable_by_item'];
@endphp

<div class="space-y-4">
    {{-- Filter Periode & 3 Tombol Cetak PDF --}}
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <form method="GET" action="{{ route('admin.efficiency.index') }}" class="flex flex-wrap items-end gap-2.5">
                <input type="hidden" name="tab" value="rekap-pdf">
                <div>
                    <label class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Bulan</label>
                    <select name="month" class="rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700">
                        @foreach ($monthOptions as $mNum => $mName)
                            <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mName }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Tahun</label>
                    <select name="year" class="rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700">
                        @foreach ($yearOptions as $yOpt)
                            <option value="{{ $yOpt }}" @selected($year === $yOpt)>{{ $yOpt }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Tipe Order</label>
                    <select name="tipe" class="rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700">
                        <option value="all" @selected($tipe === 'all')>Semua Tipe</option>
                        <option value="bengkel" @selected($tipe === 'bengkel')>Order Bengkel</option>
                        <option value="jasa" @selected($tipe === 'jasa')>Order Jasa</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Sumber Material</label>
                    <select name="sumber" class="rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700">
                        <option value="all" @selected($currentSumber === 'all')>Semua Pekerjaan</option>
                        <option value="material_bekas" @selected($currentSumber === 'material_bekas')>Khusus Material Bekas (Scrap)</option>
                        <option value="material_baru" @selected($currentSumber === 'material_baru')>Material Baru / Fabrikasi</option>
                    </select>
                </div>
                <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3.5 py-2 text-xs font-bold text-white hover:bg-slate-800">
                    <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                    Tampilkan Rekap
                </button>
            </form>

            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('admin.efficiency.pdf.scrap', ['year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-slate-900 px-3 py-2 text-xs font-bold text-white shadow-sm hover:bg-slate-800"
                >
                    <i data-lucide="file-text" class="h-3.5 w-3.5 text-emerald-300"></i>
                    Cetak PDF Material Bekas per Order
                </a>
                <a
                    href="{{ route('admin.efficiency.pdf.consumable', ['year' => $year, 'month' => $month]) }}"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-amber-700 px-3 py-2 text-xs font-bold text-white shadow-sm hover:bg-amber-800"
                >
                    <i data-lucide="file-text" class="h-3.5 w-3.5 text-amber-200"></i>
                    Cetak PDF Consumable Bengkel Bulanan
                </a>
                <a
                    href="{{ route('admin.efficiency.pdf.combined', ['year' => $year, 'month' => $month, 'tipe' => $tipe, 'sumber' => $currentSumber]) }}"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-teal-700 px-3 py-2 text-xs font-bold text-white shadow-sm hover:bg-teal-800"
                >
                    <i data-lucide="printer" class="h-3.5 w-3.5 text-teal-100"></i>
                    Cetak PDF Laporan Gabungan
                </a>
            </div>
        </div>
    </div>

    {{-- Ringkasan Eksekutif Periode (Selaras Sheet PIVOT Excel) --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
        <div class="rounded-xl bg-slate-900 p-4 text-white shadow-sm">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-300">Potensi Biaya Pihak Ke-3</div>
            <div class="mt-1 text-xl font-extrabold text-emerald-300">Rp {{ number_format($totals['scrap_total_rp'], 0, ',', '.') }}</div>
            <div class="mt-1 text-[11px] text-slate-300">
                Scrap Bekas: Rp {{ number_format($totals['scrap_only_rp'], 0, ',', '.') }} ({{ number_format($totals['scrap_only_kg'], 1, ',', '.') }} Kg)
            </div>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Biaya Tenaga Kerja OS</div>
            @if ($totals['os_is_configured'])
                <div class="mt-1 text-xl font-extrabold text-slate-900">Rp {{ number_format($totals['os_total_rp'], 0, ',', '.') }}</div>
                <div class="mt-1 text-[11px] text-slate-500">{{ $osDetail['jumlah_personil'] }} Personil + Lembur Rp {{ number_format($osDetail['total_lembur'], 0, ',', '.') }}</div>
            @else
                <div class="mt-1 text-base font-extrabold text-amber-700">Biaya OS belum diinput</div>
                <div class="mt-1 text-[11px] text-slate-500">Rp 0 (isi di tab Consumable &amp; Biaya OS)</div>
            @endif
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-950 shadow-sm">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-amber-800">Pemakaian Consumable Bulanan</div>
            <div class="mt-1 text-xl font-extrabold text-amber-950">Rp {{ number_format($totals['consumable_total_rp'], 0, ',', '.') }}</div>
            <div class="mt-1 text-[11px] text-amber-800">{{ $totals['consumable_items_count'] }} jenis barang ({{ $totals['consumable_rows_count'] }} transaksi)</div>
        </div>
        <div class="rounded-xl bg-teal-700 p-4 text-white shadow-sm">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-teal-100">Efisiensi Bersih (PIVOT)</div>
            <div class="mt-1 text-xl font-extrabold text-amber-200">Rp {{ number_format($totals['net_efficiency_rp'], 0, ',', '.') }}</div>
            <div class="mt-1 text-[11px] text-teal-100">Potensi &minus; (Biaya OS + Consumable)</div>
        </div>
    </div>

    {{-- Tabel 1: Rekap Material Bekas & Pekerjaan per Order --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 bg-slate-50 px-4 py-3">
            <h2 class="text-sm font-extrabold text-slate-900">A. Ringkasan Material Bekas &amp; Pekerjaan per Order — {{ $recap['period_label'] }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-900 text-[11px] font-bold uppercase text-white">
                    <tr>
                        <th class="px-3 py-2.5">No</th>
                        <th class="px-3 py-2.5">No. Order</th>
                        <th class="px-3 py-2.5">Tipe</th>
                        <th class="px-3 py-2.5">Nama Pekerjaan &amp; Unit</th>
                        <th class="px-3 py-2.5">Rincian Material &amp; Sumber</th>
                        <th class="px-3 py-2.5 text-right">Total Berat (Kg)</th>
                        <th class="px-3 py-2.5 text-right">Total Potensi / Hemat (Rp)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($scrapByOrder as $idx => $group)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5 text-slate-500">{{ $idx + 1 }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 font-bold text-slate-900">{{ $group['nomor_order'] }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                @if ($group['tipe_order'] === 'jasa')
                                    <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[10px] font-bold text-blue-700">Jasa</span>
                                @else
                                    <span class="rounded-full bg-orange-100 px-2.5 py-0.5 text-[10px] font-bold text-orange-700">Bengkel</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="font-semibold text-slate-900">{{ $group['nama_pekerjaan'] }}</div>
                                @if ($group['unit_kerja'] || $group['seksi'])
                                    <div class="text-[11px] text-slate-500">{{ collect([$group['unit_kerja'], $group['seksi']])->filter()->implode(' · ') }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-slate-700">
                                <div>{{ $group['materials_summary'] }}</div>
                                <div class="text-[10px] font-semibold text-slate-500">{{ $group['sumber_summary'] }}</div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-bold text-slate-800">{{ number_format($group['total_berat_kg'], 2, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-extrabold text-emerald-700">Rp {{ number_format($group['total_penghematan'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">Belum ada data pemakaian material pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($scrapByOrder->isNotEmpty())
                    <tfoot class="bg-slate-100 text-xs font-extrabold text-slate-900">
                        <tr>
                            <td colspan="5" class="px-3 py-2.5 text-right">TOTAL POTENSI / PENGHEMATAN MATERIAL</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right">{{ number_format($totals['scrap_total_kg'], 2, ',', '.') }} Kg</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right text-emerald-700">Rp {{ number_format($totals['scrap_total_rp'], 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- Tabel 2: Rekap Pemakaian Consumable Bulanan per Barang --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-200 bg-slate-50 px-4 py-3">
            <h2 class="text-sm font-extrabold text-slate-900">B. Ringkasan Consumable Bulanan per Barang — {{ $recap['period_label'] }}</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-teal-800 text-[11px] font-bold uppercase text-white">
                    <tr>
                        <th class="px-3 py-2.5">No</th>
                        <th class="px-3 py-2.5">UID AppSheet</th>
                        <th class="px-3 py-2.5">Nama Barang Consumable</th>
                        <th class="px-3 py-2.5">Kategori</th>
                        <th class="px-3 py-2.5 text-center">Frekuensi</th>
                        <th class="px-3 py-2.5 text-right">Total Qty</th>
                        <th class="px-3 py-2.5 text-right">Harga Rata-rata</th>
                        <th class="px-3 py-2.5 text-right">Total Biaya (Rp)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($consumableByItem as $idx => $cItem)
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-3 py-2.5 text-slate-500">{{ $idx + 1 }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 font-mono text-[11px] text-slate-600">{{ $cItem['uid_appsheet'] ?: '-' }}</td>
                            <td class="px-3 py-2.5 font-bold text-slate-900">{{ $cItem['nama_barang'] }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-slate-600">{{ $cItem['kategori'] }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-center text-slate-600">{{ $cItem['transaksi_count'] }}x</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-bold text-slate-800">{{ number_format($cItem['total_qty'], 2, ',', '.') }} {{ $cItem['satuan'] }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right text-slate-700">Rp {{ number_format($cItem['harga_satuan'], 0, ',', '.') }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-extrabold text-amber-800">Rp {{ number_format($cItem['total_biaya'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-slate-500">Belum ada data pemakaian consumable pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($consumableByItem->isNotEmpty())
                    <tfoot class="bg-amber-50 text-xs font-extrabold text-amber-950">
                        <tr>
                            <td colspan="5" class="px-3 py-2.5 text-right">TOTAL PEMAKAIAN CONSUMABLE BULANAN</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right">{{ number_format($totals['consumable_total_qty'], 2, ',', '.') }}</td>
                            <td class="px-3 py-2.5"></td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right">Rp {{ number_format($totals['consumable_total_rp'], 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
