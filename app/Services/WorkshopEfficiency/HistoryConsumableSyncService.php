<?php

namespace App\Services\WorkshopEfficiency;

use App\Models\WorkshopConsumablePrice;
use App\Models\WorkshopConsumableUsage;
use App\Services\AppSheet\GoogleSheetsReader;
use App\Support\AppSheet\ConsumableData;

class HistoryConsumableSyncService
{
    private const OUTGOING_INPUT_TYPES = [
        'OUT',
        'KELUAR',
        'STOCK OUT',
        'STOK KELUAR',
        'BARANG KELUAR',
    ];

    /**
     * Alias penamaan Excel / AppSheet lama ke nama Master Harga standar ketika UID kosong.
     *
     * @var array<string, string>
     */
    private const LEGACY_NAME_ALIASES = [
        'OXYGEN' => 'OXIGEN',
        'ELCTRODA 6013' => 'ELECTRODA 6013',
        'E 6013;3,2MM' => 'ELECTRODA 6013',
        'E 7018;3,2MM' => 'ELECTRODA 7018',
        'CARBON GOUGIN' => 'CARBON GOUGING',
        'GRINDING STONE: 4IN' => 'G.STONE 4 INCH',
        'BATU GERINDA 4 INCH' => 'G.STONE 4 INCH',
        'BATU GERINDA 7 INCH' => 'G.STONE 7 INCH',
        'DISC,GRINDER:DC;178X6X22.2MM;AO;24G(7 INCH)' => 'G.STONE 7 INCH',
        'DISC,CUTTING:14 INCH OD' => 'DISC CUTTING 14 INCH',
    ];

    public function __construct(
        private readonly GoogleSheetsReader $sheetsReader,
    ) {}

    /**
     * Tarik transaksi keluar (STOCK OUT / OUT / KELUAR) pada bulan & tahun terpilih
     * dari History Consumable AppSheet, pasangkan dengan Master Harga Consumable,
     * dan cegah duplikat menggunakan external_hash.
     *
     * @return array{
     *     imported: int,
     *     imported_unpriced: int,
     *     skipped_duplicate: int,
     *     unpriced_samples: list<string>
     * }
     */
    public function syncMonth(int $year, int $month, ?int $actorUserId = null): array
    {
        $rows = $this->sheetsReader->historyConsumable();
        [$pricesByUid, $pricesByName] = $this->buildActivePriceLookups();

        $occurrenceCounters = [];
        $candidates = [];
        $unpricedNames = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            if (! $this->isOutgoingTransaction((string) ($row['INPUT TYPE'] ?? ''))) {
                continue;
            }

            $parsedDate = ConsumableData::date($row['INPUT DATE'] ?? null);
            if ($parsedDate === null) {
                continue;
            }

            if ((int) $parsedDate->format('Y') !== $year || (int) $parsedDate->format('n') !== $month) {
                continue;
            }

            $qty = ConsumableData::number($row['QTY'] ?? null);
            if ($qty === null || $qty <= 0) {
                continue;
            }

            $rawUid = trim((string) ($row['UID'] ?? ''));
            $rawDesc = trim((string) ($row['DESC.'] ?? ''));
            $rawCategory = trim((string) ($row['CATEGORY'] ?? ''));
            $rawTujuan = trim((string) ($row['TUJUAN PENGGUNAAN'] ?? ''));
            $rawJenisPermintaan = trim((string) ($row['JENIS PERMINTAAN'] ?? ''));
            $rawInputBy = trim((string) ($row['INPUT BY'] ?? ''));
            $rawDateValue = is_scalar($row['INPUT DATE'] ?? null)
                ? (string) $row['INPUT DATE']
                : $parsedDate->format('Y-m-d H:i:s');

            $uidKey = $this->normalizeKey($rawUid);
            $nameKey = $this->normalizeKey($rawDesc);

            $baseFingerprint = implode('|', [
                $parsedDate->format('Y-m-d H:i:s'),
                trim($rawDateValue),
                $uidKey,
                $nameKey,
                number_format(round($qty, 3), 3, '.', ''),
                $this->normalizeKey($rawTujuan),
                $this->normalizeKey($rawJenisPermintaan),
                $this->normalizeKey($rawInputBy),
            ]);

            $occurrenceCounters[$baseFingerprint] = ($occurrenceCounters[$baseFingerprint] ?? 0) + 1;
            $externalHash = hash('sha256', $baseFingerprint.'|'.$occurrenceCounters[$baseFingerprint]);

            $matchedPrice = $this->resolveMatchingPrice($uidKey, $nameKey, $pricesByUid, $pricesByName);

            $unitPrice = $matchedPrice !== null ? round(max(0.0, (float) $matchedPrice->harga_satuan), 2) : 0.0;
            $roundedQty = round($qty, 3);
            $resolvedName = $matchedPrice?->nama_barang
                ?: ($rawDesc !== '' ? $rawDesc : ($rawUid !== '' ? $rawUid : 'Consumable Tanpa Nama'));

            if ($unitPrice <= 0) {
                if (! in_array($resolvedName, $unpricedNames, true) && count($unpricedNames) < 5) {
                    $unpricedNames[] = $resolvedName;
                }
            }

            $candidates[$externalHash] = [
                'tanggal' => $parsedDate->format('Y-m-d'),
                'consumable_price_id' => $matchedPrice?->id,
                'uid_appsheet' => $rawUid !== '' ? $rawUid : $matchedPrice?->uid_appsheet,
                'nama_barang' => $resolvedName,
                'kategori' => $matchedPrice?->kategori ?: ($rawCategory !== '' ? $rawCategory : 'Consumable Bengkel'),
                'satuan' => $matchedPrice?->satuan ?: 'Pcs',
                'qty' => $roundedQty,
                'harga_satuan' => $unitPrice,
                'total_biaya' => round($roundedQty * $unitPrice, 2),
                'tujuan_penggunaan' => $rawTujuan !== '' ? mb_substr($rawTujuan, 0, 255) : null,
                'sumber' => WorkshopConsumableUsage::SUMBER_HISTORY_CONSUMABLE,
                'external_hash' => $externalHash,
                'catatan' => $rawInputBy !== '' ? 'Input AppSheet oleh: '.$rawInputBy : null,
                'created_by' => $actorUserId,
            ];
        }

