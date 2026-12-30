<?php

namespace App\Services\WorkshopEfficiency;

use App\Models\ScrapMaterialUsage;
use RuntimeException;
use ZipArchive;

class WorkshopEfficiencyExcelExporter
{
    private const STYLE_DEFAULT = 0;

    private const STYLE_TITLE = 1;

    private const STYLE_SUBTITLE = 2;

    private const STYLE_HEADER = 3;

    private const STYLE_TEXT = 4;

    private const STYLE_INT = 5;

    private const STYLE_DEC2 = 6;

    private const STYLE_CURRENCY = 7;

    private const STYLE_TOTAL_TEXT = 8;

    private const STYLE_TOTAL_DEC2 = 9;

    private const STYLE_TOTAL_CURRENCY = 10;

    private const STYLE_HIGHLIGHT_TEXT = 11;

    private const STYLE_HIGHLIGHT_CURRENCY = 12;

    /**
     * Hasilkan biner file .xlsx (OOXML murni dengan PHP ZipArchive, tanpa dependency tambahan)
     * berisi 3 sheet: Ringkasan Efisiensi, Material Bekas, dan Consumable & Biaya OS.
     *
     * @param  array<string, mixed>  $recap
     */
    public function buildBinary(
        array $recap,
        int $year,
        int $month,
        string $tipeOrder = 'all',
        string $sumberMaterial = 'all',
    ): string {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia untuk export Excel (.xlsx).');
        }

        $sheet1Xml = $this->buildSummarySheetXml($recap, $year, $month, $tipeOrder, $sumberMaterial);
        $sheet2Xml = $this->buildScrapSheetXml($recap);
        $sheet3Xml = $this->buildConsumableAndOsSheetXml($recap);

