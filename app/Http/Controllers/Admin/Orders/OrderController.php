<?php

namespace App\Http\Controllers\Admin\Orders;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Http\Controllers\Admin\WorkshopEfficiencyController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Orders\CheckOrderUniquenessRequest;
use App\Http\Requests\Admin\Orders\StoreOrderRequest;
use App\Http\Requests\Admin\Orders\UpdateOrderPriorityRequest;
use App\Http\Requests\Admin\Orders\UpdateOrderRequest;
use App\Http\Requests\Admin\Orders\UpdateOrderUserNoteRequest;
use App\Models\Order;
use App\Models\OrderWorkshop;
use App\Models\OutlineAgreement;
use App\Models\UnitWork;
use App\Models\User;
use App\Models\WorkshopHandover;
use App\Services\BengkelTasks\WorkshopOrderTaskSyncer;
use App\Services\Orders\OrderDeletionService;
use App\Support\AdminMenuRegistry;
use App\Support\RecentApprovalSignatureResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderDeletionService $orderDeletionService,
        private readonly WorkshopOrderTaskSyncer $workshopOrderTaskSyncer,
    ) {}

    /**
     * Pengecekan cepat (read-only) apakah nomor order / notifikasi sudah dipakai, untuk label di modal order.
     * Validasi unique pada Store/UpdateOrderRequest tetap menjadi penjaga utama.
     */
    public function checkUnique(CheckOrderUniquenessRequest $request): JsonResponse
    {
        $field = (string) $request->validated('field');
        $value = trim((string) $request->validated('value'));
        $ignore = trim((string) $request->validated('ignore'));

        $fallbackIgnoreId = Order::extractFallbackRouteId($ignore);

        $existing = Order::query()
            ->where($field, $value)
            ->when($ignore !== '', function ($query) use ($ignore, $fallbackIgnoreId): void {
                if ($fallbackIgnoreId !== null) {
                    $query->whereKeyNot($fallbackIgnoreId);
                } else {
                    $query->where('nomor_order', '!=', $ignore);
                }
            })
            ->first(['id', 'nomor_order']);

        $message = null;

        if ($existing) {
            $message = $field === 'nomor_order'
                ? 'Nomor order ini sudah dibuat.'
                : sprintf('Nomor notifikasi ini sudah dipakai pada order %s.', $existing->nomor_order);
        }

        return response()->json([
            'exists' => $existing !== null,
            'message' => $message,
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $documentStatus = trim((string) $request->string('document_status'));
        $perPage = 10;
        $orders = Order::query()
            ->with([
                'creator:id,name',
                'documents:id,order_id,jenis_dokumen',
                'scopeOfWork:id,order_id',
                'latestHpp',
                'initialWork:id,order_id,outline_agreement_id,nomor_initial_work,kepada_yth,perihal,tanggal_initial_work,functional_location,scope_pekerjaan,qty,stn,keterangan,keterangan_pekerjaan',
                'initialWork.signatures:id,initial_work_id,role_key,role_label,acting_as_label,signer_user_id,signer_name,status,token_encrypted,token_expires_at,signed_at,delegated_from_user_id,delegated_from_name,delegation_reason',
                'initialWork.signatures.signer:id,name,email,nomor_hp',
            ])
            ->withCount('scrapMaterialUsages')
            ->withSum('scrapMaterialUsages', 'berat_kg')
            ->search($search)
            ->when($documentStatus === 'complete', function ($query): void {
                $query
                    ->whereHas('documents', fn ($documentQuery) => $documentQuery->where('jenis_dokumen', 'abnormalitas'))
                    ->whereHas('documents', fn ($documentQuery) => $documentQuery->where('jenis_dokumen', 'gambar_teknik'))
                    ->whereHas('scopeOfWork');
            })
            ->when($documentStatus === 'incomplete', function ($query): void {
                $query->where(function ($incompleteQuery): void {
                    $incompleteQuery
                        ->whereDoesntHave('documents', fn ($documentQuery) => $documentQuery->where('jenis_dokumen', 'abnormalitas'))
                        ->orWhereDoesntHave('documents', fn ($documentQuery) => $documentQuery->where('jenis_dokumen', 'gambar_teknik'))
                        ->orWhereDoesntHave('scopeOfWork');
                });
            })
            ->where('catatan_status', '!=', OrderUserNoteStatus::ApprovedWorkshop->value)
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'search' => $search,
            'selectedDocumentStatus' => $documentStatus,
            'unitKerjaOptions' => Order::query()
                ->select('unit_kerja')
                ->whereNotNull('unit_kerja')
                ->distinct()
                ->orderBy('unit_kerja')
                ->pluck('unit_kerja'),
            'structureUnitOptions' => $this->structureUnitOptions(),
            'userNoteStatusOptions' => OrderUserNoteStatus::options(),
            'userNoteDetailOptions' => Order::userNoteDetailOptions(),
            'initialWorkPreviewNumber' => InitialWorkController::previewDocumentNumber(),
            'initialWorkOutlineAgreementOptions' => OutlineAgreement::query()
                ->with(['unitWork:id,name,department_id', 'unitWork.department:id,name'])
                ->where('status', OutlineAgreement::STATUS_ACTIVE)
                ->orderBy('nomor_oa')
                ->get(['id', 'nomor_oa', 'unit_work_id', 'jenis_kontrak', 'nama_kontrak']),
            'approvalReassignmentUsers' => User::query()
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'nomor_hp']),
            ...WorkshopEfficiencyController::calculatorModalViewData($request->user()),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('admin.orders.create', $this->formData(new Order([
            'tanggal_order' => now(),
            'target_selesai' => now()->addWeek(),
        ])));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreOrderRequest $request): RedirectResponse
    {
        $order = DB::transaction(function () use ($request): Order {
            $payload = $request->validated();
            if ($request->has('exclude_from_efficiency')) {
                $payload['exclude_from_efficiency'] = $request->boolean('exclude_from_efficiency');
            }

            $order = Order::create([
                ...$payload,
                'created_by' => $request->user()?->id,
            ]);

            $this->workshopOrderTaskSyncer->ensureWorkshopLifecycle($order);

            return $order;
        });

        $redirect = redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Order pekerjaan berhasil dibuat.');

        if ($order->catatan_status === OrderUserNoteStatus::ApprovedWorkshopJasa
            && ! $order->exclude_from_efficiency
            && AdminMenuRegistry::canAccess($request->user(), AdminMenuRegistry::MENU_EFISIENSI_MATERIAL_BEKAS)) {
            $redirect->with(
                'efficiency_prompt_order',
                $order->buildEfficiencyModalPayload('jasa', route('admin.orders.show', $order, false)),
            );
        }

        return $redirect;
    }

    /**
     * Display the specified resource.
     */
    public function show(Order $order): View
    {
        $order->load(['creator', 'documents.uploader', 'scopeOfWork.creator', 'orderWorkshop'])
            ->loadCount('scrapMaterialUsages')
            ->loadSum('scrapMaterialUsages', 'berat_kg');

        $documentMap = $order->documents
            ->filter(fn ($document) => in_array($document->jenis_dokumen->value, ['abnormalitas', 'gambar_teknik'], true))
            ->keyBy(fn ($document) => $document->jenis_dokumen->value);

        return view('admin.orders.show', [
            'order' => $order,
            'documentMap' => $documentMap,
            'scopeOfWork' => $order->scopeOfWork,
            'efficiencyContext' => $order->catatan_status === OrderUserNoteStatus::ApprovedWorkshop ? 'bengkel' : 'jasa',
            'recentSignatureDataUrl' => app(RecentApprovalSignatureResolver::class)
                ->latestFullSignatureForUser(request()->user()),
            ...WorkshopEfficiencyController::calculatorModalViewData(request()->user()),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Order $order): View
    {
        return view('admin.orders.edit', $this->formData($order));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateOrderRequest $request, Order $order): RedirectResponse
    {
        $previousStatus = $order->catatan_status?->value;
        $markedAsMaterialService = false;

        DB::transaction(function () use ($request, $order, &$markedAsMaterialService): void {
            $validated = $request->validated();
            $orderAttributes = collect($validated)->except(['pic_user', 'pelayanan_material'])->all();
            if ($request->has('exclude_from_efficiency')) {
                $orderAttributes['exclude_from_efficiency'] = $request->boolean('exclude_from_efficiency');
            } else {
                unset($orderAttributes['exclude_from_efficiency']);
            }

            $order->update($orderAttributes);
            $workshop = $this->workshopOrderTaskSyncer->ensureWorkshopLifecycle($order->fresh() ?: $order);
            if ($workshop && array_key_exists('pic_user', $validated)) {
                $workshop->update(['pic_user' => $validated['pic_user']]);
            }
            if ($workshop && ($validated['pelayanan_material'] ?? null) !== null) {
                $markedAsMaterialService = $this->syncMaterialService($order, $workshop, $request->boolean('pelayanan_material'));
            }
        });

        $order->refresh()->load('orderWorkshop');

        $shouldPromptEfficiency = $previousStatus !== OrderUserNoteStatus::ApprovedWorkshopJasa->value
            && $order->catatan_status === OrderUserNoteStatus::ApprovedWorkshopJasa
            && ! $order->exclude_from_efficiency
            && ! $order->scrapMaterialUsages()->exists()
            && AdminMenuRegistry::canAccess($request->user(), AdminMenuRegistry::MENU_EFISIENSI_MATERIAL_BEKAS);

        if ($order->isWorkshopOrder()) {
            $workshopParams = array_filter([
                'search' => $order->nomor_order,
                'tab' => $markedAsMaterialService ? 'history' : null,
            ]);
            $redirect = redirect()
                ->route('admin.orders.workshop.index', $workshopParams)
                ->with('status', $markedAsMaterialService
                    ? 'Order ditandai Pelayanan Material dan langsung masuk Riwayat tanpa Serah Terima.'
                    : 'Order pekerjaan berhasil diperbarui.');

            if ($shouldPromptEfficiency) {
                $redirect->with(
                    'efficiency_prompt_order',
                    $order->buildEfficiencyModalPayload('jasa', route('admin.orders.workshop.index', $workshopParams, false)),
                );
            }

            return $redirect;
        }

        $redirect = redirect()
            ->route('admin.orders.show', $order)
            ->with('status', 'Order pekerjaan berhasil diperbarui.');

        if ($shouldPromptEfficiency) {
            $redirect->with(
                'efficiency_prompt_order',
                $order->buildEfficiencyModalPayload('jasa', route('admin.orders.show', $order, false)),
            );
        }

        return $redirect;
    }

    /**
     * Terapkan / cabut penanda Pelayanan Material pada order bengkel (dipanggil di dalam transaction).
     *
     * @return bool true bila order baru saja ditandai Pelayanan Material.
     */
    private function syncMaterialService(Order $order, OrderWorkshop $workshop, bool $enabled): bool
    {
        $locked = OrderWorkshop::query()->whereKey($workshop->getKey())->lockForUpdate()->firstOrFail();

        if ($enabled === $locked->legacyCompleted()) {
            return false;
        }

        if (! $enabled) {
            // Kembali ke alur normal; status progres tidak diubah.
            $locked->forceFill(['legacy_completed_at' => null])->save();

            return false;
        }

        if (WorkshopHandover::query()->where('order_id', $order->getKey())->lockForUpdate()->exists()) {
            throw ValidationException::withMessages([
                'pelayanan_material' => 'Order ini sudah memiliki dokumen Serah Terima sehingga tidak dapat ditandai Pelayanan Material.',
            ]);
        }

        $locked->forceFill([
            'progress_status' => OrderWorkshop::PROGRESS_DONE,
            'legacy_completed_at' => now(),
        ])->save();
        $this->workshopOrderTaskSyncer->syncProgress($order, $locked);

        return true;
    }

    /**
     * Update the priority only.
     */
    public function updatePriority(UpdateOrderPriorityRequest $request, Order $order): JsonResponse
    {
        $order->update([
            'prioritas' => $request->validated('prioritas'),
        ]);

        return response()->json([
            'message' => 'Prioritas order berhasil diperbarui.',
            'order' => [
                'nomor_order' => $order->nomor_order,
                'prioritas' => $order->prioritas,
                'prioritas_label' => $order->priorityLabel(),
            ],
        ]);
    }

    /**
     * Update the user note status and note.
     */
    public function updateUserNote(UpdateOrderUserNoteRequest $request, Order $order): JsonResponse
    {
        $previousStatus = $order->catatan_status?->value;

        DB::transaction(function () use ($request, $order): void {
            $order->update([
                'catatan_status' => $request->validated('catatan_status'),
                'catatan' => $request->validated('catatan'),
            ]);

            $this->workshopOrderTaskSyncer->ensureWorkshopLifecycle($order->fresh() ?: $order);
        });

        $order->refresh();

        $shouldPromptEfficiency = $previousStatus !== OrderUserNoteStatus::ApprovedWorkshopJasa->value
            && $order->catatan_status === OrderUserNoteStatus::ApprovedWorkshopJasa
            && ! $order->exclude_from_efficiency
            && ! $order->scrapMaterialUsages()->exists()
            && AdminMenuRegistry::canAccess($request->user(), AdminMenuRegistry::MENU_EFISIENSI_MATERIAL_BEKAS);

        return response()->json([
            'message' => 'Catatan user berhasil diperbarui.',
            'order' => [
                'nomor_order' => $order->nomor_order,
                'catatan_status' => $order->catatan_status?->value,
                'catatan_status_label' => $order->catatan_status?->label(),
                'catatan' => $order->catatan,
            ],
            'efficiency_prompt_order' => $shouldPromptEfficiency
                ? $order->buildEfficiencyModalPayload('jasa', route('admin.orders.index', [], false))
                : null,
        ]);
    }

    /**
     * Tandai / cabut penanda "Material Baru (Tanpa Efisiensi)" pada sebuah order.
     */
    public function updateEfficiencyExclusion(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        $request->validate([
            'exclude_from_efficiency' => ['required', 'boolean'],
        ]);

        $order->update([
            'exclude_from_efficiency' => $request->boolean('exclude_from_efficiency'),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'exclude_from_efficiency' => (bool) $order->exclude_from_efficiency,
                'order_id' => $order->id,
            ]);
        }

        return back()->with('status', 'Pengaturan efisiensi order berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Order $order): RedirectResponse
    {
        $order->loadMissing('orderWorkshop');
        $isWorkshopOrder = $order->isWorkshopOrder();
        $this->orderDeletionService->delete($order);

        return redirect()
            ->route($isWorkshopOrder ? 'admin.orders.workshop.index' : 'admin.orders.index')
            ->with('status', 'Order pekerjaan berhasil dihapus.');
    }

    /**
     * Build the shared form data.
     *
     * @return array<string, mixed>
     */
    private function formData(Order $order): array
    {
        return [
            'order' => $order,
            'priorityOptions' => Order::priorityOptions(),
            'structureUnitOptions' => $this->structureUnitOptions(),
        ];
    }

    /**
     * @return Collection<int, UnitWork>
     */
    private function structureUnitOptions(): Collection
    {
        return UnitWork::query()
            ->with([
                'seniorManager:id,name',
                'sections:id,unit_work_id,name,manager_id',
                'sections.manager:id,name',
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'senior_manager_id']);
    }
}