        if ($candidates === []) {
            return [
                'imported' => 0,
                'imported_unpriced' => 0,
                'skipped_duplicate' => 0,
                'unpriced_samples' => [],
            ];
        }

        $existingHashes = [];
        foreach (array_chunk(array_keys($candidates), 200) as $hashChunk) {
            $found = WorkshopConsumableUsage::query()
                ->whereIn('external_hash', $hashChunk)
                ->pluck('external_hash')
                ->all();

            foreach ($found as $hash) {
                $existingHashes[(string) $hash] = true;
            }
        }

        $imported = 0;
        $importedUnpriced = 0;
        $skippedDuplicate = 0;

        foreach ($candidates as $hash => $attributes) {
            if (isset($existingHashes[$hash])) {
                $skippedDuplicate++;

                continue;
            }

            $record = WorkshopConsumableUsage::query()->firstOrCreate(
                ['external_hash' => $hash],
                $attributes,
            );

            if ($record->wasRecentlyCreated) {
                $imported++;
                if ((float) $record->harga_satuan <= 0) {
                    $importedUnpriced++;
                }
            } else {
                $skippedDuplicate++;
            }
        }

        return [
            'imported' => $imported,
            'imported_unpriced' => $importedUnpriced,
            'skipped_duplicate' => $skippedDuplicate,
            'unpriced_samples' => $unpricedNames,
        ];
    }

    /**
     * Terapkan harga dari Master Harga Consumable ke transaksi bulan berjalan yang masih bernilai Rp 0.
     *
     * @return array{updated: int, remaining_unpriced: int}
     */
    public function applyMasterPricesForMonth(int $year, int $month): array
    {
        [$pricesByUid, $pricesByName, $pricesById] = $this->buildActivePriceLookups();

        $zeroItems = WorkshopConsumableUsage::query()
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->where('harga_satuan', '<=', 0)
            ->get();

        $updated = 0;
        $remaining = 0;

        foreach ($zeroItems as $usage) {
            $uidKey = $this->normalizeKey($usage->uid_appsheet);
            $nameKey = $this->normalizeKey($usage->nama_barang);

            $matched = ($usage->consumable_price_id !== null ? ($pricesById[(int) $usage->consumable_price_id] ?? null) : null)
                ?? $this->resolveMatchingPrice($uidKey, $nameKey, $pricesByUid, $pricesByName);

            if ($matched === null || (float) $matched->harga_satuan <= 0) {
                $remaining++;

                continue;
            }

            $unitPrice = round((float) $matched->harga_satuan, 2);
            $qty = round((float) $usage->qty, 3);

            $usage->update([
                'consumable_price_id' => $matched->id,
                'uid_appsheet' => $usage->uid_appsheet ?: $matched->uid_appsheet,
                'kategori' => $matched->kategori ?: $usage->kategori,
                'satuan' => $matched->satuan ?: $usage->satuan,
                'harga_satuan' => $unitPrice,
                'total_biaya' => round($qty * $unitPrice, 2),
            ]);

            $updated++;
        }

        return [
            'updated' => $updated,
            'remaining_unpriced' => $remaining,
        ];
    }

    /**
     * Simpan/perbarui harga consumable ke Master Harga (termasuk UID AppSheet jika ada)
     * dan terapkan harga tersebut ke transaksi barang yang sama pada bulan & tahun terpilih.
     *
     * @return array{master: ?WorkshopConsumablePrice, updated_count: int}
     */
    public function syncPriceToMasterAndMonth(
        int $year,
        int $month,
        string $namaBarang,
        ?string $uidAppsheet,
        ?string $kategori,
        string $satuan,
        float $hargaSatuan,
        bool $overwriteNonZero = true,
    ): array {
        $cleanName = trim($namaBarang);
        $cleanUid = trim((string) ($uidAppsheet ?? '')) ?: null;
        $cleanKategori = trim((string) ($kategori ?? '')) ?: 'Consumable Bengkel';
        $cleanSatuan = trim($satuan) ?: 'Pcs';
        $roundedPrice = round(max(0.0, $hargaSatuan), 2);

        $uidKey = $this->normalizeKey($cleanUid);
        $nameKey = $this->normalizeKey($cleanName);

        $master = null;
        if ($cleanName !== '') {
            $allMasters = WorkshopConsumablePrice::query()->get();

            if ($uidKey !== '') {
                $master = $allMasters->first(
                    fn (WorkshopConsumablePrice $p): bool => $this->normalizeKey($p->uid_appsheet) === $uidKey,
                );
            }

            if ($master === null && $nameKey !== '') {
                $master = $allMasters->first(
                    fn (WorkshopConsumablePrice $p): bool => $this->normalizeKey($p->nama_barang) === $nameKey,
                );
            }

            if ($master !== null) {
                $master->update([
                    'uid_appsheet' => $master->uid_appsheet ?: $cleanUid,
                    'kategori' => $cleanKategori ?: $master->kategori,
                    'satuan' => $cleanSatuan,
                    'harga_satuan' => $roundedPrice,
                    'is_active' => true,
                ]);
            } elseif ($roundedPrice > 0) {
                $master = WorkshopConsumablePrice::query()->create([
                    'uid_appsheet' => $cleanUid,
                    'nama_barang' => $cleanName,
                    'kategori' => $cleanKategori,
                    'satuan' => $cleanSatuan,
                    'harga_satuan' => $roundedPrice,
                    'is_active' => true,
                ]);
            }
        }

        $monthRows = WorkshopConsumableUsage::query()
            ->whereYear('tanggal', $year)
            ->whereMonth('tanggal', $month)
            ->get();

        $updatedCount = 0;

        foreach ($monthRows as $row) {
            $rowUidKey = $this->normalizeKey($row->uid_appsheet);
            $rowNameKey = $this->normalizeKey($row->nama_barang);

            $isSameItem = ($uidKey !== '' && $rowUidKey !== '' && $rowUidKey === $uidKey)
                || ($nameKey !== '' && $rowNameKey === $nameKey);

            if (! $isSameItem) {
                continue;
            }

            if (! $overwriteNonZero && (float) $row->harga_satuan > 0) {
                if ($master !== null && $row->consumable_price_id === null) {
                    $row->update(['consumable_price_id' => $master->id]);
                }

                continue;
            }

            $qty = round((float) $row->qty, 3);
            $row->update([
                'consumable_price_id' => $master?->id ?? $row->consumable_price_id,
                'uid_appsheet' => $row->uid_appsheet ?: $cleanUid,
                'kategori' => $cleanKategori ?: $row->kategori,
                'satuan' => $cleanSatuan,
                'harga_satuan' => $roundedPrice,
                'total_biaya' => round($qty * $roundedPrice, 2),
            ]);
            $updatedCount++;
        }

        return [
            'master' => $master,
            'updated_count' => $updatedCount,
        ];
    }

    private function isOutgoingTransaction(string $rawType): bool
    {
        $normalized = $this->normalizeKey($rawType);

        return in_array($normalized, self::OUTGOING_INPUT_TYPES, true);
    }

    /**
     * @return array{
     *     0: array<string, WorkshopConsumablePrice>,
     *     1: array<string, WorkshopConsumablePrice>,
     *     2: array<int, WorkshopConsumablePrice>
     * }
     */
    private function buildActivePriceLookups(): array
    {
        $activePrices = WorkshopConsumablePrice::query()
            ->where('is_active', true)
            ->get();

        $pricesByUid = [];
        $pricesByName = [];
        $pricesById = [];

        foreach ($activePrices as $price) {
            $pricesById[$price->id] = $price;

            $uidKey = $this->normalizeKey($price->uid_appsheet);
            if ($uidKey !== '') {
                $pricesByUid[$uidKey] = $price;
            }

            $nameKey = $this->normalizeKey($price->nama_barang);
            if ($nameKey !== '') {
                $pricesByName[$nameKey] = $price;
            }
        }

        return [$pricesByUid, $pricesByName, $pricesById];
    }

    /**
     * @param  array<string, WorkshopConsumablePrice>  $pricesByUid
     * @param  array<string, WorkshopConsumablePrice>  $pricesByName
     */
    private function resolveMatchingPrice(
        string $uidKey,
        string $nameKey,
        array $pricesByUid,
        array $pricesByName,
    ): ?WorkshopConsumablePrice {
        if ($uidKey !== '' && isset($pricesByUid[$uidKey])) {
            return $pricesByUid[$uidKey];
        }

        if ($nameKey !== '') {
            if (isset($pricesByName[$nameKey])) {
                return $pricesByName[$nameKey];
            }

            $aliasTarget = self::LEGACY_NAME_ALIASES[$nameKey] ?? null;
            if ($aliasTarget !== null && isset($pricesByName[$aliasTarget])) {
                return $pricesByName[$aliasTarget];
            }
        }

        return null;
    }

    private function normalizeKey(?string $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $collapsed = preg_replace('/\s+/u', ' ', trim($value)) ?? '';

        return mb_strtoupper($collapsed);
    }
}
