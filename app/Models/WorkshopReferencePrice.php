<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkshopReferencePrice extends Model
{
    use HasFactory;

    protected $fillable = [
        'kode',
        'kategori',
        'nama_item',
        'satuan',
        'harga_material',
        'harga_consumable',
        'harga_upah',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'harga_material' => 'decimal:2',
            'harga_consumable' => 'decimal:2',
            'harga_upah' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function scrapMaterialUsages(): HasMany
    {
        return $this->hasMany(ScrapMaterialUsage::class, 'reference_price_id');
    }

    public function totalCostPerUnit(): float
    {
        return round(
            (float) $this->harga_material
            + (float) $this->harga_consumable
            + (float) $this->harga_upah,
            2,
        );
    }

    public function effectiveUnitPriceFor(string $tipeOrder): float
    {
        if ($tipeOrder === ScrapMaterialUsage::TIPE_JASA) {
            return round((float) $this->harga_material, 2);
        }

        return $this->totalCostPerUnit();
    }
}