        $tmpPath = tempnam(sys_get_temp_dir(), 'woms_eff_xlsx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk export Excel (.xlsx).');
        }

        $zip = new ZipArchive;
        try {
            $opened = $zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            if ($opened !== true) {
                throw new RuntimeException('Gagal membuka arsip ZIP untuk export Excel (.xlsx).');
            }

            $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
            $zip->addFromString('_rels/.rels', $this->rootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->workbookXml());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
            $zip->addFromString('xl/styles.xml', $this->stylesXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
            $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
            $zip->addFromString('xl/worksheets/sheet3.xml', $sheet3Xml);

            if (! $zip->close()) {
                throw new RuntimeException('Gagal menyelesaikan penulisan arsip Excel (.xlsx).');
            }

            $binary = file_get_contents($tmpPath);
            if ($binary === false) {
                throw new RuntimeException('Gagal membaca hasil export Excel (.xlsx).');
            }

            return $binary;
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $recap
     */
    private function buildSummarySheetXml(
        array $recap,
        int $year,
        int $month,
        string $tipeOrder,
        string $sumberMaterial,
    ): string {
        $totals = $recap['totals'] ?? [];
        $osDetail = $recap['os_detail'] ?? [];
        $periodLabel = (string) ($recap['period_label'] ?? WorkshopEfficiencyAnalyticsService::periodLabel($year, $month));

        $tipeLabel = match ($tipeOrder) {
            ScrapMaterialUsage::TIPE_BENGKEL => 'Order Bengkel',
            ScrapMaterialUsage::TIPE_JASA => 'Order Jasa',
            default => 'Semua Tipe',
        };
        $sumberLabel = match ($sumberMaterial) {
            ScrapMaterialUsage::SUMBER_MATERIAL_BEKAS => 'Material Bekas (Scrap)',
            ScrapMaterialUsage::SUMBER_MATERIAL_BARU => 'Material Baru / Fabrikasi',
            default => 'Semua Sumber',
        };

        $potentialTotal = (float) ($totals['scrap_total_rp'] ?? 0);
        $netEfficiency = (float) ($totals['net_efficiency_rp'] ?? 0);
        $efficiencyRatio = $potentialTotal > 0 ? round(($netEfficiency / $potentialTotal) * 100, 1) : 0.0;

        $rows = [
            [['v' => 'LAPORAN EFISIENSI & MATERIAL BEKAS — SECTION OF WORKSHOP PT SEMEN TONASA', 't' => 's', 's' => self::STYLE_TITLE]],
            [['v' => 'Periode: '.$periodLabel.' | Filter Tipe: '.$tipeLabel.' | Sumber: '.$sumberLabel, 't' => 's', 's' => self::STYLE_SUBTITLE]],
            [],
            [
                ['v' => 'Komponen KPI Efisiensi', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Nilai (Rp)', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Volume / Keterangan', 't' => 's', 's' => self::STYLE_HEADER],
            ],
            [
                ['v' => 'Potensi Biaya Pihak Ke-3 (A)', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => $potentialTotal, 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => sprintf('%s Kg (%d Order · %d Baris Item)', number_format((float) ($totals['scrap_total_kg'] ?? 0), 2, ',', '.'), (int) ($totals['scrap_orders_count'] ?? 0), (int) ($totals['scrap_rows_count'] ?? 0)), 't' => 's', 's' => self::STYLE_TEXT],
            ],
            [
                ['v' => '  - Order Pekerjaan Bengkel', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (float) ($totals['scrap_bengkel_rp'] ?? 0), 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => number_format((float) ($totals['scrap_bengkel_kg'] ?? 0), 2, ',', '.').' Kg', 't' => 's', 's' => self::STYLE_TEXT],
            ],
            [
                ['v' => '  - Order Pekerjaan Jasa', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (float) ($totals['scrap_jasa_rp'] ?? 0), 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => number_format((float) ($totals['scrap_jasa_kg'] ?? 0), 2, ',', '.').' Kg', 't' => 's', 's' => self::STYLE_TEXT],
            ],
            [
                ['v' => '  - Porsi Khusus Material Bekas (Scrap)', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (float) ($totals['scrap_only_rp'] ?? 0), 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => number_format((float) ($totals['scrap_only_kg'] ?? 0), 2, ',', '.').' Kg', 't' => 's', 's' => self::STYLE_TEXT],
            ],
            [
                ['v' => '  - Porsi Material Baru / Fabrikasi', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (float) ($totals['new_material_rp'] ?? 0), 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => number_format((float) ($totals['new_material_kg'] ?? 0), 2, ',', '.').' Kg', 't' => 's', 's' => self::STYLE_TEXT],
            ],
            [
                ['v' => 'Biaya Tenaga Kerja OS (B)', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (float) ($totals['os_total_rp'] ?? 0), 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => ! empty($totals['os_is_configured'])
                    ? sprintf('%d Personil · Gaji Pokok Rp %s · Lembur Rp %s%s', (int) ($osDetail['jumlah_personil'] ?? 0), number_format((float) ($osDetail['total_gaji_pokok'] ?? 0), 0, ',', '.'), number_format((float) ($osDetail['total_lembur'] ?? 0), 0, ',', '.'), $month === 0 ? ' ('.((int) ($osDetail['months_count'] ?? 0)).' bulan)' : '')
                    : 'Biaya OS belum diinput', 't' => 's', 's' => self::STYLE_TEXT],
            ],
            [
                ['v' => 'Pemakaian Consumable Bengkel (C)', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (float) ($totals['consumable_total_rp'] ?? 0), 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => sprintf('%d Barang · %d Transaksi (Total Qty: %s)', (int) ($totals['consumable_items_count'] ?? 0), (int) ($totals['consumable_rows_count'] ?? 0), number_format((float) ($totals['consumable_total_qty'] ?? 0), 2, ',', '.')), 't' => 's', 's' => self::STYLE_TEXT],
            ],
            [
                ['v' => 'Total Pengurang Operasional (B + C)', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
                ['v' => (float) ($totals['total_deductions_rp'] ?? 0), 't' => 'n', 's' => self::STYLE_TOTAL_CURRENCY],
                ['v' => 'Biaya Tenaga Kerja OS + Consumable Bengkel', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ],
            [
                ['v' => 'EFISIENSI BERSIH (A - (B + C))', 't' => 's', 's' => self::STYLE_HIGHLIGHT_TEXT],
                ['v' => $netEfficiency, 't' => 'n', 's' => self::STYLE_HIGHLIGHT_CURRENCY],
                ['v' => $potentialTotal > 0 ? sprintf('Rasio Efisiensi: %s%% dari Potensi Pihak Ke-3', number_format($efficiencyRatio, 1, ',', '.')) : '-', 't' => 's', 's' => self::STYLE_HIGHLIGHT_TEXT],
            ],
        ];

        return $this->renderWorksheetXml($rows, [42, 24, 54]);
    }

    /**
     * @param  array<string, mixed>  $recap
     */
    private function buildScrapSheetXml(array $recap): string
    {
        $scrapItems = $recap['scrap_items'] ?? collect();
        $totals = $recap['totals'] ?? [];
        $periodLabel = (string) ($recap['period_label'] ?? '');

        $rows = [
            [['v' => 'DAFTAR PEMAKAIAN MATERIAL BEKAS & PEKERJAAN BENGKEL — '.$periodLabel, 't' => 's', 's' => self::STYLE_TITLE]],
            [],
            [
                ['v' => 'No', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Tanggal', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'No. Order', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Tipe', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Sumber', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Nama Pekerjaan', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Unit Kerja / Seksi', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Material', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Berat (Kg)', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Harga Satuan Efektif (Rp)', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Total Potensi (Rp)', 't' => 's', 's' => self::STYLE_HEADER],
            ],
        ];

        $index = 1;
        foreach ($scrapItems as $item) {
            /** @var ScrapMaterialUsage $item */
            $unitSection = collect([$item->unit_kerja, $item->seksi])->filter()->unique()->implode(' / ') ?: '-';
            $rows[] = [
                ['v' => $index++, 't' => 'n', 's' => self::STYLE_INT],
                ['v' => $item->tanggal?->format('d/m/Y') ?? '-', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => $item->nomor_order ?: 'NON-ORDER', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => $item->tipeLabel(), 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => $item->isScrapMaterial() ? 'Material Bekas (Scrap)' : 'Material Baru / Fabrikasi', 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (string) $item->nama_pekerjaan, 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => $unitSection, 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (string) $item->nama_material_bekas, 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => round((float) $item->berat_kg, 3), 't' => 'n', 's' => self::STYLE_DEC2],
                ['v' => round((float) $item->snapshot_harga_satuan_efektif, 2), 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => round((float) $item->total_penghematan, 2), 't' => 'n', 's' => self::STYLE_CURRENCY],
            ];
        }

        $rows[] = [
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => 'GRAND TOTAL', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => round((float) ($totals['scrap_total_kg'] ?? 0), 3), 't' => 'n', 's' => self::STYLE_TOTAL_DEC2],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => round((float) ($totals['scrap_total_rp'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_TOTAL_CURRENCY],
        ];

        return $this->renderWorksheetXml($rows, [6, 13, 16, 12, 24, 34, 28, 30, 14, 22, 22]);
    }

    /**
     * @param  array<string, mixed>  $recap
     */
    private function buildConsumableAndOsSheetXml(array $recap): string
    {
        $consumableByItem = $recap['consumable_by_item'] ?? collect();
        $totals = $recap['totals'] ?? [];
        $osDetail = $recap['os_detail'] ?? [];
        $periodLabel = (string) ($recap['period_label'] ?? '');

        $rows = [
            [['v' => 'REKAP PEMAKAIAN CONSUMABLE BENGKEL & BIAYA TENAGA KERJA OS — '.$periodLabel, 't' => 's', 's' => self::STYLE_TITLE]],
            [],
            [['v' => 'A. REKAP PEMAKAIAN CONSUMABLE PER BARANG', 't' => 's', 's' => self::STYLE_SUBTITLE]],
            [
                ['v' => 'No', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Nama Barang', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Kategori', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Satuan', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Jumlah Transaksi', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Total Qty', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Harga Satuan (Rp)', 't' => 's', 's' => self::STYLE_HEADER],
                ['v' => 'Total Biaya (Rp)', 't' => 's', 's' => self::STYLE_HEADER],
            ],
        ];

        $index = 1;
        foreach ($consumableByItem as $item) {
            $rows[] = [
                ['v' => $index++, 't' => 'n', 's' => self::STYLE_INT],
                ['v' => (string) ($item['nama_barang'] ?? '-'), 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (string) ($item['kategori'] ?? '-'), 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (string) ($item['satuan'] ?? 'Pcs'), 't' => 's', 's' => self::STYLE_TEXT],
                ['v' => (int) ($item['transaksi_count'] ?? 0), 't' => 'n', 's' => self::STYLE_INT],
                ['v' => round((float) ($item['total_qty'] ?? 0), 3), 't' => 'n', 's' => self::STYLE_DEC2],
                ['v' => round((float) ($item['harga_satuan'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_CURRENCY],
                ['v' => round((float) ($item['total_biaya'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_CURRENCY],
            ];
        }

        $rows[] = [
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => 'TOTAL PEMAKAIAN CONSUMABLE', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => (int) ($totals['consumable_rows_count'] ?? 0), 't' => 'n', 's' => self::STYLE_INT],
            ['v' => round((float) ($totals['consumable_total_qty'] ?? 0), 3), 't' => 'n', 's' => self::STYLE_TOTAL_DEC2],
            ['v' => '', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => round((float) ($totals['consumable_total_rp'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_TOTAL_CURRENCY],
        ];

        $rows[] = [];
        $rows[] = [['v' => 'B. RINGKASAN BIAYA TENAGA KERJA OUTSOURCING (OS)', 't' => 's', 's' => self::STYLE_SUBTITLE]];
        $rows[] = [
            ['v' => 'Komponen Biaya OS', 't' => 's', 's' => self::STYLE_HEADER],
            ['v' => 'Nilai', 't' => 's', 's' => self::STYLE_HEADER],
            ['v' => 'Keterangan', 't' => 's', 's' => self::STYLE_HEADER],
        ];
        $rows[] = [
            ['v' => 'Jumlah Personil OS', 't' => 's', 's' => self::STYLE_TEXT],
            ['v' => (int) ($osDetail['jumlah_personil'] ?? 0), 't' => 'n', 's' => self::STYLE_INT],
            ['v' => ! empty($recap['is_yearly']) ? sprintf('Akumulasi %d bulan terinput', (int) ($osDetail['months_count'] ?? 0)) : 'Orang', 't' => 's', 's' => self::STYLE_TEXT],
        ];
        $rows[] = [
            ['v' => 'Gaji Pokok / Personil', 't' => 's', 's' => self::STYLE_TEXT],
            ['v' => round((float) ($osDetail['gaji_pokok_per_personil'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_CURRENCY],
            ['v' => 'Per personil per bulan', 't' => 's', 's' => self::STYLE_TEXT],
        ];
        $rows[] = [
            ['v' => 'Total Gaji Pokok OS', 't' => 's', 's' => self::STYLE_TEXT],
            ['v' => round((float) ($osDetail['total_gaji_pokok'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_CURRENCY],
            ['v' => (string) ($osDetail['catatan'] ?? '-'), 't' => 's', 's' => self::STYLE_TEXT],
        ];
        $rows[] = [
            ['v' => 'Lembur Fabrikasi', 't' => 's', 's' => self::STYLE_TEXT],
            ['v' => round((float) ($osDetail['lembur_fabrikasi'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_CURRENCY],
            ['v' => 'Regu Fabrikasi', 't' => 's', 's' => self::STYLE_TEXT],
        ];
        $rows[] = [
            ['v' => 'Lembur Refurbish', 't' => 's', 's' => self::STYLE_TEXT],
            ['v' => round((float) ($osDetail['lembur_refurbish'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_CURRENCY],
            ['v' => 'Regu Refurbish', 't' => 's', 's' => self::STYLE_TEXT],
        ];
        $rows[] = [
            ['v' => 'TOTAL BIAYA TENAGA KERJA OS', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
            ['v' => round((float) ($totals['os_total_rp'] ?? 0), 2), 't' => 'n', 's' => self::STYLE_TOTAL_CURRENCY],
            ['v' => ! empty($totals['os_is_configured']) ? 'Tersimpan' : 'Biaya OS belum diinput', 't' => 's', 's' => self::STYLE_TOTAL_TEXT],
        ];

        return $this->renderWorksheetXml($rows, [6, 34, 22, 12, 16, 14, 20, 22]);
    }

    /**
     * @param  list<list<array{v: int|float|string, t: 's'|'n', s?: int}>>  $rows
     * @param  list<int|float>  $colWidths
     */
    private function renderWorksheetXml(array $rows, array $colWidths): string
    {
        $colsXml = '<cols>';
        foreach ($colWidths as $idx => $width) {
            $colNum = $idx + 1;
            $colsXml .= sprintf('<col min="%d" max="%d" width="%s" customWidth="1"/>', $colNum, $colNum, $width);
        }
        $colsXml .= '</cols>';

        $sheetDataXml = '<sheetData>';
        foreach ($rows as $rowIndex => $cells) {
            $r = $rowIndex + 1;
            if ($cells === []) {
                $sheetDataXml .= sprintf('<row r="%d"/>', $r);

                continue;
            }

            $sheetDataXml .= sprintf('<row r="%d">', $r);
            foreach ($cells as $colIndex => $cell) {
                $ref = $this->columnLetter($colIndex + 1).$r;
                $style = (int) ($cell['s'] ?? self::STYLE_DEFAULT);
                $type = $cell['t'];
                $val = $cell['v'];

                if ($type === 'n') {
                    $numStr = rtrim(rtrim(sprintf('%.4F', (float) $val), '0'), '.');
                    if ($numStr === '' || $numStr === '-0') {
                        $numStr = '0';
                    }
                    $sheetDataXml .= sprintf('<c r="%s" s="%d"><v>%s</v></c>', $ref, $style, $numStr);
                } else {
                    $escaped = $this->escapeXmlString((string) $val);
                    $sheetDataXml .= sprintf(
                        '<c r="%s" s="%d" t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>',
                        $ref,
                        $style,
                        $escaped,
                    );
                }
            }
            $sheetDataXml .= '</row>';
        }
        $sheetDataXml .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .$sheetDataXml
            .'</worksheet>';
    }

    private function columnLetter(int $colNum): string
    {
        $letter = '';
        while ($colNum > 0) {
            $mod = ($colNum - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $colNum = intdiv($colNum - 1, 26);
        }

        return $letter;
    }

    private function escapeXmlString(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="Ringkasan Efisiensi" sheetId="1" r:id="rId1"/>'
            .'<sheet name="Material Bekas" sheetId="2" r:id="rId2"/>'
            .'<sheet name="Consumable &amp; Biaya OS" sheetId="3" r:id="rId3"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/>'
            .'<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="3">'
            .'<numFmt numFmtId="164" formatCode="#,##0"/>'
            .'<numFmt numFmtId="165" formatCode="#,##0.00"/>'
            .'<numFmt numFmtId="166" formatCode="&quot;Rp &quot;#,##0"/>'
            .'</numFmts>'
            .'<fonts count="4">'
            .'<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF0D1F38"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF0D1F38"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFECFDF5"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="13">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
            .'<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="165" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="166" fontId="1" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="166" fontId="1" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
