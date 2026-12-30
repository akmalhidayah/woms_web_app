@php
    $logoSig = public_path('assets/branding/logos/logo-sig.png');
    $logoSt = public_path('assets/branding/logos/logo-st2.png');
    $totals = $recap['totals'];
    $consumableByItem = $recap['consumable_by_item'];
    $consumableItems = $recap['consumable_items'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Pemakaian Consumable Bengkel {{ $month === 0 ? 'Tahunan' : 'Bulanan' }} - {{ $recap['period_label'] }}</title>
    <style>
        @page { margin: 13mm 12mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; }
        .no-border td { border: none !important; padding: 0; }
        .header-box { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 10px; }
        .org-title { font-size: 12.5px; font-weight: bold; letter-spacing: 0.4px; }
        .org-sub { font-size: 9.5px; color: #334155; margin-top: 2px; }
        .doc-title { font-size: 11.5px; font-weight: bold; text-align: center; text-transform: uppercase; margin: 6px 0 2px; }
        .doc-period { font-size: 9.5px; text-align: center; color: #334155; margin-bottom: 10px; }
        .section-heading { font-size: 9.5px; font-weight: bold; margin: 10px 0 4px; text-transform: uppercase; color: #0f172a; }
        .data-table th, .data-table td { border: 1px solid #94a3b8; padding: 4px 5px; vertical-align: top; }
        .data-table th { background-color: #115e59; color: #ffffff; font-size: 8px; text-transform: uppercase; }
        .detail-head th { background-color: #0f172a; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .bold { font-weight: bold; }
        .summary-row td { background-color: #fef3c7; font-weight: bold; }
        .sig-table { margin-top: 24px; width: 100%; }
        .sig-table td { border: none; width: 33.33%; text-align: center; vertical-align: top; }
        .sig-space { height: 50px; }
    </style>
</head>
<body>
    <div class="header-box">
        <table class="no-border">
            <tr>
                <td style="width: 18%; vertical-align: middle;">
                    @if (is_file($logoSig))
                        <img src="{{ $logoSig }}" style="height: 36px;" alt="SIG">
                    @endif
                </td>
                <td style="width: 64%; text-align: center; vertical-align: middle;">
                    <div class="org-title">SECTION OF WORKSHOP — PT SEMEN TONASA</div>
                    <div class="org-sub">Department of Project Management &amp; Main Support</div>
                </td>
                <td style="width: 18%; text-align: right; vertical-align: middle;">
                    @if (is_file($logoSt))
                        <img src="{{ $logoSt }}" style="height: 42px;" alt="Semen Tonasa">
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <div class="doc-title">LAPORAN PEMAKAIAN CONSUMABLE BENGKEL {{ $month === 0 ? 'TAHUNAN' : 'BULANAN' }}</div>
    <div class="doc-period">Periode: <strong>{{ $recap['period_label'] }}</strong></div>

    <div class="section-heading">I. Rekapitulasi Pemakaian Consumable per Barang</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 14%;">UID AppSheet</th>
                <th style="width: 27%;">Nama Barang Consumable</th>
                <th style="width: 14%;">Kategori</th>
                <th style="width: 13%;" class="text-right">Total Qty</th>
                <th style="width: 13%;" class="text-right">Harga Rata-rata</th>
                <th style="width: 14%;" class="text-right">Total Biaya (Rp)</th>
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
                <td colspan="4" class="text-right">GRAND TOTAL REKAP CONSUMABLE ({{ $totals['consumable_items_count'] }} ITEM)</td>
                <td class="text-right">{{ number_format($totals['consumable_total_qty'], 2, ',', '.') }}</td>
                <td></td>
                <td class="text-right">Rp {{ number_format($totals['consumable_total_rp'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-heading">II. Rincian Transaksi Consumable Harian Bengkel</div>
    <table class="data-table detail-head">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 12%;">Tanggal</th>
                <th style="width: 26%;">Nama Barang</th>
                <th style="width: 11%;">Sumber</th>
                <th style="width: 12%;" class="text-right">Qty</th>
                <th style="width: 12%;" class="text-right">Harga Satuan</th>
                <th style="width: 13%;" class="text-right">Total (Rp)</th>
                <th style="width: 9%;">Tujuan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($consumableItems as $idx => $row)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="text-center">{{ $row->tanggal?->format('d/m/Y') }}</td>
                    <td class="bold">{{ $row->nama_barang }}</td>
                    <td class="text-center">{{ $row->sumber === 'history_consumable' ? 'AppSheet' : 'Manual' }}</td>
                    <td class="text-right">{{ number_format((float) $row->qty, 2, ',', '.') }} {{ $row->satuan }}</td>
                    <td class="text-right">Rp {{ number_format((float) $row->harga_satuan, 0, ',', '.') }}</td>
                    <td class="text-right bold">Rp {{ number_format((float) $row->total_biaya, 0, ',', '.') }}</td>
                    <td>{{ $row->tujuan_penggunaan ?: '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="text-center">Tidak ada rincian transaksi consumable harian pada periode ini.</td>
                </tr>
            @endforelse
            <tr class="summary-row">
                <td colspan="4" class="text-right">GRAND TOTAL TRANSAKSI HARIAN ({{ $totals['consumable_rows_count'] }} TRANSAKSI)</td>
                <td class="text-right">{{ number_format($totals['consumable_total_qty'], 2, ',', '.') }}</td>
                <td></td>
                <td class="text-right">Rp {{ number_format($totals['consumable_total_rp'], 0, ',', '.') }}</td>
                <td></td>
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
