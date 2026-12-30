<?php

namespace App\Models;

use App\Domain\Orders\Enums\OrderDocumentType;
use App\Domain\Orders\Enums\OrderUserNoteStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    public const PRIORITY_LOW = 'medium_gt_10_hari';

    public const PRIORITY_MEDIUM = 'high_gt_7_sd_10_hari';

    public const PRIORITY_HIGH = 'emergency_lte_7_hari';

    public const PRIORITY_URGENT = 'emergency_unplan_overhaul';

    public const WORKSHOP_REGU_FABRIKASI = 'Regu Fabrikasi';

    public const WORKSHOP_REGU_REFURBISH = 'Regu Bengkel (Refurbish)';

    public const WORKSHOP_REGU_ESTIMATOR = 'Regu Estimator';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nomor_order',
        'notifikasi',
        'nama_pekerjaan',
        'unit_kerja',
        'seksi',
        'deskripsi',
        'prioritas',
        'catatan_status',
        'tanggal_order',
        'target_selesai',
        'biaya',
        'catatan',
        'exclude_from_efficiency',
        'created_by',
    ];

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'catatan_status' => OrderUserNoteStatus::class,
            'tanggal_order' => 'date',
            'target_selesai' => 'date',
            'biaya' => 'decimal:2',
            'exclude_from_efficiency' => 'boolean',
        ];
    }

    public const FALLBACK_ROUTE_KEY_PREFIX = '~order-id-';

    /**
     * Use nomor_order for route model binding URLs, falling back to a URL-safe ID token
     * when legacy records contain dot-segments (., ..) or path-breaking characters.
     */
    public function getRouteKeyName(): string
    {
        return 'nomor_order';
    }

    public static function isUnsafeRouteSegment(?string $value): bool
    {
        $raw = (string) $value;
        $trimmed = trim($raw);

        if ($trimmed === '' || $trimmed !== $raw) {
            return true;
        }

        if (preg_match('/^\.+$/', $trimmed) === 1) {
            return true;
        }

        if (str_starts_with($trimmed, self::FALLBACK_ROUTE_KEY_PREFIX)) {
            return true;
        }

        return preg_match('/[\/\\\\?#%]/', $trimmed) === 1;
    }

    public static function extractFallbackRouteId(?string $value): ?int
    {
        $raw = trim((string) $value);

        if (! str_starts_with($raw, self::FALLBACK_ROUTE_KEY_PREFIX)) {
            return null;
        }

        $id = substr($raw, strlen(self::FALLBACK_ROUTE_KEY_PREFIX));

        return ($id !== '' && ctype_digit($id)) ? (int) $id : null;
    }

    public function getRouteKey(): mixed
    {
        $nomorOrder = (string) ($this->getAttribute($this->getRouteKeyName()) ?? '');

        if (self::isUnsafeRouteSegment($nomorOrder) && $this->getKey() !== null) {
            return self::FALLBACK_ROUTE_KEY_PREFIX.$this->getKey();
        }

        return $nomorOrder;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field === null || $field === $this->getRouteKeyName()) {
            $fallbackId = self::extractFallbackRouteId(is_scalar($value) ? (string) $value : null);

            if ($fallbackId !== null) {
                return $this->newQuery()->whereKey($fallbackId)->first();
            }
        }

        return parent::resolveRouteBinding($value, $field);
    }

    /**
     * Get the available priorities.
     *
     * @return array<string, string>
     */
    public static function priorityOptions(): array
    {
        return [
            self::PRIORITY_URGENT => 'Emergency (Unplan Overhaul)',
            self::PRIORITY_HIGH => 'Emergency (<= 7 Hari)',
            self::PRIORITY_MEDIUM => 'High (> 7 Hari s/d 10 Hari)',
            self::PRIORITY_LOW => 'Medium (> 10 Hari)',
        ];
    }

    /**
     * Get the current priority label.
     */
    public function priorityLabel(): string
    {
        return static::priorityOptions()[$this->prioritas] ?? ucfirst((string) $this->prioritas);
    }

    /**
     * Get the priority badge classes.
     */
    public function priorityBadgeClasses(): string
    {
        return match ($this->prioritas) {
            self::PRIORITY_LOW => 'bg-blue-100 text-blue-700',
            self::PRIORITY_MEDIUM => 'bg-amber-100 text-amber-700',
            self::PRIORITY_HIGH => 'bg-orange-100 text-orange-700',
            self::PRIORITY_URGENT => 'bg-rose-100 text-rose-700',
            default => 'bg-slate-100 text-slate-700',
        };
    }

    /**
     * Get compact priority labels for inline controls.
     */
    public static function priorityControlOptions(): array
    {
        return [
            self::PRIORITY_URGENT => 'Emergency (Unplan Overhaul)',
            self::PRIORITY_HIGH => 'Emergency (<= 7 Hari)',
            self::PRIORITY_MEDIUM => 'High (> 7 Hari s/d 10 Hari)',
            self::PRIORITY_LOW => 'Medium (> 10 Hari)',
        ];
    }

    /**
     * Get the primary priority groups shown in the form.
     *
     * @return array<string, string>
     */
    public static function priorityPrimaryOptions(): array
    {
        return [
            'emergency' => 'Emergency',
            'high' => 'High (> 7 Hari s/d 10 Hari)',
            'medium' => 'Medium (> 10 Hari)',
        ];
    }

    /**
     * Get the emergency detail options shown when Emergency is selected.
     *
     * @return array<string, string>
     */
    public static function priorityEmergencyOptions(): array
    {
        return [
            self::PRIORITY_URGENT => 'Unplan Overhaul',
            self::PRIORITY_HIGH => '<= 7 Hari',
        ];
    }

    /**
     * Resolve the primary group from the stored priority value.
     */
    public static function priorityPrimaryFor(?string $priority): string
    {
        return match ($priority) {
            self::PRIORITY_URGENT, self::PRIORITY_HIGH => 'emergency',
            self::PRIORITY_MEDIUM => 'high',
            default => 'medium',
        };
    }

    /**
     * Resolve the emergency detail selection from the stored priority value.
     */
    public static function priorityEmergencyFor(?string $priority): string
    {
        return $priority === self::PRIORITY_URGENT
            ? self::PRIORITY_URGENT
            : self::PRIORITY_HIGH;
    }

    /**
     * Get predefined user note options by status.
     *
     * @return array<string, list<string>>
     */
    public static function userNoteDetailOptions(): array
    {
        return [
            OrderUserNoteStatus::ApprovedJasa->value => [
                'Jasa Fabrikasi',
                'Jasa Konstruksi',
                'Jasa Pengerjaan Mesin',
            ],
            OrderUserNoteStatus::ApprovedWorkshop->value => self::workshopReguOptions(),
            OrderUserNoteStatus::ApprovedWorkshopJasa->value => self::workshopReguOptions(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function workshopReguOptions(): array
    {
        return [
            self::WORKSHOP_REGU_FABRIKASI,
            self::WORKSHOP_REGU_REFURBISH,
            self::WORKSHOP_REGU_ESTIMATOR,
        ];
    }

    public function isEstimatorWorkshopRegu(): bool
    {
        return trim((string) $this->catatan) === self::WORKSHOP_REGU_ESTIMATOR;
    }

    /**
     * Scope a query to search by nomor_order and nama_pekerjaan.
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($search) {
            $builder
                ->where('nomor_order', 'like', "%{$search}%")
                ->orWhere('notifikasi', 'like', "%{$search}%")
                ->orWhere('nama_pekerjaan', 'like', "%{$search}%");
        });
    }

    /**
     * Get the user who created the order.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the documents for the order.
     */
    public function documents(): HasMany
    {
        return $this->hasMany(OrderDocument::class)->latest('uploaded_at');
    }

    /**
     * Get HPP records created from the order.
     */
    public function hpps(): HasMany
    {
        return $this->hasMany(Hpp::class);
    }

    /**
     * Get BAST/LHPP documents created for the order.
     */
    public function lhppBasts(): HasMany
    {
        return $this->hasMany(LhppBast::class);
    }

    public function garansi(): HasOne
    {
        return $this->hasOne(Garansi::class);
    }

    /**
     * Get the latest HPP for the order.
     */
    public function latestHpp(): HasOne
    {
        return $this->hasOne(Hpp::class)->latestOfMany();
    }

    /**
     * Get the latest approved HPP for the order.
     */
    public function latestApprovedHpp(): HasOne
    {
        return $this->hasOne(Hpp::class)
            ->ofMany(
                ['id' => 'max'],
                fn (Builder $query) => $query->where('status', Hpp::STATUS_APPROVED),
            );
    }

    /**
     * Get the scope of work for the order.
     */
    public function scopeOfWork(): HasOne
    {
        return $this->hasOne(OrderScopeOfWork::class);
    }

    /**
     * Get the initial work document for the order.
     */
    public function initialWork(): HasOne
    {
        return $this->hasOne(InitialWork::class);
    }

    /**
     * Get workshop processing data for the order.
     */
    public function orderWorkshop(): HasOne
    {
        return $this->hasOne(OrderWorkshop::class);
    }

    /**
     * Work packages belong to the workshop parent order only.
     */
    public function workPackages(): HasMany
    {
        return $this->hasMany(WorkshopWorkPackage::class)->orderBy('sequence');
    }

    /**
     * The active workshop task remains the parent lifecycle record for packages.
     * This relation is passive; it does not alter any global Order query.
     */
    public function bengkelTasks(): HasMany
    {
        return $this->hasMany(BengkelTask::class);
    }

    /**
     * Pemakaian material bekas / catatan efisiensi yang terhubung ke order ini.
     */
    public function scrapMaterialUsages(): HasMany
    {
        return $this->hasMany(ScrapMaterialUsage::class);
    }

    /**
     * Apakah tombol / aksi pencatatan efisiensi boleh ditampilkan untuk order ini.
     *
     * @param  'bengkel'|'jasa'|null  $context
     */
    public function canShowEfficiencyAction(?string $context = null): bool
    {
        if ($this->exclude_from_efficiency) {
            return false;
        }

        if ($context === 'bengkel') {
            return in_array($this->catatan_status?->value, [
                OrderUserNoteStatus::ApprovedWorkshop->value,
                OrderUserNoteStatus::ApprovedWorkshopJasa->value,
            ], true);
        }

        if ($context === 'jasa') {
            return $this->catatan_status === OrderUserNoteStatus::ApprovedWorkshopJasa;
        }

        return in_array($this->catatan_status?->value, [
            OrderUserNoteStatus::ApprovedWorkshop->value,
            OrderUserNoteStatus::ApprovedWorkshopJasa->value,
        ], true);
    }

    /**
     * Default tipe_order pada modal kalkulator efisiensi sesuai konteks halaman.
     *
     * @param  'bengkel'|'jasa'|null  $context
     */
    public function defaultEfficiencyOrderType(?string $context = null): string
    {
        if ($context === 'bengkel') {
            return ScrapMaterialUsage::TIPE_BENGKEL;
        }

        if ($context === 'jasa') {
            return ScrapMaterialUsage::TIPE_JASA;
        }

        return $this->catatan_status === OrderUserNoteStatus::ApprovedWorkshop
            ? ScrapMaterialUsage::TIPE_BENGKEL
            : ScrapMaterialUsage::TIPE_JASA;
    }

    /**
     * Payload standar untuk membuka modal kalkulator atau popup prompt efisiensi dari halaman Order.
     *
     * @param  'bengkel'|'jasa'|null  $context
     * @return array<string, mixed>
     */
    public function buildEfficiencyModalPayload(?string $context = null, ?string $returnUrl = null): array
    {
        $existingCount = array_key_exists('scrap_material_usages_count', $this->attributes)
            ? (int) $this->attributes['scrap_material_usages_count']
            : ($this->relationLoaded('scrapMaterialUsages') ? $this->scrapMaterialUsages->count() : 0);

        $existingTotalKg = array_key_exists('scrap_material_usages_sum_berat_kg', $this->attributes)
            ? round((float) ($this->attributes['scrap_material_usages_sum_berat_kg'] ?? 0), 3)
            : ($this->relationLoaded('scrapMaterialUsages')
                ? round((float) $this->scrapMaterialUsages->sum('berat_kg'), 3)
                : 0.0);

        return [
            'order_id' => $this->id,
            'nomor_order' => (string) $this->nomor_order,
            'nama_pekerjaan' => (string) $this->nama_pekerjaan,
            'unit_kerja' => (string) ($this->unit_kerja ?? ''),
            'seksi' => (string) ($this->seksi ?? ''),
            'tipe_order' => $this->defaultEfficiencyOrderType($context),
            'existing_count' => $existingCount,
            'existing_total_kg' => $existingTotalKg,
            'efficiency_url' => route('admin.efficiency.index', [
                'tab' => 'material-bekas',
                'year' => ($this->tanggal_order ?? now())->year,
                'month' => 0,
                'search' => $this->nomor_order,
            ]),
            'exclusion_url' => route('admin.orders.efficiency-exclusion', $this),
            'return_url' => $returnUrl ?? request()->getRequestUri(),
        ];
    }

    public function isWorkshopOrder(): bool
    {
        return $this->orderWorkshop !== null
            && in_array($this->catatan_status?->value, [
                OrderUserNoteStatus::ApprovedWorkshop->value,
                OrderUserNoteStatus::ApprovedWorkshopJasa->value,
            ], true);
    }

    public function hasWorkPackages(): bool
    {
        return $this->relationLoaded('workPackages')
            ? $this->workPackages->isNotEmpty()
            : $this->workPackages()->exists();
    }

    public function workPackageCount(): int
    {
        return $this->relationLoaded('workPackages')
            ? $this->workPackages->count()
            : $this->workPackages()->count();
    }

    public function completedWorkPackageCount(): int
    {
        return $this->relationLoaded('workPackages')
            ? $this->workPackages->where('status', WorkshopWorkPackage::STATUS_COMPLETED)->count()
            : $this->workPackages()->where('status', WorkshopWorkPackage::STATUS_COMPLETED)->count();
    }

    public function workPackageProgressLabel(): string
    {
        if (! $this->isWorkshopOrder()) {
            return 'Tidak dibagi';
        }

        return $this->workPackageCount() === 0
            ? 'Tidak dibagi'
            : $this->completedWorkPackageCount().'/'.$this->workPackageCount().' selesai';
    }

    public function allWorkPackagesCompleted(): bool
    {
        if (! $this->isWorkshopOrder() || ! $this->hasWorkPackages()) {
            return true;
        }

        return $this->completedWorkPackageCount() === $this->workPackageCount();
    }

    public function qualityControlReports(): HasMany
    {
        return $this->hasMany(QualityControlReport::class);
    }

    public function latestQualityControlReport(): HasOne
    {
        return $this->hasOne(QualityControlReport::class)->latestOfMany();
    }

    public function workshopHandover(): HasOne
    {
        return $this->hasOne(WorkshopHandover::class);
    }

    /**
     * Get budget verification data for the order.
     */
    public function budgetVerification(): HasOne
    {
        return $this->hasOne(BudgetVerification::class);
    }

    /**
     * Get purchase order data for the order.
     */
    public function purchaseOrder(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class);
    }

    /**
     * Get the latest purchase order data for the order.
     */
    public function latestPurchaseOrder(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class)->latestOfMany();
    }

    /**
     * Get the document types that have been uploaded.
     *
     * @return list<string>
     */
    public function uploadedDocumentTypes(): array
    {
        return $this->documents
            ->pluck('jenis_dokumen')
            ->map(static fn ($type) => $type instanceof OrderDocumentType ? $type->value : (string) $type)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Determine if all required documents are complete.
     */
    public function hasCompleteRequiredDocuments(): bool
    {
        $uploadedTypes = $this->uploadedDocumentTypes();

        foreach (OrderDocumentType::required() as $type) {
            if (! in_array($type->value, $uploadedTypes, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the document completeness summary.
     */
    public function documentCompletionRatio(): string
    {
        $total = count(OrderDocumentType::required());
        $completed = count(array_intersect(
            OrderDocumentType::values(),
            $this->uploadedDocumentTypes(),
        ));

        return "{$completed}/{$total}";
    }

    /**
     * Get the document completion percentage.
     */
    public function documentCompletionPercentage(): int
    {
        $total = count(OrderDocumentType::required());

        if ($total === 0) {
            return 0;
        }

        $completed = count(array_intersect(
            OrderDocumentType::values(),
            $this->uploadedDocumentTypes(),
        ));

        return (int) round(($completed / $total) * 100);
    }
}
