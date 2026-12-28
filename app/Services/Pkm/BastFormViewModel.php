<?php

namespace App\Services\Pkm;

use App\Models\Hpp;
use App\Models\LhppBast;
use App\Models\LhppBastImage;
use App\Models\Order;
use App\Support\ApprovalFlowSignerPreview;
use App\Support\BastApprovalFlow;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BastFormViewModel
{
    public function __construct(
        private readonly BastItemSnapshotService $bastItemSnapshotService,
        private readonly BastCalculationService $calculationService,
        private readonly ApprovalFlowSignerPreview $approvalFlowSignerPreview,
    ) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function buildFormView(
        Request $request,
        ?LhppBast $lhpp,
        array $meta,
        string $terminType,
        ?LhppBast $parentLhpp = null
    ): View {
        $lhpp?->loadMissing(['images', 'hpp', 'vendorSection', 'parentLhppBast.hpp', 'parentLhppBast.images', 'parentLhppBast.vendorSection']);
        $parentLhpp?->loadMissing(['images', 'hpp', 'vendorSection']);

        $sourceLhpp = $lhpp ?? $parentLhpp;
        $currentOrder = $sourceLhpp?->order ? $this->loadOrderWithRelations($sourceLhpp->order) : null;
        $orders = $currentOrder ? collect([$currentOrder]) : $this->eligibleOrders();

        $orderOptions = $orders
            ->filter()
            ->unique('id')
            ->map(fn (Order $order): array => $this->mapOrderOption($order))
            ->values();

        $selectedOrder = trim((string) old(
            'nomor_order',
            $currentOrder?->nomor_order
                ?? ($request->string('order')->toString() !== '' ? $request->string('order')->toString() : '')
        ));

        if ($selectedOrder === '' || ! $orderOptions->firstWhere('nomor_order', $selectedOrder)) {
            $selectedOrder = (string) ($orderOptions->first()['nomor_order'] ?? '');
        }
        $selectedOrderModel = $orders->firstWhere('nomor_order', $selectedOrder);

        $contractCatalog = $this->calculationService->resolveContractCatalog();

        $tipePekerjaanOptions = LhppBast::tipePekerjaanOptions();
        $selectedTipePekerjaan = old('tipe_pekerjaan');

        if ($selectedTipePekerjaan === null) {
            if (filled($lhpp?->tipe_pekerjaan)) {
                $currentTipe = (string) $lhpp->tipe_pekerjaan;
                $currentSectionName = (string) ($lhpp->vendorSection?->name ?? '');

                if (($meta['isFormLocked'] ?? false) || array_key_exists($currentTipe, $tipePekerjaanOptions)) {
                    $selectedTipePekerjaan = $currentTipe;
                } elseif ($currentSectionName !== '' && array_key_exists($currentSectionName, $tipePekerjaanOptions)) {
                    $selectedTipePekerjaan = $currentSectionName;
                } else {
                    $selectedTipePekerjaan = '';
                }
            } elseif ($parentLhpp !== null) {
                $parentTipe = (string) ($parentLhpp->tipe_pekerjaan ?? '');
                $parentSectionName = (string) ($parentLhpp->vendorSection?->name ?? '');

                if ($parentTipe !== '' && array_key_exists($parentTipe, $tipePekerjaanOptions)) {
                    $selectedTipePekerjaan = $parentTipe;
                } elseif ($parentSectionName !== '' && array_key_exists($parentSectionName, $tipePekerjaanOptions)) {
                    $selectedTipePekerjaan = $parentSectionName;
                } else {
                    $selectedTipePekerjaan = '';
                }
            } else {
                $selectedTipePekerjaan = '';
            }
        }

        $approvalSignerPreview = $this->approvalFlowSignerPreview
            ->bastPreviewPayload($orders, $tipePekerjaanOptions, $lhpp);

        $isWithoutWarranty = $terminType === 'termin_1'
            && (int) ($selectedOrderModel?->garansi?->garansi_months ?? $lhpp?->garansi?->garansi_months ?? -1) === 0;
        $itemSource = $terminType === 'termin_2'
            ? ($parentLhpp?->item_source ?? LhppBast::ITEM_SOURCE_MANUAL)
            : $this->calculationService->normalizeItemSource(old(
                'item_source',
                $lhpp?->item_source ?? LhppBast::ITEM_SOURCE_HPP_SNAPSHOT
            ));
        $itemSourceLocked = $terminType === 'termin_2'
            || ($lhpp !== null && ! $lhpp->canChangeItemSource());

        if ($terminType === 'termin_2' && $parentLhpp) {
            $calculation = $this->bastItemSnapshotService->fromParentBast($parentLhpp);
        } elseif ($itemSource === LhppBast::ITEM_SOURCE_HPP_SNAPSHOT) {
            $sourceHpp = $lhpp?->hpp ?: $selectedOrderModel?->latestApprovedHpp;
            $calculation = $sourceHpp
                ? $this->bastItemSnapshotService->fromApprovedHpp($sourceHpp, $isWithoutWarranty)
                : $this->calculationService->calculateRows([], [], false, $isWithoutWarranty);
        } else {
            $emptyRow = [
                'contract_item_id' => null,
                'jenis_item' => '',
                'kategori_item' => '',
                'name' => '',
                'volume' => '',
                'unit' => '',
                'unit_price_raw' => '',
                'unit_price' => '',
                'amount' => '0.00',
                'amount_display' => '0',
            ];
            $materialRows = collect(old('material_rows', $lhpp?->material_items ?? [$emptyRow]))
                ->map(fn (array $row): array => $this->calculationService->enrichLhppItemRow($row, $contractCatalog))
                ->values();
            $serviceRows = collect(old('service_rows', $lhpp?->service_items ?? [$emptyRow]))
                ->map(fn (array $row): array => $this->calculationService->enrichLhppItemRow($row, $contractCatalog))
                ->values();

            try {
                $calculation = $this->calculationService->calculateRows(
                    $materialRows->all(),
                    $serviceRows->all(),
                    false,
                    $isWithoutWarranty,
                );
            } catch (ValidationException) {
                $calculation = $this->calculationService->calculateRows([], [], false, $isWithoutWarranty);
            }

            if ($calculation['material_rows'] === []) {
                $calculation['material_rows'] = $materialRows->all();
            }
            if ($calculation['service_rows'] === []) {
                $calculation['service_rows'] = $serviceRows->all();
            }
        }

        return view('dashboards.pkm', [
            'pageTitle' => $meta['pageTitle'],
            'pageDescription' => $meta['pageDescription'],
            'bastOrderOptions' => $orderOptions,
            'selectedBastOrder' => $selectedOrder,
            'selectedThreshold' => old('approval_threshold', $lhpp?->approval_threshold ?? $this->calculationService->resolveThresholdFromTotals($terminType, $calculation['totals'], $isWithoutWarranty)),
            'selectedApprovalFlow' => array_values((array) old('approval_flow', $lhpp?->approval_flow ?? [])),
            'approvalFlowMatrix' => BastApprovalFlow::flowMatrix($terminType),
            'selectedTipePekerjaan' => $selectedTipePekerjaan,
            'tipePekerjaanOptions' => $tipePekerjaanOptions,
            'approvalSignerPreview' => $approvalSignerPreview,
            'bastDate' => old('tanggal_bast', optional($lhpp?->tanggal_bast)->format('Y-m-d') ?? now()->format('Y-m-d')),
            'tanggalMulaiPekerjaan' => old('tanggal_mulai_pekerjaan', optional($lhpp?->tanggal_mulai_pekerjaan)->format('Y-m-d') ?? optional($parentLhpp?->tanggal_mulai_pekerjaan)->format('Y-m-d')),
            'tanggalSelesaiPekerjaan' => old('tanggal_selesai_pekerjaan', optional($lhpp?->tanggal_selesai_pekerjaan)->format('Y-m-d') ?? optional($parentLhpp?->tanggal_selesai_pekerjaan)->format('Y-m-d')),
            'useFixedWorkDates' => (bool) ($lhpp || $parentLhpp),
            'existingImages' => $this->buildExistingImageList($lhpp, $parentLhpp, $isWithoutWarranty)->all(),
            'existingAttachment' => filled($lhpp?->attachment_pdf_path) ? [
                'name' => $lhpp->attachment_pdf_original_name ?: basename((string) $lhpp->attachment_pdf_path),
                'size' => $lhpp->attachment_pdf_size,
            ] : null,
            'initialMaterialRows' => $calculation['material_rows'],
            'initialServiceRows' => $calculation['service_rows'],
            'initialCalculation' => $calculation['totals'],
            'contractCatalog' => $contractCatalog,
            'formTitle' => $meta['formTitle'],
            'formAction' => $meta['formAction'],
            'formMethod' => $meta['formMethod'],
            'submitLabel' => $meta['submitLabel'],
            'terminType' => $terminType,
            'terminLabel' => $terminType === 'termin_2' ? 'Termin 2' : 'Termin 1',
            'documentNo' => $lhpp?->document_no ?: ($terminType === 'termin_2' ? $parentLhpp?->document_no : null),
            'isWithoutWarranty' => $isWithoutWarranty,
            'itemSource' => $itemSource,
            'itemSourceLocked' => $itemSourceLocked,
            'isFormLocked' => (bool) ($meta['isFormLocked'] ?? false),
        ]);
    }

    public function eligibleOrders(?int $exceptOrderId = null): Collection
    {
        $existingOrderIds = LhppBast::query()
            ->where('termin_type', 'termin_1')
            ->when($exceptOrderId !== null, fn ($query) => $query->where('order_id', '!=', $exceptOrderId))
            ->pluck('order_id');

        return Order::query()
            ->with([
                'latestApprovedHpp' => fn ($query) => $query->select([
                    'hpps.id',
                    'hpps.order_id',
                    'hpps.outline_agreement_id',
                    'hpps.approval_case',
                    'hpps.total_keseluruhan',
                    'hpps.item_groups',
                ]),
                'purchaseOrder:id,order_id,hpp_id,purchase_order_number,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,created_at,updated_at',
                'initialWork:id,order_id,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,created_at,updated_at',
                'garansi:id,order_id,garansi_months',
            ])
            ->where(function ($query): void {
                $query
                    ->whereHas('purchaseOrder', function ($purchaseOrderQuery): void {
                        $purchaseOrderQuery
                            ->whereNotNull('purchase_order_number')
                            ->whereRaw("TRIM(purchase_order_number) <> ''")
                            ->where('progress_pekerjaan', 100);
                    })
                    ->orWhereHas('initialWork', function ($initialWorkQuery): void {
                        $initialWorkQuery->where('progress_pekerjaan', 100);
                    });
            })
            ->whereHas('latestApprovedHpp')
            ->whereHas('garansi')
            ->when($existingOrderIds->isNotEmpty(), fn ($query) => $query->whereNotIn('id', $existingOrderIds))
            ->latest('id')
            ->get([
                'id',
                'nomor_order',
                'notifikasi',
                'nama_pekerjaan',
                'unit_kerja',
                'seksi',
            ]);
    }

    public function resolveEligibleOrder(mixed $nomorOrder, ?int $exceptOrderId = null): ?Order
    {
        return $this->eligibleOrders($exceptOrderId)->firstWhere('nomor_order', trim((string) $nomorOrder));
    }

    public function loadOrderWithRelations(?Order $order): ?Order
    {
        if (! $order) {
            return null;
        }

        return $order->loadMissing([
            'latestApprovedHpp' => fn ($query) => $query->select([
                'hpps.id',
                'hpps.order_id',
                'hpps.outline_agreement_id',
                'hpps.approval_case',
                'hpps.total_keseluruhan',
                'hpps.item_groups',
            ]),
            'purchaseOrder:id,order_id,hpp_id,purchase_order_number,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,created_at,updated_at',
            'initialWork:id,order_id,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,created_at,updated_at',
            'garansi:id,order_id,garansi_months',
        ]);
    }

    public function mapOrderOption(Order $order): array
    {
        $jobSource = $this->resolveJobSource($order);
        $approvedHpp = $order->latestApprovedHpp;
        $isWithoutWarranty = (int) ($order->garansi?->garansi_months ?? -1) === 0;
        $hppSnapshot = $approvedHpp
            ? $this->bastItemSnapshotService->fromApprovedHpp($approvedHpp, $isWithoutWarranty)
            : ['material_rows' => [], 'service_rows' => []];

        return [
            'nomor_order' => (string) $order->nomor_order,
            'notifikasi' => (string) ($order->notifikasi ?? ''),
            'deskripsi_pekerjaan' => (string) ($order->nama_pekerjaan ?? ''),
            'unit_kerja_peminta' => (string) ($order->seksi ?: $order->unit_kerja ?: ''),
            'unit_kerja' => (string) ($order->unit_kerja ?? ''),
            'seksi' => (string) ($order->seksi ?? ''),
            'purchase_order_number' => (string) ($order->purchaseOrder?->purchase_order_number ?? ''),
            'nilai_ece' => (string) ($approvedHpp?->total_keseluruhan ?? '0.00'),
            'hpp_id' => $approvedHpp?->id,
            'has_approved_hpp' => $approvedHpp !== null,
            'hpp_total' => (string) ($approvedHpp?->total_keseluruhan ?? '0.00'),
            'garansi_months' => $order->garansi?->garansi_months,
            'hpp_material_rows' => $hppSnapshot['material_rows'],
            'hpp_service_rows' => $hppSnapshot['service_rows'],
            'tanggal_mulai_pekerjaan' => $this->formatOptionalDate($this->resolveJobStartDate($jobSource)),
            'tanggal_selesai_pekerjaan' => $this->formatOptionalDate($this->resolveJobFinishDate($jobSource)),
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    public function buildRowsFromHpp(?Hpp $hpp, string $type): array
    {
        if (! $hpp || ! is_array($hpp->item_groups)) {
            return [];
        }

        $snapshot = $this->bastItemSnapshotService->fromApprovedHpp($hpp, false);

        return $type === 'service' ? $snapshot['service_rows'] : $snapshot['material_rows'];
    }

    public function buildExistingImageList(
        ?LhppBast $lhpp,
        ?LhppBast $parentLhpp = null,
        bool $isWithoutWarranty = false
    ): Collection {
        $parentImages = collect($parentLhpp?->images ?? [])
            ->map(fn (LhppBastImage $image): array => [
                'name' => $image->file_name ?: basename((string) $image->file_path),
                'url' => $image->file_path ? Storage::disk('public')->url($image->file_path) : null,
                'source' => $isWithoutWarranty ? 'BAST/LHPP' : 'Termin 1',
            ]);

        $ownImages = collect($lhpp?->images ?? [])
            ->map(fn (LhppBastImage $image): array => [
                'name' => $image->file_name ?: basename((string) $image->file_path),
                'url' => $image->file_path ? Storage::disk('public')->url($image->file_path) : null,
                'source' => ($lhpp?->termin_type === 'termin_2')
                    ? 'Tambahan Termin 2'
                    : ($isWithoutWarranty ? 'BAST/LHPP' : 'Termin 1'),
            ]);

        return $parentImages
            ->concat($ownImages)
            ->unique(fn (array $image): string => (string) ($image['url'] ?? $image['name']))
            ->values();
    }

    public function resolveJobSource(Order $order): mixed
    {
        $purchaseOrder = $order->purchaseOrder;

        if ($purchaseOrder && filled($purchaseOrder->purchase_order_number)) {
            return $purchaseOrder;
        }

        return $order->initialWork ?: $purchaseOrder;
    }

    public function resolveJobStartDate(mixed $jobSource): mixed
    {
        if (! $jobSource) {
            return null;
        }

        if ($jobSource->tanggal_mulai_pekerjaan) {
            return $jobSource->tanggal_mulai_pekerjaan;
        }

        return (int) ($jobSource->progress_pekerjaan ?? 0) >= 11
            ? $jobSource->created_at
            : null;
    }

    public function resolveJobFinishDate(mixed $jobSource): mixed
    {
        if (! $jobSource) {
            return null;
        }

        if ($jobSource->tanggal_selesai_pekerjaan) {
            return $jobSource->tanggal_selesai_pekerjaan;
        }

        return (int) ($jobSource->progress_pekerjaan ?? 0) >= 100
            ? $jobSource->updated_at
            : null;
    }

    public function formatOptionalDate(mixed $date): string
    {
        if (! $date) {
            return '';
        }

        if (method_exists($date, 'format')) {
            return $date->format('Y-m-d');
        }

        return (string) $date;
    }
}
