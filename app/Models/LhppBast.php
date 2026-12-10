<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class LhppBast extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $touches = ['hpp'];

    public const APPROVAL_IN_REVIEW = 'in_review';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    public const ITEM_SOURCE_HPP_SNAPSHOT = 'hpp_snapshot';

    public const ITEM_SOURCE_MANUAL = 'manual';

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'document_no',
        'document_sequence',
        'document_year',
        'order_id',
        'termin_type',
        'item_source',
        'parent_lhpp_bast_id',
        'hpp_id',
        'purchase_order_id',
        'nomor_order',
        'notifikasi',
        'purchase_order_number',
        'deskripsi_pekerjaan',
        'tipe_pekerjaan',
        'vendor_work_type_section_id',
        'unit_kerja',
        'seksi',
        'tanggal_bast',
        'tanggal_mulai_pekerjaan',
        'tanggal_selesai_pekerjaan',
        'approval_threshold',
        'nilai_hpp',
        'material_items',
        'service_items',
        'subtotal_material',
        'subtotal_jasa',
        'total_aktual_biaya',
        'termin_1_nilai',
        'termin_2_nilai',
        'termin1_status',
        'termin2_status',
        'quality_control_status',
        'approval_status',
        'approval_case',
        'approval_flow',
        'attachment_pdf_path',
        'attachment_pdf_original_name',
        'attachment_pdf_mime_type',
        'attachment_pdf_size',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_bast' => 'date',
            'tanggal_mulai_pekerjaan' => 'date',
            'tanggal_selesai_pekerjaan' => 'date',
            'document_sequence' => 'integer',
            'document_year' => 'integer',
            'nilai_hpp' => 'decimal:2',
            'material_items' => 'array',
            'service_items' => 'array',
            'approval_flow' => 'array',
            'attachment_pdf_size' => 'integer',
            'subtotal_material' => 'decimal:2',
            'subtotal_jasa' => 'decimal:2',
            'total_aktual_biaya' => 'decimal:2',
            'termin_1_nilai' => 'decimal:2',
            'termin_2_nilai' => 'decimal:2',
        ];
    }

    /**
     * @var array<int, bool>
     */
    private static array $vendorWorkTypeTableCache = [];

    /**
     * @return array<string, string>
     */
    public static function tipePekerjaanOptions(): array
    {
        $connectionId = spl_object_id(\Illuminate\Support\Facades\DB::connection());
        $hasTable = self::$vendorWorkTypeTableCache[$connectionId] ??= Schema::hasTable('vendor_work_type_sections');

        if (! $hasTable) {
            return self::legacyTipePekerjaanOptions();
        }

        $vendorSectionOptions = VendorWorkTypeSection::query()
            ->whereNotNull('name')
            ->whereRaw("TRIM(name) <> ''")
            ->orderBy('name')
            ->pluck('name', 'name')
            ->all();

        return $vendorSectionOptions ?: self::legacyTipePekerjaanOptions();
    }

    public function usesHppSnapshot(): bool
    {
        return $this->item_source === self::ITEM_SOURCE_HPP_SNAPSHOT;
    }

    public function usesManualItems(): bool
    {
        return $this->item_source === self::ITEM_SOURCE_MANUAL;
    }

    public static function tipePekerjaanLabel(?string $value): string
    {
        if (blank($value)) {
            return '-';
        }

        $legacy = self::legacyTipePekerjaanOptions();

        return $legacy[$value] ?? (string) $value;
    }

    /**
     * @return array<string, string>
     */
    public static function legacyTipePekerjaanOptions(): array
    {
        return [
            'pekerjaan_fabrikasi' => 'Pekerjaan Fabrikasi',
            'pekerjaan_konstruksi' => 'Pekerjaan Konstruksi',
            'pekerjaan_mesin' => 'Pekerjaan Mesin',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function hpp(): BelongsTo
    {
        return $this->belongsTo(Hpp::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function vendorSection(): BelongsTo
    {
        return $this->belongsTo(VendorWorkTypeSection::class, 'vendor_work_type_section_id');
    }

    public function parentLhppBast(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_lhpp_bast_id');
    }

    public function childLhppBasts(): HasMany
    {
        return $this->hasMany(self::class, 'parent_lhpp_bast_id');
    }

    public function terminTwo(): HasOne
    {
        return $this->hasOne(self::class, 'parent_lhpp_bast_id')->where('termin_type', 'termin_2');
    }

    public function lpjPpl(): HasOne
    {
        return $this->hasOne(LpjPpl::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(LhppBastImage::class)->latest('id');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(LhppBastSignature::class)->orderBy('step_order');
    }

    public function hasSignedApproval(): bool
    {
        return $this->signatures()
            ->where('status', LhppBastSignature::STATUS_SIGNED)
            ->exists();
    }

    /**
     * @return list<string>
     */
    public static function approvalStartedSignatureStatuses(): array
    {
        return [
            LhppBastSignature::STATUS_PENDING,
            LhppBastSignature::STATUS_SIGNED,
            LhppBastSignature::STATUS_SKIPPED,
        ];
    }

    public function scopeApprovalStarted(Builder $query): Builder
    {
        return $query->whereHas('signatures', function (Builder $signatureQuery): void {
            $signatureQuery->whereIn('status', self::approvalStartedSignatureStatuses());
        });
    }

    public function hasApprovalStarted(): bool
    {
        if ($this->relationLoaded('signatures')) {
            return $this->signatures->contains(
                fn (LhppBastSignature $signature): bool => in_array(
                    $signature->status,
                    self::approvalStartedSignatureStatuses(),
                    true,
                )
            );
        }

        return $this->signatures()
            ->whereIn('status', self::approvalStartedSignatureStatuses())
            ->exists();
    }

    public function isApprovalLocked(): bool
    {
        return in_array($this->approval_status, [self::APPROVAL_APPROVED, self::APPROVAL_REJECTED], true)
            || $this->hasApprovalStarted();
    }

    public function canChangeItemSource(): bool
    {
        return $this->termin_type === 'termin_1'
            && $this->quality_control_status === 'pending'
            && ! $this->isApprovalLocked();
    }

    public function activeSignature(): HasOne
    {
        return $this->hasOne(LhppBastSignature::class)
            ->where('status', LhppBastSignature::STATUS_PENDING)
            ->orderBy('step_order');
    }

    public function garansi(): HasOne
    {
        return $this->hasOne(Garansi::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function approvalProgressPercent(): int
    {
        $signatures = $this->approvalSignatureCollection();
        $total = $signatures->count();

        if ($total === 0) {
            return 0;
        }

        $completed = $signatures
            ->filter(fn (LhppBastSignature $signature): bool => $signature->isSigned() || $signature->isSkipped())
            ->count();

        return (int) round(($completed / $total) * 100);
    }

    public function approvalSignedCount(): int
    {
        return $this->approvalSignatureCollection()
            ->filter(fn (LhppBastSignature $signature): bool => $signature->isSigned())
            ->count();
    }

    public function approvalStepCount(): int
    {
        return $this->approvalSignatureCollection()->count();
    }

    public function approvalCompleted(): bool
    {
        $signatures = $this->approvalSignatureCollection();

        return $signatures->isNotEmpty()
            && $signatures->every(
                fn (LhppBastSignature $signature): bool => $signature->isSigned() || $signature->isSkipped()
            );
    }

    public function latestActiveApprovalLink(): ?string
    {
        return $this->currentActiveSignature()?->approvalUrl();
    }

    public function finalSignedDocumentSignature(): ?LhppBastSignature
    {
        return $this->approvalSignatureCollection()->first(function (LhppBastSignature $signature): bool {
            return $signature->role_key === 'dirops' && $signature->hasUploadedSignedDocument();
        });
    }

    public function hasFinalSignedDocument(): bool
    {
        return $this->finalSignedDocumentSignature() !== null;
    }

    private function currentActiveSignature(): ?LhppBastSignature
    {
        if ($this->relationLoaded('activeSignature') && $this->activeSignature) {
            return $this->activeSignature;
        }

        if ($this->relationLoaded('signatures')) {
            return $this->signatures->first(
                fn (LhppBastSignature $signature): bool => $signature->isPending()
            );
        }

        return $this->activeSignature()->first();
    }

    /**
     * @return Collection<int, LhppBastSignature>
     */
    private function approvalSignatureCollection()
    {
        if ($this->relationLoaded('signatures')) {
            return $this->signatures;
        }

        return $this->signatures()->get();
    }
}
