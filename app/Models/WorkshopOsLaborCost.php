<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkshopOsLaborCost extends Model
{
    use HasFactory;

    protected $fillable = [
        'year',
        'month',
        'jumlah_personil',
        'gaji_pokok_per_personil',
        'total_gaji_pokok',
        'lembur_fabrikasi',
        'lembur_refurbish',
        'total_biaya_os',
        'catatan',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'jumlah_personil' => 'integer',
            'gaji_pokok_per_personil' => 'decimal:2',
            'total_gaji_pokok' => 'decimal:2',
            'lembur_fabrikasi' => 'decimal:2',
            'lembur_refurbish' => 'decimal:2',
            'total_biaya_os' => 'decimal:2',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return array{total_gaji_pokok: float, total_lembur: float, total_biaya_os: float}
     */
    public static function calculateTotals(
        int $jumlahPersonil,
        float $gajiPokokPerPersonil,
        float $lemburFabrikasi,
        float $lemburRefurbish,
    ): array {
        $safePersonil = max(0, $jumlahPersonil);
        $safeGaji = round(max(0.0, $gajiPokokPerPersonil), 2);
        $safeLemburFab = round(max(0.0, $lemburFabrikasi), 2);
        $safeLemburRef = round(max(0.0, $lemburRefurbish), 2);

        $totalGajiPokok = round($safePersonil * $safeGaji, 2);
        $totalLembur = round($safeLemburFab + $safeLemburRef, 2);
        $totalBiayaOs = round($totalGajiPokok + $totalLembur, 2);

        return [
            'total_gaji_pokok' => $totalGajiPokok,
            'total_lembur' => $totalLembur,
            'total_biaya_os' => $totalBiayaOs,
        ];
    }

    public function totalLembur(): float
    {
        return round((float) $this->lembur_fabrikasi + (float) $this->lembur_refurbish, 2);
    }
}
