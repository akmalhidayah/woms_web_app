@php
    $logoSig = public_path('assets/branding/logos/logo-sig.png');
    $logoSt = public_path('assets/branding/logos/logo-st2.png');
    $totals = $recap['totals'];
    $scrapByOrder = $recap['scrap_by_order'];
    $activeSumber = $sumberMaterial ?? 'all';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Pemakaian Material Bekas per Order - {{ $recap['period_label'] }}</title>
    <style>
        @page { margin: 13mm 12mm; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.5px; color: #0f172a; }
        table { width: 100%; border-collapse: collapse; }
        .no-border td { border: none !important; padding: 0; }
        .header-box { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 10px; }
        .org-title { font-size: 13px; font-weight: bold; letter-spacing: 0.4px; }
        .org-sub { font-size: 10px; color: #334155; margin-top: 2px; }
        .doc-title { font-size: 12px; font-weight: bold; text-align: center; text-transform: uppercase; margin: 6px 0 2px; }
        .doc-period { font-size: 10px; text-align: center; color: #334155; margin-bottom: 10px; }
        .summary-cards { margin-bottom: 10px; }
        .summary-cards td { border: 1px solid #cbd5e1; padding: 6px 8px; width: 25%; background-color: #f8fafc; vertical-align: top; }
        .data-table th, .data-table td { border: 1px solid #94a3b8; padding: 5px 6px; vertical-align: top; }
        .data-table th { background-color: #0f172a; color: #ffffff; font-size: 8.5px; text-transform: uppercase; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .bold { font-weight: bold; }
        .summary-row td { background-color: #f1f5f9; font-weight: bold; }
        .grand-row td { background-color: #e2e8f0; font-weight: bold; }
        .badge-bengkel { color: #c2410c; font-weight: bold; }
        .badge-jasa { color: #1d4ed8; font-weight: bold; }
        .sig-table { margin-top: 24px; width: 100%; }
        .sig-table td { border: none; width: 33.33%; text-align: center; vertical-align: top; padding-top: 4px; }
        .sig-space { height: 50px; }
    </style>
</head>
<body>
    <div class="header-box">
        <table class="no-border">
            <tr>
                <td style="width: 18%; vertical-align: middle;">
                    @if (is_file($logoSig))
                        <img src="{{ $logoSig }}" style="height: 40px;" alt="SIG">
                    @endif
                </td>
                <td style="width: 64%; text-align: center; vertical-align: middle;">
                    <div class="org-title">SECTION OF WORKSHOP — PT SEMEN TONASA</div>
                    <div class="org-sub">Department of Project Management &amp; Main Support</div>
                </td>
                <td style="width: 18%; text-align: right; vertical-align: middle;">
                    @if (is_file($logoSt))
                        <img src="{{ $logoSt }}" style="height: 46px;" alt="Semen Tonasa">
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <div class="doc-title">LAPORAN REKAPITULASI PEMAKAIAN MATERIAL BEKAS &amp; PEKERJAAN BENGKEL PER ORDER</div>
    <div class="doc-period">
        Periode: <strong>{{ $recap['period_label'] }}</strong>
        @if ($tipeOrder !== 'all')
            | Filter Tipe: <strong>{{ strtoupper($tipeOrder) }}</strong>
        @endif
        @if ($activeSumber !== 'all')
            | Sumber: <strong>{{ $activeSumber === 'material_bekas' ? 'MATERIAL BEKAS (SCRAP)' : 'MATERIAL BARU / FABRIKASI' }}</strong>
        @endif
    </div>

    <table class="summary-cards">
        <tr>
            <td>
                <div style="font-size: 8px; color: #475569; text-transform: uppercase;">Order Pekerjaan Bengkel</div>
                <div style="font-size: 11px; font-weight: bold; color: #c2410c;">{{ number_format($totals['scrap_bengkel_kg'], 2, ',', '.') }} Kg</div>
                <div style="font-size: 8.5px; color: #0f172a;">Potensi: <strong>Rp {{ number_format($totals['scrap_bengkel_rp'], 0, ',', '.') }}</strong></div>
            </td>
            <td>
                <div style="font-size: 8px; color: #475569; text-transform: uppercase;">Order Pekerjaan Jasa</div>
                <div style="font-size: 11px; font-weight: bold; color: #1d4ed8;">{{ number_format($totals['scrap_jasa_kg'], 2, ',', '.') }} Kg</div>
                <div style="font-size: 8.5px; color: #0f172a;">Hemat: <strong>Rp {{ number_format($totals['scrap_jasa_rp'], 0, ',', '.') }}</strong></div>
            </td>
            <td>
                <div style="font-size: 8px; color: #475569; text-transform: uppercase;">Porsi Material Bekas (Scrap)</div>
                <div style="font-size: 11px; font-weight: bold; color: #047857;">{{ number_format($totals['scrap_only_kg'], 2, ',', '.') }} Kg</div>
                <div style="font-size: 8.5px; color: #047857;">Hemat Scrap: <strong>Rp {{ number_format($totals['scrap_only_rp'], 0, ',', '.') }}</strong></div>
            </td>
            <td>
                <div style="font-size: 8px; color: #475569; text-transform: uppercase;">Grand Total Periode</div>
                <div style="font-size: 11px; font-weight: bold; color: #0f172a;">{{ number_format($totals['scrap_total_kg'], 2, ',', '.') }} Kg ({{ $totals['scrap_orders_count'] }} Order)</div>
                <div style="font-size: 8.5px; color: #047857;">Total: <strong>Rp {{ number_format($totals['scrap_total_rp'], 0, ',', '.') }}</strong></div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;">No</th>
                <th style="width: 11%;">No. Order</th>
                <th style="width: 8%;">Tipe</th>
                <th style="width: 24%;">Nama Pekerjaan &amp; Unit Peminta</th>
                <th style="width: 29%;">Rincian Material &amp; Sumber</th>
                <th style="width: 11%;" class="text-right">Total Berat (Kg)</th>
                <th style="width: 13%;" class="text-right">Potensi / Hemat (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($scrapByOrder as $idx => $group)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="bold">{{ $group['nomor_order'] }}</td>
                    <td class="text-center {{ $group['tipe_order'] === 'jasa' ? 'badge-jasa' : 'badge-bengkel' }}">
                        {{ strtoupper($group['tipe_label']) }}
                    </td>
                    <td>
                        <div class="bold">{{ $group['nama_pekerjaan'] }}</div>
                        @if ($group['unit_kerja'] || $group['seksi'])
                            <div style="font-size: 8.5px; color: #475569;">{{ collect([$group['unit_kerja'], $group['seksi']])->filter()->implode(' / ') }}</div>
                        @endif
                    </td>
                    <td>
                        <div>{{ $group['materials_summary'] }}</div>
                        <div style="font-size: 8px; color: #475569;">Sumber: {{ $group['sumber_summary'] }}</div>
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
                <td colspan="5" class="text-right">Sub-Total Order Bengkel</td>
                <td class="text-right">{{ number_format($totals['scrap_bengkel_kg'], 2, ',', '.') }} Kg</td>
                <td class="text-right">Rp {{ number_format($totals['scrap_bengkel_rp'], 0, ',', '.') }}</td>
            </tr>
            <tr class="summary-row">
                <td colspan="5" class="text-right">Sub-Total Order Jasa</td>
                <td class="text-right">{{ number_format($totals['scrap_jasa_kg'], 2, ',', '.') }} Kg</td>
                <td class="text-right">Rp {{ number_format($totals['scrap_jasa_rp'], 0, ',', '.') }}</td>
            </tr>
            <tr class="grand-row">
                <td colspan="5" class="text-right">GRAND TOTAL POTENSI / PENGHEMATAN MATERIAL</td>
                <td class="text-right">{{ number_format($totals['scrap_total_kg'], 2, ',', '.') }} Kg</td>
                <td class="text-right">Rp {{ number_format($totals['scrap_total_rp'], 0, ',', '.') }}</td>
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
