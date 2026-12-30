@php
    $logoSig = public_path('assets/branding/logos/logo-sig.png');
    $logoSt = public_path('assets/branding/logos/logo-st2.png');
    $totals = $recap['totals'];
    $osDetail = $recap['os_detail'];
    $scrapByOrder = $recap['scrap_by_order'];
    $consumableByItem = $recap['consumable_by_item'];
    $activeSumber = $sumberMaterial ?? 'all';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Gabungan Efisiensi Seksi Bengkel Mesin - {{ $recap['period_label'] }}</title>
    <style>
        @page { margin: 13mm 12mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; }
        .no-border td { border: none !important; padding: 0; }
        .header-box { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 10px; }
        .org-title { font-size: 13px; font-weight: bold; letter-spacing: 0.4px; }
        .org-sub { font-size: 10px; color: #334155; margin-top: 2px; }
        .doc-title { font-size: 12px; font-weight: bold; text-align: center; text-transform: uppercase; margin: 6px 0 2px; }
        .doc-period { font-size: 9.5px; text-align: center; color: #334155; margin-bottom: 10px; }
        .kpi-box td { border: 1px solid #cbd5e1; padding: 6px 8px; width: 25%; background-color: #f8fafc; vertical-align: top; }
        .section-heading { font-size: 10px; font-weight: bold; margin: 10px 0 4px; text-transform: uppercase; color: #0f172a; }
        .data-table th, .data-table td { border: 1px solid #94a3b8; padding: 4px 6px; vertical-align: top; }
        .data-table th { background-color: #0f172a; color: #ffffff; font-size: 8px; text-transform: uppercase; }
        .cons-head th { background-color: #115e59; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .bold { font-weight: bold; }
        .summary-row td { background-color: #f1f5f9; font-weight: bold; }
        .net-row td { background-color: #d1fae5; font-weight: bold; }
        .page-break { page-break-before: always; }
        .sig-table { margin-top: 24px; width: 100%; }
        .sig-table td { border: none; width: 33.33%; text-align: center; vertical-align: top; }
        .sig-space { height: 48px; }
    </style>
</head>
<body>
    {{-- HALAMAN 1: RINGKASAN EKSEKUTIF (PIVOT) + TABEL MATERIAL PER ORDER --}}
    <div class="header-box">
        <table class="no-border">
            <tr>
                <td style="width: 18%; vertical-align: middle;">
                    @if (is_file($logoSig))
                        <img src="{{ $logoSig }}" style="height: 38px;" alt="SIG">
                    @endif
                </td>
                <td style="width: 64%; text-align: center; vertical-align: middle;">
                    <div class="org-title">SECTION OF WORKSHOP — PT SEMEN TONASA</div>
                    <div class="org-sub">Department of Project Management &amp; Main Support</div>
                </td>
                <td style="width: 18%; text-align: right; vertical-align: middle;">
                    @if (is_file($logoSt))
                        <img src="{{ $logoSt }}" style="height: 44px;" alt="Semen Tonasa">
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <div class="doc-title">REKAPITULASI EFISIENSI SEKSI BENGKEL MESIN (MATERIAL BEKAS, CONSUMABLE, &amp; BIAYA OS)</div>
    <div class="doc-period">
        Periode: <strong>{{ $recap['period_label'] }}</strong>
        @if ($tipeOrder !== 'all')
            | Filter Tipe: <strong>{{ strtoupper($tipeOrder) }}</strong>
        @endif
        @if ($activeSumber !== 'all')
            | Sumber: <strong>{{ $activeSumber === 'material_bekas' ? 'MATERIAL BEKAS (SCRAP)' : 'MATERIAL BARU / FABRIKASI' }}</strong>
        @endif
    </div>

    <table class="kpi-box" style="margin-bottom: 10px;">
        <tr>
            <td>
                <div style="font-size: 8px; color: #475569; text-transform: uppercase;">Potensi Biaya Pihak Ke-3 (A)</div>
                <div style="font-size: 10.5px; font-weight: bold; color: #0f172a;">Rp {{ number_format($totals['scrap_total_rp'], 0, ',', '.') }}</div>
                <div style="font-size: 7.8px; color: #64748b;">
                    Scrap Bekas: Rp {{ number_format($totals['scrap_only_rp'], 0, ',', '.') }} ({{ number_format($totals['scrap_only_kg'], 1, ',', '.') }} Kg)
                </div>
            </td>
            <td>
                <div style="font-size: 8px; color: #475569; text-transform: uppercase;">Biaya Tenaga Kerja OS (B)</div>
                <div style="font-size: 10.5px; font-weight: bold; color: #334155;">Rp {{ number_format($totals['os_total_rp'], 0, ',', '.') }}</div>
                <div style="font-size: 7.8px; color: #64748b;">
                    @if ($totals['os_is_configured'])
                        @if ($month === 0)
                            {{ $osDetail['months_count'] ?? 0 }} Bulan + Lembur Rp {{ number_format($osDetail['total_lembur'], 0, ',', '.') }}
                        @else
                            {{ $osDetail['jumlah_personil'] }} Personil + Lembur Rp {{ number_format($osDetail['total_lembur'], 0, ',', '.') }}
                        @endif
                    @else
                        Biaya OS belum diinput
                    @endif
                </div>
            </td>
            <td>
                <div style="font-size: 8px; color: #475569; text-transform: uppercase;">Consumable {{ $month === 0 ? 'Tahunan' : 'Bulanan' }} (C)</div>
                <div style="font-size: 10.5px; font-weight: bold; color: #b45309;">Rp {{ number_format($totals['consumable_total_rp'], 0, ',', '.') }}</div>
                <div style="font-size: 7.8px; color: #64748b;">{{ $totals['consumable_items_count'] }} Barang ({{ $totals['consumable_rows_count'] }} Transaksi)</div>
            </td>
            <td>
                <div style="font-size: 8px; color: #475569; text-transform: uppercase;">Efisiensi Bersih (A - (B + C))</div>
                <div style="font-size: 10.5px; font-weight: bold; color: #047857;">Rp {{ number_format($totals['net_efficiency_rp'], 0, ',', '.') }}</div>
                <div style="font-size: 7.8px; color: #64748b;">Bengkel: Rp {{ number_format($totals['scrap_bengkel_rp'], 0, ',', '.') }} | Jasa: Rp {{ number_format($totals['scrap_jasa_rp'], 0, ',', '.') }}</div>
            </td>
        </tr>
    </table>

    <div class="section-heading">A. Rekapitulasi Pemakaian Material Bekas &amp; Pekerjaan per Order</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;">No</th>
                <th style="width: 12%;">No. Order</th>
                <th style="width: 8%;">Tipe</th>
                <th style="width: 26%;">Nama Pekerjaan &amp; Unit</th>
                <th style="width: 28%;">Rincian Material &amp; Sumber</th>
                <th style="width: 10%;" class="text-right">Berat (Kg)</th>
                <th style="width: 12%;" class="text-right">Potensi / Hemat (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($scrapByOrder as $idx => $group)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $group['nomor_order'] }}</td>
                    <td class="text-center">{{ strtoupper($group['tipe_label']) }}</td>
                    <td>
                        <span class="bold">{{ $group['nama_pekerjaan'] }}</span>
                        @if ($group['unit_kerja'] || $group['seksi'])
                            <br><span style="font-size: 8px; color: #475569;">{{ collect([$group['unit_kerja'], $group['seksi']])->filter()->implode(' / ') }}</span>
                        @endif
                    </td>
                    <td>
                        {{ $group['materials_summary'] }}
                        <br><span style="font-size: 7.8px; color: #475569;">{{ $group['sumber_summary'] }}</span>
                    </td>
                    <td class="text-right bold">{{ number_format($group['total_berat_kg'], 2, ',', '.') }}</td>
                    <td class="text-right bold">Rp {{ number_format($group['total_penghematan'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center">Tidak ada data pemakaian material pada periode ini.</td>
                </tr>
            @endforelse
            <tr class="summary-row">
                <td colspan="5" class="text-right">TOTAL POTENSI BIAYA PIHAK KE-3 (A)</td>
                <td class="text-right">{{ number_format($totals['scrap_total_kg'], 2, ',', '.') }} Kg</td>
                <td class="text-right">Rp {{ number_format($totals['scrap_total_rp'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    {{-- HALAMAN 2: RINCIAN BIAYA OS & REKAP CONSUMABLE BULANAN + TANDA TANGAN --}}
    <div class="page-break"></div>

    <div class="header-box">
        <table class="no-border">
            <tr>
                <td style="width: 18%; vertical-align: middle;">
                    @if (is_file($logoSig))
                        <img src="{{ $logoSig }}" style="height: 38px;" alt="SIG">
                    @endif
                </td>
                <td style="width: 64%; text-align: center; vertical-align: middle;">
                    <div class="org-title">SECTION OF WORKSHOP — PT SEMEN TONASA</div>
                    <div class="org-sub">Department of Project Management &amp; Main Support</div>
                </td>
                <td style="width: 18%; text-align: right; vertical-align: middle;">
                    @if (is_file($logoSt))
                        <img src="{{ $logoSt }}" style="height: 44px;" alt="Semen Tonasa">
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <div class="section-heading">B. Rincian Biaya Tenaga Kerja Outsourcing (OS) — {{ $recap['period_label'] }}</div>
    <table class="data-table" style="margin-bottom: 10px;">
        <thead>
            <tr>
                <th style="width: 18%;">Jumlah Personil</th>
                <th style="width: 20%;" class="text-right">Gaji Pokok / Personil</th>
                <th style="width: 20%;" class="text-right">Total Gaji Pokok</th>
                <th style="width: 20%;" class="text-right">Lembur (Fabrikasi + Refurbish)</th>
                <th style="width: 22%;" class="text-right">Total Biaya OS (B)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center bold">{{ $osDetail['jumlah_personil'] }} Orang</td>
                <td class="text-right">Rp {{ number_format($osDetail['gaji_pokok_per_personil'], 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($osDetail['total_gaji_pokok'], 0, ',', '.') }}</td>
                <td class="text-right">Rp {{ number_format($osDetail['total_lembur'], 0, ',', '.') }}</td>
                <td class="text-right bold">Rp {{ number_format($totals['os_total_rp'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-heading">C. Rekapitulasi Pemakaian Consumable Bengkel {{ $month === 0 ? 'Tahunan' : 'Bulanan' }} — {{ $recap['period_label'] }}</div>
    <table class="data-table cons-head">
        <thead>
            <tr>
                <th style="width: 4%;">No</th>
                <th style="width: 14%;">UID AppSheet</th>
                <th style="width: 30%;">Nama Barang Consumable</th>
                <th style="width: 16%;">Kategori</th>
                <th style="width: 12%;" class="text-right">Total Qty</th>
                <th style="width: 12%;" class="text-right">Harga Rata-rata</th>
                <th style="width: 12%;" class="text-right">Total Biaya (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($consumableByItem as $idx => $cItem)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $cItem['uid_appsheet'] ?: '-' }}</td>
                    <td class="bold">{{ $cItem['nama_barang'] }}</td>
                    <td>{{ $cItem['kategori'] }}</td>
                    <td class="text-right bold">{{ number_format($cItem['total_qty'], 2, ',', '.') }} {{ $cItem['satuan'] }}</td>
                    <td class="text-right">Rp {{ number_format($cItem['harga_satuan'], 0, ',', '.') }}</td>
                    <td class="text-right bold">Rp {{ number_format($cItem['total_biaya'], 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center">Tidak ada data pemakaian consumable pada periode ini.</td>
                </tr>
            @endforelse
            <tr class="summary-row">
                <td colspan="4" class="text-right">TOTAL BIAYA CONSUMABLE BENGKEL (C)</td>
                <td class="text-right">{{ number_format($totals['consumable_total_qty'], 2, ',', '.') }}</td>
                <td></td>
                <td class="text-right">Rp {{ number_format($totals['consumable_total_rp'], 0, ',', '.') }}</td>
            </tr>
            <tr class="summary-row">
                <td colspan="6" class="text-right">TOTAL PENGURANG OPERASIONAL (B + C)</td>
                <td class="text-right">Rp {{ number_format($totals['total_deductions_rp'], 0, ',', '.') }}</td>
            </tr>
            <tr class="net-row">
                <td colspan="6" class="text-right">EFISIENSI BERSIH {{ $month === 0 ? 'TAHUN BERJALAN' : 'BULAN BERJALAN' }} (A - (B + C))</td>
                <td class="text-right">Rp {{ number_format($totals['net_efficiency_rp'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <table class="sig-table">
        <tr>
            <td>
                <div>Dibuat Oleh,</div>
                <div>Admin Section of Workshop</div>
                <div class="sig-space"></div>
                <div class="bold" style="text-decoration: underline;">{{ $printedBy }}</div>
            </td>
            <td>
                <div>Diperiksa Oleh,</div>
                <div>Koordinator Bengkel Mesin</div>
                <div class="sig-space"></div>
                <div class="bold" style="text-decoration: underline;">( ........................................ )</div>
            </td>
            <td>
                <div>Pangkep, {{ now()->format('d/m/Y') }}</div>
                <div>Mengetahui, Section of Workshop</div>
                <div class="sig-space"></div>
                <div class="bold" style="text-decoration: underline;">{{ $workshopManagerName }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
