<?php

namespace App\Services\Pkm;

use App\Models\FabricationConstructionContract;
use App\Models\LhppBast;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BastCalculationService
{
    private const BCMATH_CALC_SCALE = 8;

    /**
     * @param  array<int, array<string, mixed>>  $materialRows
     * @param  array<int, array<string, mixed>>  $serviceRows
     * @return array<string, mixed>
     */
    public function calculateRows(
        array $materialRows,
        array $serviceRows,
        bool $preserveEmptyRows = false,
        bool $isWithoutWarranty = false
    ): array {
        $normalizedMaterialRows = $this->normalizeItemRows($materialRows, $preserveEmptyRows, 'material');
        $normalizedServiceRows = $this->normalizeItemRows($serviceRows, $preserveEmptyRows, 'service');

        $subtotalMaterial = $this->sumAmounts($normalizedMaterialRows);
        $subtotalJasa = $this->sumAmounts($normalizedServiceRows);
        $totalAktualBiaya = $this->addCurrencyDecimals($subtotalMaterial, $subtotalJasa);

        if ($isWithoutWarranty) {
            $termin1Nilai = $totalAktualBiaya;
            $termin2Nilai = '0.00';
        } else {
            $termin1Nilai = $this->multiplyCurrencyDecimal($totalAktualBiaya, '0.95');
            $termin2Nilai = $this->subtractCurrencyDecimals($totalAktualBiaya, $termin1Nilai);
        }

        return [
            'material_rows' => $normalizedMaterialRows,
            'service_rows' => $normalizedServiceRows,
            'totals' => [
                'subtotal_material' => $subtotalMaterial,
                'subtotal_jasa' => $subtotalJasa,
                'total_aktual_biaya' => $totalAktualBiaya,
                'termin_1_nilai' => $termin1Nilai,
                'termin_2_nilai' => $termin2Nilai,
                'subtotal_material_display' => $this->displayCurrency($subtotalMaterial),
                'subtotal_jasa_display' => $this->displayCurrency($subtotalJasa),
                'total_aktual_biaya_display' => $this->displayCurrency($totalAktualBiaya),
                'termin_1_nilai_display' => $this->displayCurrency($termin1Nilai),
                'termin_2_nilai_display' => $this->displayCurrency($termin2Nilai),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, string>>
     */
    public function normalizeItemRows(array $rows, bool $preserveEmptyRows = false, string $group = 'service'): array
    {
        $contractItemIds = collect($rows)
            ->map(static fn (mixed $row): mixed => is_array($row) ? ($row['contract_item_id'] ?? null) : null)
            ->filter(static fn (mixed $id): bool => filled($id) && ((is_int($id) && $id > 0) || (is_string($id) && preg_match('/^\s*[1-9]\d*\s*$/', $id) === 1)))
            ->map(static fn (mixed $id): int => (int) trim((string) $id))
            ->unique()
            ->values()
            ->all();

        $contractItems = $contractItemIds !== []
            ? FabricationConstructionContract::query()
                ->whereIn('id', $contractItemIds)
                ->get()
                ->keyBy('id')
            : collect();

        $normalizedRows = [];

        foreach ($rows as $row) {
            $contractItem = null;
            $rawContractItemId = $row['contract_item_id'] ?? null;
            if (filled($rawContractItemId) && ((is_int($rawContractItemId) && $rawContractItemId > 0) || (is_string($rawContractItemId) && preg_match('/^\s*[1-9]\d*\s*$/', $rawContractItemId) === 1))) {
                $contractItem = $contractItems->get((int) trim((string) $rawContractItemId));
            }

            $jenisItem = trim((string) ($contractItem?->jenis_item ?? $row['jenis_item'] ?? ''));
            $kategoriItem = trim((string) ($contractItem?->kategori_item ?? $row['kategori_item'] ?? ''));
            $name = trim((string) ($contractItem?->nama_item ?? $row['name'] ?? ''));
            $volume = $this->normalizeNumericString($row['volume'] ?? '');
            $unit = trim((string) ($contractItem?->satuan ?? $row['unit'] ?? 'Jam'));
            $unitPrice = $this->normalizeCurrencyDecimal($contractItem?->harga_satuan ?? '');

            if ($name !== '' && ! $contractItem) {
                throw ValidationException::withMessages(['items' => "Item {$name} tidak ditemukan pada katalog kontrak. Pilih ulang item."]);
            }
            if ($contractItem) {
                $isMaterial = str_contains(Str::upper($jenisItem), 'MATERIAL');
                if (($group === 'material') !== $isMaterial) {
                    throw ValidationException::withMessages(['items' => "Item {$name} tidak sesuai kelompok {$group}."]);
                }
                if (! $preserveEmptyRows && bccomp($volume, '0', self::BCMATH_CALC_SCALE) <= 0) {
                    throw ValidationException::withMessages(['items' => "Volume item {$name} wajib lebih besar dari nol."]);
                }
            }
            $amount = $this->multiplyCurrencyDecimal($volume, $unitPrice);

            if ($name === '' && $this->isZeroNumericString($volume) && $this->isZeroCurrency($unitPrice)) {
                if (! $preserveEmptyRows) {
                    continue;
                }

                $normalizedRows[] = [
                    'contract_item_id' => '',
                    'jenis_item' => $jenisItem,
                    'kategori_item' => $kategoriItem,
                    'name' => '',
                    'volume' => '',
                    'unit' => $unit !== 'Jam' ? $unit : '',
                    'unit_price_raw' => '',
                    'unit_price' => '',
                    'amount' => '0.00',
                    'amount_display' => '0',
                ];

                continue;
            }

            $normalizedRows[] = [
                'jenis_item' => $jenisItem,
                'kategori_item' => $kategoriItem,
                'contract_item_id' => $contractItem?->id,
                'name' => $name,
                'volume' => $volume === '0' ? '' : $volume,
                'unit' => $unit !== '' ? $unit : 'Jam',
                'unit_price_raw' => $unitPrice,
                'unit_price' => $this->displayEditableCurrency($unitPrice),
                'amount' => $amount,
                'amount_display' => $this->displayCurrency($amount),
            ];
        }

        return $normalizedRows;
    }

    /**
     * @param  array<string, string>  $totals
     */
    public function resolveThresholdFromTotals(string $terminType, array $totals, bool $isWithoutWarranty = false): string
    {
        $amount = $terminType === 'termin_2'
            ? $this->normalizeCurrencyDecimal($totals['termin_2_nilai'] ?? '0.00')
            : $this->normalizeCurrencyDecimal($totals['termin_1_nilai'] ?? '0.00');

        return bccomp($amount, '250000000.00', 2) > 0 ? 'over_250' : 'under_250';
    }

    /**
     * @return list<array<string, string>>
     */
    public function resolveContractCatalog(): array
    {
        return FabricationConstructionContract::query()
            ->whereNotNull('nama_item')
            ->whereRaw("TRIM(nama_item) <> ''")
            ->orderBy('jenis_item')
            ->orderBy('kategori_item')
            ->orderBy('nama_item')
            ->get()
            ->map(fn (FabricationConstructionContract $item): array => [
                'id' => (string) $item->id,
                'jenis_item' => trim((string) $item->jenis_item),
                'kategori_item' => trim((string) ($item->kategori_item ?? '')),
                'nama_item' => trim((string) $item->nama_item),
                'satuan' => trim((string) $item->satuan),
                'harga_satuan' => $this->displayEditableCurrency((string) $item->harga_satuan),
                'harga_satuan_raw' => $this->normalizeCurrencyDecimal($item->harga_satuan),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, string>>  $contractCatalog
     * @return array<string, mixed>
     */
    public function enrichLhppItemRow(array $row, array $contractCatalog): array
    {
        $enriched = [
            'contract_item_id' => $row['contract_item_id'] ?? null,
            'jenis_item' => trim((string) ($row['jenis_item'] ?? '')),
            'sub_jenis_item' => trim((string) ($row['sub_jenis_item'] ?? '')),
            'kategori_item' => trim((string) ($row['kategori_item'] ?? '')),
            'name' => trim((string) ($row['name'] ?? '')),
            'jumlah_item' => trim((string) ($row['jumlah_item'] ?? '')),
            'volume' => $row['volume'] ?? '',
            'unit' => trim((string) ($row['unit'] ?? '')),
            'unit_price' => $row['unit_price'] ?? '',
            'unit_price_raw' => $row['unit_price_raw'] ?? $row['unit_price'] ?? '',
            'amount' => $row['amount'] ?? '0.00',
            'amount_display' => $row['amount_display'] ?? '0',
            'keterangan' => trim((string) ($row['keterangan'] ?? '')),
        ];

        if ($enriched['name'] === '') {
            return $enriched;
        }

        $matchedItem = collect($contractCatalog)
            ->first(function (array $item) use ($enriched): bool {
                if (($item['nama_item'] ?? '') !== $enriched['name']) {
                    return false;
                }

                if ($enriched['jenis_item'] !== '' && ($item['jenis_item'] ?? '') !== $enriched['jenis_item']) {
                    return false;
                }

                if ($enriched['kategori_item'] !== '' && ($item['kategori_item'] ?? '') !== $enriched['kategori_item']) {
                    return false;
                }

                return true;
            });

        if (! $matchedItem) {
            $matchedItem = collect($contractCatalog)
                ->first(fn (array $item): bool => ($item['nama_item'] ?? '') === $enriched['name']);
        }

        if ($matchedItem) {
            $enriched['contract_item_id'] = $matchedItem['id'] ?? null;
        }

        if (! $matchedItem) {
            return $enriched;
        }

        $enriched['jenis_item'] = $enriched['jenis_item'] !== '' ? $enriched['jenis_item'] : (string) ($matchedItem['jenis_item'] ?? '');
        $enriched['kategori_item'] = $enriched['kategori_item'] !== '' ? $enriched['kategori_item'] : (string) ($matchedItem['kategori_item'] ?? '');
        $enriched['unit'] = $enriched['unit'] !== '' ? $enriched['unit'] : (string) ($matchedItem['satuan'] ?? '');
        $enriched['unit_price'] = $enriched['unit_price'] !== '' ? $enriched['unit_price'] : (string) ($matchedItem['harga_satuan'] ?? '');
        $enriched['unit_price_raw'] = $enriched['unit_price_raw'] !== '' ? $enriched['unit_price_raw'] : (string) ($matchedItem['harga_satuan_raw'] ?? '');

        return $enriched;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     */
    public function sumAmounts(array $rows): string
    {
        $total = '0.00';

        foreach ($rows as $row) {
            $total = $this->addCurrencyDecimals($total, $row['amount'] ?? '0.00');
        }

        return $total;
    }

    public function normalizeNumericString(mixed $value): string
    {
        $normalized = preg_replace('/[^0-9,.\-]/', '', trim((string) $value)) ?? '';

        if ($normalized === '' || $normalized === '-' || $normalized === '.' || $normalized === ',') {
            return '0';
        }

        $isNegative = str_starts_with($normalized, '-');
        $unsigned = str_replace('-', '', ltrim($normalized, '-'));

        if (str_contains($unsigned, ',') && str_contains($unsigned, '.')) {
            $lastComma = strrpos($unsigned, ',');
            $lastDot = strrpos($unsigned, '.');

            if ($lastComma !== false && $lastDot !== false && $lastComma > $lastDot) {
                $unsigned = str_replace('.', '', $unsigned);
                $unsigned = str_replace(',', '.', $unsigned);
            } else {
                $unsigned = str_replace(',', '', $unsigned);
            }
        } elseif (str_contains($unsigned, ',')) {
            $unsigned = str_replace(',', '.', $unsigned);
        } elseif (substr_count($unsigned, '.') > 1) {
            $unsigned = str_replace('.', '', $unsigned);
        }

        if (! preg_match('/^\d*(?:\.\d*)?$/', $unsigned) || $unsigned === '' || $unsigned === '.') {
            return '0';
        }

        if (str_contains($unsigned, '.')) {
            [$integer, $decimal] = array_pad(explode('.', $unsigned, 2), 2, '');
            $integer = ltrim($integer, '0');
            $decimal = rtrim($decimal, '0');
            $integerPart = $integer === '' ? '0' : $integer;

            if ($integerPart === '0' && $decimal === '') {
                return '0';
            }

            $normalizedNumber = $integerPart.($decimal !== '' ? ".{$decimal}" : '');

            return $isNegative ? "-{$normalizedNumber}" : $normalizedNumber;
        }

        $integer = ltrim($unsigned, '0');
        if ($integer === '') {
            return '0';
        }

        return $isNegative ? "-{$integer}" : $integer;
    }

    public function roundDecimalHalfUp(string $value, int $precision = 2): string
    {
        $normalized = $this->normalizeNumericString($value);
        $isNegative = str_starts_with($normalized, '-');
        $unsigned = ltrim($normalized, '-');
        $offset = $precision > 0
            ? '0.'.str_repeat('0', $precision).'5'
            : '0.5';

        $shifted = bcadd($unsigned, $offset, max(self::BCMATH_CALC_SCALE, $precision + 2));
        $roundedUnsigned = bcadd($shifted, '0', $precision);

        if ($isNegative && bccomp($roundedUnsigned, '0', $precision) > 0) {
            return '-'.$roundedUnsigned;
        }

        return $roundedUnsigned;
    }

    public function normalizeCurrencyDecimal(mixed $value): string
    {
        return $this->roundDecimalHalfUp($this->normalizeNumericString($value), 2);
    }

    public function multiplyCurrencyDecimal(string $left, string $right): string
    {
        $product = bcmul(
            $this->normalizeNumericString($left),
            $this->normalizeCurrencyDecimal($right),
            self::BCMATH_CALC_SCALE
        );

        return $this->roundDecimalHalfUp($product, 2);
    }

    public function addCurrencyDecimals(string $left, string $right): string
    {
        return bcadd(
            $this->normalizeCurrencyDecimal($left),
            $this->normalizeCurrencyDecimal($right),
            2
        );
    }

    public function subtractCurrencyDecimals(string $left, string $right): string
    {
        return bcsub(
            $this->normalizeCurrencyDecimal($left),
            $this->normalizeCurrencyDecimal($right),
            2
        );
    }

    public function normalizeItemSource(mixed $value): string
    {
        return $value === LhppBast::ITEM_SOURCE_HPP_SNAPSHOT
            ? LhppBast::ITEM_SOURCE_HPP_SNAPSHOT
            : LhppBast::ITEM_SOURCE_MANUAL;
    }

    public function isZeroNumericString(string $value): bool
    {
        return bccomp($this->normalizeNumericString($value), '0', self::BCMATH_CALC_SCALE) === 0;
    }

    public function isZeroCurrency(string $value): bool
    {
        return bccomp($this->normalizeCurrencyDecimal($value), '0.00', 2) === 0;
    }

    public function displayCurrency(string $value): string
    {
        return number_format((float) $this->normalizeCurrencyDecimal($value), 0, ',', '.');
    }

    public function displayEditableCurrency(string $value): string
    {
        return number_format((float) $this->normalizeCurrencyDecimal($value), 0, ',', '.');
    }
}
