<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>BAST - {{ $lhpp->nomor_order }}</title>
    <style>
        @page {
            margin: 6mm;
            size: A4 portrait;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 10px;
            color: #000;
            margin: 0;
            padding: 0;
        }

        .page {
            width: 100%;
        }

        .title {
            text-align: center;
            font-size: 16px;
            font-weight: 700;
            text-transform: uppercase;
            text-decoration: underline;
            margin-bottom: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        .meta-table td {
            padding: 2px 4px;
            vertical-align: top;
            font-size: 9px;
        }

        .meta-label {
            width: 220px;
            font-weight: 400;
            text-transform: uppercase;
        }

        .meta-separator {
            width: 12px;
            text-align: center;
            font-weight: 700;
        }

        .meta-value {
            font-weight: 700;
        }

        .spacer {
            height: 8px;
        }

        .value-box {
            width: 33%;
            margin-left: auto;
            border: 1px solid #222;
        }

        .value-box th,
        .value-box td {
            border: 1px solid #222;
            padding: 4px 8px;
            font-size: 9px;
        }

        .value-box th {
            text-align: center;
            font-size: 10px;
            font-weight: 700;
        }

        .value-box td {
            background: #d9d9d9;
            text-align: right;
            font-weight: 700;
            height: 22px;
        }

        .detail-table th,
        .detail-table td {
            border: 1px solid #222;
            padding: 4px 4px;
            font-size: 9px;
            vertical-align: top;
        }

        .detail-table {
            table-layout: fixed;
        }

        .detail-table th {
            background: #e9e9e9;
            font-size: 9px;
            font-weight: 700;
            text-align: center;
            line-height: 1.1;
        }

        .detail-left-title {
            text-align: left !important;
        }

        .detail-header-unit {
            font-size: 6px;
            font-weight: 400;
        }

        .detail-no {
            width: 30px;
            text-align: center;
        }

        .detail-name {
            width: 50%;
        }

        .detail-volume {
            width: 15%;
            text-align: center;
            font-size: 8px !important;
            line-height: 1.05;
        }

        .detail-price,
        .detail-total {
            width: 14%;
            text-align: center;
        }

        .row-text-right {
            text-align: right;
        }

        .subtotal-row td {
            background: #fff2cc;
            font-weight: 700;
        }

        .summary-row td {
            font-weight: 700;
            font-size: 10px;
        }

        .summary-row-gray td {
            background: #d9d9d9;
        }

        .summary-label {
            text-align: left;
        }

        .summary-value {
            text-align: right;
            width: 19%;
        }

        .qc-table {
            width: 235px;
            margin-top: 18px;
        }

        .qc-table th,
        .qc-table td {
            border: 1px solid #222;
            padding: 6px 10px;
            font-size: 9px;
            font-weight: 700;
        }

        .qc-table th {
            background: #e9e9e9;
            text-align: left;
        }

        .qc-mark {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 16px;
            font-weight: 700;
            text-align: center;
            line-height: 1;
        }

        .signature-wrapper {
            width: 100%;
            margin-top: 16px;
            table-layout: fixed;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .signature-main {
            width: 79%;
            padding: 0;
            vertical-align: top;
        }

        .signature-gap {
            width: 2%;
            padding: 0;
            border: 0;
        }

        .signature-pkm {
            width: 19%;
            padding: 0;
            vertical-align: top;
        }

        .signature-layout-row,
        .signature-main,
        .signature-gap,
        .signature-pkm,
        .signature-table,
        .signature-pkm-table {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .signature-table td,
        .signature-table th,
        .signature-pkm-table td,
        .signature-pkm-table th {
            border: 1px solid #222;
            padding: 4px 6px;
            font-size: 9px;
        }

        .signature-table,
        .signature-pkm-table {
            table-layout: fixed;
        }

        .signature-table .signed-header {
            text-align: center;
            font-size: 9px;
            font-weight: 400;
        }

        .signature-table .date-row td,
        .signature-pkm-table .date-row td {
            height: 18px;
            font-size: 8px;
        }

        .signature-role {
            text-align: center;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            height: 42px;
            line-height: 1.2;
        }

        .signature-organization {
            margin-top: 4px;
            font-size: 7px;
            line-height: 1.15;
        }

        .signature-space {
            height: 110px;
            vertical-align: middle;
            text-align: center;
        }

        .signature-name {
            font-weight: 700;
            font-size: 8px;
            text-align: center;
        }

        .signature-initial {
            display: inline-block;
            width: auto;
            max-width: 88%;
            max-height: 86px;
            height: 78px;
            margin: 0;
            object-fit: contain;
            vertical-align: middle;
        }

        .signature-fallback {
            font-size: 10px;
            font-weight: 700;
        }

        .page-break {
            page-break-before: always;
        }

        .image-page-title {
            text-align: center;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            margin-bottom: 10px;
        }

        .image-table td {
            width: 50%;
            border: 1px solid #222;
            padding: 8px;
            vertical-align: top;
        }

        .image-card-title {
            font-size: 9px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .image-preview {
            width: 100%;
            height: 300px;
            object-fit: contain;
        }

        .image-empty {
            height: 300px;
            text-align: center;
            font-size: 10px;
            color: #777;
            line-height: 300px;
        }
    </style>
</head>
<body>
@php
    $isOver250 = $lhpp->approval_threshold === 'over_250';
    $isTerminTwo = $lhpp->termin_type === 'termin_2';
    $documentNo = $lhpp->document_no ?: '-';
    $title = $isOver250
        ? 'BERITA ACARA SERAH TERIMA (BAST) PEKERJAAN'
        : 'BERITA ACARA SERAH TERIMA (BAST) REALISASI PEKERJAAN';

    $materialItems = collect($materialItems ?? []);
    $serviceItems = collect($serviceItems ?? []);

    $formatItemMoney = static function ($value): string {
        if ($value === null || trim((string) $value) === '') {
            return '';
        }

        $normalized = preg_replace('/[^0-9,.-]/', '', trim((string) $value)) ?? '0';
        if (str_contains($normalized, ',')) {
            $normalized = str_replace(',', '.', str_replace('.', '', $normalized));
        } elseif (preg_match('/^-?\d{1,3}(?:\.\d{3})+$/', $normalized) === 1) {
            $normalized = str_replace('.', '', $normalized);
        }

        return number_format((float) $normalized, 0, ',', '.');
    };
    $formatMoney = $formatItemMoney;
    $formatDate = static fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->translatedFormat('d F Y') : '';
    $currentPurchaseOrderNumber = $lhpp->order?->purchaseOrder?->purchase_order_number
        ?: $lhpp->purchaseOrder?->purchase_order_number
        ?: $lhpp->purchase_order_number;
    $dompdfRoot = rtrim(str_replace('\\', '/', base_path()), '/').'/';
    $resolveCandidatePath = static function ($relativePath): ?string {
        if (! $relativePath) {
            return null;
        }

        $originalPath = (string) $relativePath;
        $normalized = ltrim($originalPath, '/');
        $candidates = array_filter([
            is_file($originalPath) ? $originalPath : null,
            \Illuminate\Support\Facades\Storage::disk('public')->path($normalized),
            storage_path('app/public/'.$normalized),
            public_path('storage/'.$normalized),
            public_path($normalized),
        ]);

        foreach (array_unique($candidates) as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    };

    $resolveImageSource = static function ($relativePath, bool $preferLocalPath = false) use ($resolveCandidatePath, $dompdfRoot) {
        $candidate = $resolveCandidatePath($relativePath);

        if ($candidate === null) {
            return null;
        }

        $normalizedCandidate = str_replace('\\', '/', $candidate);

        if ($preferLocalPath && str_starts_with($normalizedCandidate, $dompdfRoot)) {
            return $normalizedCandidate;
        }

        $mimeType = mime_content_type($candidate) ?: 'image/png';
        $contents = @file_get_contents($candidate);

        return $contents !== false
            ? 'data:'.$mimeType.';base64,'.base64_encode($contents)
            : null;
    };

    $isWithoutWarranty = ! $isTerminTwo && (int) ($lhpp->garansi?->garansi_months ?? -1) === 0;

    $terminDisplayLabel = $isWithoutWarranty
        ? 'TOTAL DIBAYAR'
        : ($isTerminTwo
        ? 'TERMIN 2 (5% x Total Actual Biaya)'
        : 'TERMIN 1 (95% x Total Actual Biaya)');

    $terminDisplayValue = $isWithoutWarranty
        ? (float) $lhpp->total_aktual_biaya
        : ($isTerminTwo
        ? (float) $lhpp->termin_2_nilai
        : (float) $lhpp->termin_1_nilai);
    $qualityControlStatus = $lhpp->quality_control_status ?? 'pending';
    $rawImageItems = collect($lhpp->images ?? []);

    if ($isTerminTwo && $lhpp->parentLhppBast) {
        $rawImageItems = collect($lhpp->parentLhppBast->images ?? [])->concat($rawImageItems);
    }

    $imageItems = $rawImageItems
        ->map(function ($image) use ($resolveImageSource) {
            return [
                'name' => $image->file_name ?: basename((string) $image->file_path),
                'src' => $resolveImageSource($image->file_path, true),
            ];
        })
        ->unique(fn (array $image): string => (string) ($image['name'].'|'.$image['src']))
        ->values();

    $signatureImage = fn ($signature): ?string => $signature?->isSigned()
        ? \App\Support\SignatureImageStorage::imageSource($signature->signature_data)
        : null;
    $signatureName = fn ($signature): string => $signature?->signer_name_snapshot ?: '';
    $signatureTitle = fn ($signature, string $fallback): string => trim((string) ($signature?->acting_as_label ?: ($signature?->signer_position_snapshot ?: $fallback)));
    $signatureDate = static function ($signature): string {
        if (! $signature?->signed_at) {
            return 'Tanggal :';
        }

        return 'Tanggal : '.\Illuminate\Support\Carbon::parse($signature->signed_at)->format('d/m/Y');
    };
    $approvalCellFromSignature = function ($signature, string $fallbackTitle) use (
        $signatureImage,
        $signatureName,
        $signatureDate,
        $signatureTitle,
    ): array {
        return [
            'role' => $signatureTitle($signature, $fallbackTitle),
            'signature' => $signatureImage($signature),
            'name' => $signatureName($signature),
            'date' => $signatureDate($signature),
        ];
    };

    $signatureLayout = app(\App\Support\BastPdfSignatureLayoutResolver::class)->resolve($lhpp);
    $approvalCells = collect($signatureLayout['approval_cells'])
        ->map(fn (array $cell): array => $approvalCellFromSignature(
            $cell['signature'],
            $cell['fallback_title']
        ))
        ->values()
        ->all();
    $approvalColumnCount = max(count($approvalCells), 1);
    $approvalColumnWidth = 100 / $approvalColumnCount;
    $managerPkmSignature = $signatureLayout['manager_pkm_signature'];
    $managerPkmTitle = preg_replace(
        '/^manager\s+of\s+/i',
        'Manager ',
        $signatureTitle($managerPkmSignature, 'Manager PKM')
    ) ?: $signatureTitle($managerPkmSignature, 'Manager PKM');
    $managerPkmOrganization = trim((string) (
        $managerPkmSignature?->signer_unit_snapshot
        ?: $managerPkmSignature?->signer_department_snapshot
        ?: ''
    ));

    $renderSignature = static function ($value) use ($resolveImageSource) {
        if (! $value) {
            return '';
        }

        if (str_starts_with((string) $value, 'data:image')) {
            return '<img src="'.$value.'" class="signature-initial" alt="ttd">';
        }

        if (preg_match('/\.(png|jpg|jpeg|webp)$/i', (string) $value)) {
            $src = $resolveImageSource($value);

            if ($src) {
                return '<img src="'.$src.'" class="signature-initial" alt="ttd">';
            }
        }

        return '';
    };
@endphp

    <div class="page">
        <div class="title">{{ $title }}</div>

        <table class="meta-table">
            <tr>
                <td class="meta-label">TANGGAL BAST</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ $formatDate($lhpp->tanggal_bast) }}</td>
            </tr>
            <tr>
                <td class="meta-label">DOCUMENT NO</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ $documentNo }}</td>
            </tr>
            <tr>
                <td class="meta-label">NOMOR ORDER</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ $lhpp->nomor_order }}</td>
            </tr>
            <tr>
                <td class="meta-label">DESKRIPSI PEKERJAAN</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ $lhpp->deskripsi_pekerjaan }}</td>
            </tr>
            <tr>
                <td class="meta-label">TIPE PEKERJAAN</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ \App\Models\LhppBast::tipePekerjaanLabel($lhpp->tipe_pekerjaan) }}</td>
            </tr>
            <tr>
                <td class="meta-label">UNIT KERJA PEMINTA (USER)</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ $lhpp->seksi ?: $lhpp->unit_kerja }}</td>
            </tr>
            <tr>
                <td class="meta-label">PURCHASING ORDER (P.O)</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ $currentPurchaseOrderNumber }}</td>
            </tr>
            <tr>
                <td class="meta-label">TANGGAL DIMULAINYA PEKERJAAN</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ $formatDate($lhpp->tanggal_mulai_pekerjaan) }}</td>
            </tr>
            <tr>
                <td class="meta-label">TANGGAL SELESAINYA PEKERJAAN</td>
                <td class="meta-separator">:</td>
                <td class="meta-value">{{ $formatDate($lhpp->tanggal_selesai_pekerjaan) }}</td>
            </tr>
        </table>

        <div class="spacer"></div>

        <table class="value-box">
            <tr>
                <th>NILAI HPP (Rupiah)</th>
            </tr>
            <tr>
                <td>Rp {{ $formatMoney($lhpp->nilai_hpp) }}</td>
            </tr>
        </table>

        <div class="spacer"></div>

        <table class="detail-table">
            <colgroup>
                <col style="width: 4%;">
                <col style="width: 52%;">
                <col style="width: 17%;">
                <col style="width: 14%;">
                <col style="width: 13%;">
            </colgroup>
            <thead>
                <tr>
                    <th class="detail-no">NO.</th>
                    <th class="detail-left-title detail-name">A. AKTUAL PEMAKAIAN MATERIAL</th>
                    <th class="detail-volume">TOTAL DURASI/VOLUME/LUASAN PEKERJAAN<br><span class="detail-header-unit">(Jam/Kg/M2/CM3/Liter)</span></th>
                    <th class="detail-price">HARGA SATUAN<br><span class="detail-header-unit">( Rp )</span></th>
                    <th class="detail-total">JUMLAH<br><span class="detail-header-unit">( Rp )</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($materialItems as $index => $item)
                    <tr>
                        <td class="detail-no">{{ $index + 1 }}</td>
                        <td>{{ $item['name'] ?? '' }}</td>
                        <td class="row-text-right">{{ trim(($item['volume'] ?? '').' '.($item['unit'] ?? '')) }}</td>
                        <td class="row-text-right">{{ $formatItemMoney($item['unit_price_raw'] ?? $item['unit_price'] ?? null) }}</td>
                        <td class="row-text-right">{{ $formatMoney($item['amount'] ?? 0) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="detail-no">1</td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td class="row-text-right">0</td>
                    </tr>
                @endforelse
                <tr class="subtotal-row">
                    <td colspan="4">SUB TOTAL ( A )</td>
                    <td class="row-text-right">{{ $formatMoney($lhpp->subtotal_material) }}</td>
                </tr>
            </tbody>
        </table>

        <table class="detail-table">
            <colgroup>
                <col style="width: 4%;">
                <col style="width: 52%;">
                <col style="width: 17%;">
                <col style="width: 14%;">
                <col style="width: 13%;">
            </colgroup>
            <thead>
                <tr>
                    <th class="detail-no">NO.</th>
                    <th class="detail-left-title detail-name">B. AKTUAL BIAYA JASA</th>
                    <th class="detail-volume">TOTAL DURASI/VOLUME/LUASAN PEKERJAAN<br><span class="detail-header-unit">(Jam/Kg/M2/CM3/Liter)</span></th>
                    <th class="detail-price">HARGA SATUAN<br><span class="detail-header-unit">( Rp )</span></th>
                    <th class="detail-total">JUMLAH<br><span class="detail-header-unit">( Rp )</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($serviceItems as $index => $item)
                    <tr>
                        <td class="detail-no">{{ $index + 1 }}</td>
                        <td>{{ $item['name'] ?? '' }}</td>
                        <td class="row-text-right">{{ trim(($item['volume'] ?? '').' '.($item['unit'] ?? '')) }}</td>
                        <td class="row-text-right">{{ $formatItemMoney($item['unit_price_raw'] ?? $item['unit_price'] ?? null) }}</td>
                        <td class="row-text-right">{{ $formatMoney($item['amount'] ?? 0) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="detail-no">1</td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td class="row-text-right">0</td>
                    </tr>
                @endforelse
                <tr class="subtotal-row">
                    <td colspan="4">SUB TOTAL ( B )</td>
                    <td class="row-text-right">{{ $formatMoney($lhpp->subtotal_jasa) }}</td>
                </tr>
                <tr class="summary-row">
                    <td colspan="4" class="summary-label">TOTAL AKTUAL BIAYA ( A + B )</td>
                    <td class="summary-value">{{ $formatMoney($lhpp->total_aktual_biaya) }}</td>
                </tr>
                <tr class="summary-row summary-row-gray">
                    <td colspan="4" class="summary-label">{{ $terminDisplayLabel }}</td>
                    <td class="summary-value">{{ $formatMoney($terminDisplayValue) }}</td>
                </tr>
            </tbody>
        </table>

        <table class="qc-table">
            <tr>
                <th colspan="2">HASIL QUALITY CONTROL</th>
            </tr>
            <tr>
                <td>APPROVE</td>
                <td class="qc-mark">{!! $qualityControlStatus === 'approved' ? '&#10003;' : '' !!}</td>
            </tr>
            <tr>
                <td>REJECT</td>
                <td class="qc-mark">{!! $qualityControlStatus === 'rejected' ? '&#10003;' : '' !!}</td>
            </tr>
        </table>

        <table class="signature-wrapper">
            <tr class="signature-layout-row">
                <td class="signature-main">
                    <table class="signature-table">
                        <colgroup>
                            @foreach ($approvalCells as $cell)
                                <col style="width: {{ number_format($approvalColumnWidth, 4, '.', '') }}%;">
                            @endforeach
                        </colgroup>
                        <tr>
                            <td colspan="{{ count($approvalCells) }}" class="signed-header">Menyetujui,</td>
                        </tr>
                        <tr class="date-row">
                            @foreach ($approvalCells as $cell)
                                <td>{{ $cell['date'] }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach ($approvalCells as $cell)
                                <td class="signature-role">{{ $cell['role'] }}</td>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach ($approvalCells as $cell)
                                <td class="signature-space">{!! $renderSignature($cell['signature']) !!}</td>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach ($approvalCells as $cell)
                                <td class="signature-name">{{ $cell['name'] }}</td>
                            @endforeach
                        </tr>
                    </table>
                </td>

                <td class="signature-gap"></td>

                <td class="signature-pkm">
                    <table class="signature-pkm-table">
                        <tr class="date-row">
                            <td>{{ $signatureDate($managerPkmSignature) }}</td>
                        </tr>
                        <tr>
                            <td class="signature-role">
                                <div>{{ $managerPkmTitle }}</div>
                                @if ($managerPkmOrganization !== '')
                                    <div class="signature-organization">{{ $managerPkmOrganization }}</div>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="signature-space">{!! $renderSignature($signatureImage($managerPkmSignature)) !!}</td>
                        </tr>
                        <tr>
                            <td class="signature-name">{{ $signatureName($managerPkmSignature) }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    @if ($imageItems->isNotEmpty())
        <div class="page-break"></div>

        <div class="page">
            <div class="image-page-title">Gambar Pekerjaan</div>

            <table class="image-table">
                <tbody>
                    @foreach ($imageItems->chunk(2) as $chunk)
                        <tr>
                            @foreach ($chunk as $image)
                                <td>
                                    <div class="image-card-title">{{ $image['name'] }}</div>
                                    @if ($image['src'])
                                        <img src="{{ $image['src'] }}" alt="{{ $image['name'] }}" class="image-preview">
                                    @else
                                        <div class="image-empty">Gambar tidak ditemukan</div>
                                    @endif
                                </td>
                            @endforeach

                            @if ($chunk->count() === 1)
                                <td></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</body>
</html>
