<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScrapMaterialUsage extends Model
{
    use HasFactory;

    public const TIPE_BENGKEL = 'bengkel';

    public const TIPE_JASA = 'jasa';

    public const SUMBER_MATERIAL_BEKAS = 'material_bekas';

    public const SUMBER_MATERIAL_BARU = 'material_baru';

    public const BENTUK_MANUAL = 'manual';

    public const BENTUK_PLAT = 'plat';

    public const BENTUK_PROFIL_STANDAR = 'profil_standar';

    public const BENTUK_PIPA = 'pipa';

    public const BENTUK_ROUND_BAR = 'round_bar';

    protected $fillable = [
        'tanggal',
        'order_id',
        'nomor_order',
        'tipe_order',
        'sumber_material',
        'nama_pekerjaan',
        'unit_kerja',
        'seksi',
        'reference_price_id',
        'material_contract_id',
        'service_contract_id',
        'kode_harga_snapshot',
        'contract_year_snapshot',
        'material_contract_name_snapshot',
        'service_contract_name_snapshot',
        'nama_material_bekas',
        'bentuk_material',
        'dimensi_json',
        'berat_kg',
        'snapshot_harga_material',
        'snapshot_harga_consumable',
        'snapshot_harga_upah',
        'snapshot_harga_satuan_efektif',
        'total_penghematan',
        'catatan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'material_contract_id' => 'integer',
            'service_contract_id' => 'integer',
            'contract_year_snapshot' => 'string',
            'dimensi_json' => 'array',
            'berat_kg' => 'decimal:3',
            'snapshot_harga_material' => 'decimal:2',
            'snapshot_harga_consumable' => 'decimal:2',
            'snapshot_harga_upah' => 'decimal:2',
            'snapshot_harga_satuan_efektif' => 'decimal:2',
            'total_penghematan' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function referencePrice(): BelongsTo
    {
        return $this->belongsTo(WorkshopReferencePrice::class, 'reference_price_id');
    }

    public function materialContract(): BelongsTo
    {
        return $this->belongsTo(FabricationConstructionContract::class, 'material_contract_id');
    }

    public function serviceContract(): BelongsTo
    {
        return $this->belongsTo(FabricationConstructionContract::class, 'service_contract_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usesOfficialContract(): bool
    {
        return $this->material_contract_id !== null
            || $this->service_contract_id !== null
            || filled($this->material_contract_name_snapshot)
            || filled($this->service_contract_name_snapshot);
    }

    public function contractSummaryLabel(): string
    {
        $parts = [];

        if (filled($this->material_contract_name_snapshot)) {
            $parts[] = 'Material: '.trim((string) $this->material_contract_name_snapshot);
        }

        if (filled($this->service_contract_name_snapshot)) {
            $parts[] = 'Jasa: '.trim((string) $this->service_contract_name_snapshot);
        }

        if ($parts !== []) {
            $prefix = filled($this->contract_year_snapshot) ? '['.$this->contract_year_snapshot.'] ' : '';

            return $prefix.implode(' + ', $parts);
        }

        return $this->kode_harga_snapshot ?: '-';
    }

    public function tipeLabel(): string
    {
        return $this->tipe_order === self::TIPE_JASA ? 'Jasa' : 'Bengkel';
    }

    public function sumberMaterialLabel(): string
    {
        return $this->sumber_material === self::SUMBER_MATERIAL_BARU
            ? 'Material Baru / Fabrikasi'
            : 'Material Bekas (Scrap)';
    }

    public function isScrapMaterial(): bool
    {
        return ($this->sumber_material ?: self::SUMBER_MATERIAL_BEKAS) === self::SUMBER_MATERIAL_BEKAS;
    }
}
