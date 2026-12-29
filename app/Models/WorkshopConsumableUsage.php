<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkshopConsumableUsage extends Model
{
    use HasFactory;

    public const SUMBER_MANUAL = 'manual';

    public const SUMBER_HISTORY_CONSUMABLE = 'history_consumable';

    protected $fillable = [
        'tanggal',
        'consumable_price_id',
        'uid_appsheet',
        'nama_barang',
        'kategori',
        'satuan',
        'qty',
        'harga_satuan',
        'total_biaya',
        'tujuan_penggunaan',
        'sumber',
        'external_hash',
        'catatan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'qty' => 'decimal:3',
            'harga_satuan' => 'decimal:2',
            'total_biaya' => 'decimal:2',
        ];
    }

    public function consumablePrice(): BelongsTo
    {
        return $this->belongsTo(WorkshopConsumablePrice::class, 'consumable_price_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sumberLabel(): string
    {
        return $this->sumber === self::SUMBER_HISTORY_CONSUMABLE
            ? 'History Consumable'
            : 'Input Manual';
    }
}
