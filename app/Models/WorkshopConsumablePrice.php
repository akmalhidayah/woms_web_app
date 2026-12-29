<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkshopConsumablePrice extends Model
{
    use HasFactory;

    protected $fillable = [
        'uid_appsheet',
        'nama_barang',
        'kategori',
        'satuan',
        'harga_satuan',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'harga_satuan' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function usages(): HasMany
    {
        return $this->hasMany(WorkshopConsumableUsage::class, 'consumable_price_id');
    }
}
