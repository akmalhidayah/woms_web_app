<?php

namespace App\Http\Controllers\Pkm;

use App\Domain\Orders\Enums\OrderDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pkm\UpdateJobWaitingRequest;
use App\Models\Hpp;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Services\Orders\OrderDocumentService;
use App\Support\PdfMergeService;
use App\Support\PkmJobWaitingQuery;
use App\Support\PrivateDocumentStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class JobWaitingController extends Controller
{
    public function __construct(
        private readonly OrderDocumentService $documentService,
    ) {}

    public function index(Request $request): View
    {
        try {
            $selectedPriority = trim((string) $request->string('priority'));
            $search = trim((string) $request->string('search'));

            $priorityMap = [
                'Emergency' => [Order::PRIORITY_URGENT, Order::PRIORITY_HIGH],
                'High' => [Order::PRIORITY_MEDIUM],
                'Medium' => [Order::PRIORITY_LOW],
            ];

            $notifications = PkmJobWaitingQuery::query()
                ->with([
                    'documents',
                    'scopeOfWork',
                    'garansi:id,order_id,garansi_months',
                    'initialWork:id,order_id,nomor_initial_work,tanggal_initial_work,target_penyelesaian,progress_pekerjaan,tanggal_mulai_pekerjaan,tanggal_selesai_pekerjaan,vendor_note,admin_note,created_at',
                    'lhppBasts:id,order_id,termin_type',
                    'lhppBasts.lpjPpl:id,lhpp_bast_id',
                    'latestHpp' => fn ($query) => $query->select([
                        'hpps.id',
                        'hpps.order_id',
                        'hpps.nomor_order',
                    ]),
                    'latestPurchaseOrder' => fn ($query) => $query->select([
                        'purchase_orders.id',
                        'purchase_orders.order_id',
                        'purchase_orders.hpp_id',
                        'purchase_orders.purchase_order_number',
                        'purchase_orders.target_penyelesaian',
                        'purchase_orders.approval_target',
                        'purchase_orders.approve_manager',
                        'purchase_orders.progress_pekerjaan',
                        'purchase_orders.tanggal_mulai_pekerjaan',
                        'purchase_orders.tanggal_selesai_pekerjaan',
                        'purchase_orders.vendor_note',
                        'purchase_orders.admin_note',
                        'purchase_orders.po_document_path',
                        'purchase_orders.created_at',
                        'purchase_orders.updated_at',
                    ]),
                ])
                ->when($selectedPriority !== '' && isset($priorityMap[$selectedPriority]), function (Builder $query) use ($priorityMap, $selectedPriority): void {
                    $mappedPriorities = $priorityMap[$selectedPriority];

                    if (is_array($mappedPriorities)) {
                        $query->whereIn('prioritas', $mappedPriorities);

                        return;
                    }

                    $query->where('prioritas', $mappedPriorities);
                })
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $builder) use ($search): void {
                        $builder
                            ->where('nomor_order', 'like', "%{$search}%")
                            ->orWhere('notifikasi', 'like', "%{$search}%")
                            ->orWhere('nama_pekerjaan', 'like', "%{$search}%")
                            ->orWhere('unit_kerja', 'like', "%{$search}%")
                            ->orWhere('seksi', 'like', "%{$search}%");
                    });
                })
                ->orderByRaw('
                    CASE
                        WHEN prioritas IN (?, ?) THEN 1
                        WHEN prioritas = ? THEN 2
                        WHEN prioritas = ? THEN 3
                        ELSE 4
                    END ASC
                ', [
                    Order::PRIORITY_URGENT,
                    Order::PRIORITY_HIGH,
                    Order::PRIORITY_MEDIUM,
                    Order::PRIORITY_LOW,
                ])
                ->orderByRaw('
                    COALESCE(
                        (
                            SELECT purchase_orders.updated_at
                            FROM purchase_orders
                            WHERE purchase_orders.order_id = orders.id
                            ORDER BY purchase_orders.id DESC
                            LIMIT 1
                        ),
                        (
                            SELECT purchase_orders.created_at
                            FROM purchase_orders
                            WHERE purchase_orders.order_id = orders.id
                            ORDER BY purchase_orders.id DESC
                            LIMIT 1
                        ),
                        (
                            SELECT initial_works.tanggal_initial_work
                            FROM initial_works
                            WHERE initial_works.order_id = orders.id
                            ORDER BY initial_works.id DESC
                            LIMIT 1
                        ),
                        (
                            SELECT initial_works.created_at
                            FROM initial_works
                            WHERE initial_works.order_id = orders.id
                            ORDER BY initial_works.id DESC
                            LIMIT 1
                        ),
                        orders.created_at
                    ) ASC
                ')
                ->orderBy('id')
                ->paginate(20)
                ->withQueryString();

            $notifications->setCollection(
                $notifications->getCollection()->map(fn (Order $order) => $this->mapNotification($order))
            );

            return view('dashboards.pkm', [
                'pageTitle' => 'List Pekerjaan',
                'pageDescription' => 'Daftar pekerjaan PKM yang menunggu tindak lanjut vendor.',
                'notifications' => $notifications,
                'selectedPriority' => $selectedPriority,
                'search' => $search,
            ]);
        } catch (Throwable $exception) {
            Log::error('Failed to load PKM job waiting page.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat memuat daftar pekerjaan PKM.');
        }
    }

    public function update(UpdateJobWaitingRequest $request, Order $order): RedirectResponse
    {
        try {
            $order->loadMissing(['purchaseOrder', 'initialWork']);

            $purchaseOrder = $order->purchaseOrder;
            $initialWork = $order->initialWork;
            $usesInitialWorkFlow = ! (
                $purchaseOrder
                && $purchaseOrder->approve_manager
                && filled($purchaseOrder->purchase_order_number)
            )
                && in_array($order->prioritas, [Order::PRIORITY_URGENT, Order::PRIORITY_HIGH], true)
                && (bool) $initialWork;

            abort_unless($purchaseOrder || $usesInitialWorkFlow, Response::HTTP_NOT_FOUND);

            if (! $usesInitialWorkFlow) {
                abort_unless(
                    $purchaseOrder
                    && $purchaseOrder->approve_manager
                    && filled($purchaseOrder->purchase_order_number),
                    Response::HTTP_FORBIDDEN
                );
            }

            $jobSource = $usesInitialWorkFlow ? $initialWork : $purchaseOrder;

            $currentProgress = (int) ($jobSource->progress_pekerjaan ?? 0);
            $nextProgress = $currentProgress;
            $isStartRequest = $request->boolean('start_progress');

            if ($isStartRequest) {
                if (! $usesInitialWorkFlow && $currentProgress < 11) {
                    $startBlockedMessage = $this->startBlockedMessage($purchaseOrder);

                    if ($startBlockedMessage !== null) {
                        throw ValidationException::withMessages([
                            'start_progress' => $startBlockedMessage,
                        ]);
                    }
                }

                $nextProgress = max($currentProgress, 11);
            } elseif ($request->filled('progress_pekerjaan') && $currentProgress >= 11) {
                $requestedProgress = $request->integer('progress_pekerjaan');
                if ($requestedProgress < $currentProgress) {
                    throw ValidationException::withMessages([
                        'progress_pekerjaan' => "Progres pekerjaan tidak dapat diturunkan dari {$currentProgress}% menjadi {$requestedProgress}%.",
                    ]);
                }
                $nextProgress = max(11, min(100, $requestedProgress));
            }

            $isTargetPenyelesaianLocked = ! $usesInitialWorkFlow
                && $purchaseOrder?->approval_target === 'setuju';

            $payload = ['progress_pekerjaan' => $nextProgress];

            if (! $isStartRequest) {
                $payload['target_penyelesaian'] = $isTargetPenyelesaianLocked
                    ? $jobSource->target_penyelesaian
                    : $this->normalizeNullableString($request->input('target_penyelesaian'));
                $payload['vendor_note'] = $this->normalizeNullableString($request->input('catatan'));
            }

            if ($nextProgress >= 11 && ! $jobSource->tanggal_mulai_pekerjaan) {
                $payload['tanggal_mulai_pekerjaan'] = now()->toDateString();
            }

            if ($nextProgress >= 100 && ! $jobSource->tanggal_selesai_pekerjaan) {
                $payload['tanggal_selesai_pekerjaan'] = now()->toDateString();
            }

            if (! $usesInitialWorkFlow) {
                $payload['updated_by'] = $request->user()?->id;
            }

            $jobSource->fill($payload);

            $jobSource->save();

            return redirect()
                ->route('pkm.jobwaiting', [
                    'priority' => $request->input('_filter_priority'),
                    'search' => $request->input('_filter_search'),
                    'page' => $request->input('_filter_page'),
                ])
                ->with('status', sprintf(
                    $request->boolean('start_progress')
                        ? 'Progress pekerjaan %s berhasil dimulai.'
                        : 'Data pekerjaan %s berhasil diperbarui.',
                    $order->nomor_order,
                ));
        } catch (Throwable $exception) {
            if ($exception instanceof ValidationException) {
                $message = collect($exception->errors())->flatten()->first()
                    ?: 'Data pekerjaan tidak dapat diperbarui.';

                Log::warning('PKM job waiting update rejected by validation.', [
                    'status_code' => Response::HTTP_UNPROCESSABLE_ENTITY,
                    'user_id' => $request->user()?->id,
                    'order_id' => $order->id,
                    'nomor_order' => $order->nomor_order,
                    'error' => $message,
                ]);

                return redirect()
                    ->route('pkm.jobwaiting', [
                        'priority' => $request->input('_filter_priority'),
                        'search' => $request->input('_filter_search'),
                        'page' => $request->input('_filter_page'),
                    ])
                    ->withErrors($exception->errors())
                    ->with('error', $message);
            }

            $statusCode = $this->resolveStatusCode($exception);

            Log::error('Failed to update PKM job waiting data.', [
                'status_code' => $statusCode,
                'user_id' => $request->user()?->id,
                'order_id' => $order->id,
                'nomor_order' => $order->nomor_order,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            if ($statusCode !== Response::HTTP_INTERNAL_SERVER_ERROR) {
                throw $exception;
            }

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat menyimpan data pekerjaan PKM.');
        }
    }

    public function mergedHppDocument(Hpp $hpp): Response
    {
        try {
            $hpp->loadMissing([
                'order.documents',
                'purchaseOrder:id,order_id,hpp_id,po_document_path,purchase_order_number',
                'outlineAgreement.unitWork.department',
                'creator',
                'signatures.signer:id,name,inisial',
            ]);

            $abnormalitas = $this->findDocument($hpp->order, OrderDocumentType::Abnormalitas);
            $validAbnormalitasPath = null;

            if ($abnormalitas) {
                $abnormalitasPath = $this->documentService->absolutePath($abnormalitas);
                $abnormalitasMime = (string) $this->documentService->mimeType($abnormalitas);

                if (
                    $abnormalitasPath
                    && is_file($abnormalitasPath)
                    && $this->isPdfPath($abnormalitasPath, $abnormalitasMime)
                ) {
                    $validAbnormalitasPath = $abnormalitasPath;
                }
            }

            $poPath = $hpp->purchaseOrder?->po_document_path;
            $validPoPath = null;

            if ($poPath && Storage::disk('public')->exists($poPath)) {
                $absolutePoPath = Storage::disk('public')->path($poPath);
                $poMime = (string) Storage::disk('public')->mimeType($poPath);

                if ($this->isPdfPath($absolutePoPath, $poMime)) {
                    $validPoPath = $absolutePoPath;
                }
            }

            $finalSignature = $hpp->finalSignedDocumentSignature();
            if ($finalSignature?->hasUploadedSignedDocument()) {
                abort_unless(
                    PrivateDocumentStorage::exists($finalSignature->signed_document_path),
                    Response::HTTP_NOT_FOUND,
                    'File HPP final tidak ditemukan di storage.'
                );
            }

            $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
            $filename = 'dokumen-pekerjaan-'.$hpp->nomor_order.'.pdf';
            $revision = hash('sha256', serialize([
                1,
                $pdfCache->hppRevision($hpp),
                $pdfCache->fileRevision($validAbnormalitasPath),
                $pdfCache->fileRevision($validPoPath),
            ]));

            return $pdfCache->inlineResponse(
                request(),
                'pkm-jobwaiting-merged',
                $revision,
                $filename,
                function () use ($hpp, $validAbnormalitasPath, $validPoPath): string {
                    $sources = [$this->hppMergeSource($hpp)];
                    if ($validAbnormalitasPath !== null) {
                        $sources[] = ['type' => 'file', 'path' => $validAbnormalitasPath];
                    }
                    if ($validPoPath !== null) {
                        $sources[] = ['type' => 'file', 'path' => $validPoPath];
                    }

                    $mergedPdf = app(PdfMergeService::class)->mergeSources($sources, context: [
                        'controller' => static::class,
                    ]);

                    abort_if($mergedPdf === '', Response::HTTP_INTERNAL_SERVER_ERROR, 'PDF gabungan tidak berhasil dibuat.');

                    return $mergedPdf;
                },
                isFinal: $hpp->status === Hpp::STATUS_APPROVED,
                headers: $this->pdfInlineHeaders($filename),
            );
        } catch (Throwable $exception) {
            $statusCode = $this->statusCodeFromThrowable($exception);

            Log::error('Failed to merge PKM HPP document.', [
                'status_code' => $statusCode,
                'hpp_id' => $hpp->id,
                'nomor_order' => $hpp->nomor_order,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort($statusCode, $exception->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mapNotification(Order $order): array
    {
        $latestHpp = $order->latestHpp;
        $latestPurchaseOrder = $order->latestPurchaseOrder;
        $abnormalDocument = $this->findDocument($order, OrderDocumentType::Abnormalitas);
        $gambarDocument = $this->findDocument($order, OrderDocumentType::GambarTeknik);
        $terminOneBast = $order->lhppBasts->firstWhere('termin_type', 'termin_1');
        $hasBastOrLpj = (bool) $terminOneBast || (bool) optional($terminOneBast)->lpjPpl;
        $initialWork = $order->initialWork;
        $canUpdateByPurchaseOrder = (bool) (
            $latestPurchaseOrder
            && $latestPurchaseOrder->approve_manager
            && filled($latestPurchaseOrder->purchase_order_number)
        );
        $isEmergencyInitialWorkFlow = ! $canUpdateByPurchaseOrder
            && in_array($order->prioritas, [Order::PRIORITY_URGENT, Order::PRIORITY_HIGH], true)
            && (bool) $initialWork;
        $jobSource = $canUpdateByPurchaseOrder ? $latestPurchaseOrder : ($isEmergencyInitialWorkFlow ? $initialWork : null);
        $progress = (int) ($jobSource?->progress_pekerjaan ?? 0);
        $isFinished = $progress >= 100 && $hasBastOrLpj;
        $isWaitingForWarranty = $progress >= 100 && ! $order->garansi;
        $jobWaitingSinceDate = $latestPurchaseOrder?->updated_at
            ?: $latestPurchaseOrder?->created_at
            ?: $initialWork?->tanggal_initial_work
            ?: $initialWork?->created_at;

        return [
            'nomor_order' => $order->nomor_order,
            'notification_number' => $order->notifikasi,
            'jobwaiting_since_raw' => $jobWaitingSinceDate?->toDateString(),
            'jobwaiting_since' => $jobWaitingSinceDate?->format('d/m/Y'),
            'priority' => $this->priorityLabel($order->prioritas),
            'job_name' => $order->nama_pekerjaan,
            'seksi' => $order->seksi,
            'unit' => $order->unit_kerja,
            'progress' => $progress,
            'target_penyelesaian' => $latestPurchaseOrder?->target_penyelesaian?->format('Y-m-d')
                ?: $jobSource?->target_penyelesaian?->format('Y-m-d'),
            'approval_target' => $latestPurchaseOrder?->approval_target,
            'start_blocked_message' => $isEmergencyInitialWorkFlow
                ? null
                : $this->startBlockedMessage($latestPurchaseOrder),
            'target_penyelesaian_locked' => $canUpdateByPurchaseOrder
                && $latestPurchaseOrder?->approval_target === 'setuju',
            'catatan' => $jobSource?->vendor_note ?: ($order->catatan ?: ''),
            'catatan_admin' => $jobSource?->admin_note ?: 'Belum ada catatan dari Admin Bengkel.',
            'is_finished' => $isFinished,
            'is_waiting_for_warranty' => $isWaitingForWarranty,
            'can_update' => $canUpdateByPurchaseOrder || $isEmergencyInitialWorkFlow,
            'is_initial_work_flow' => $isEmergencyInitialWorkFlow,
            'documents' => [
                [
                    'label' => 'HPP + Dokumen Tersedia',
                    'icon' => 'file-stack',
                    'tone' => 'orange',
                    'ready' => (bool) $latestHpp,
                    'url' => $latestHpp
                        ? route('pkm.jobwaiting.hpp.merged-document', ['hpp' => $latestHpp->nomor_order])
                        : null,
                ],
                [
                    'label' => 'Gambar Teknik',
                    'icon' => 'image',
                    'tone' => 'blue',
                    'ready' => (bool) $gambarDocument,
                    'url' => $gambarDocument ? route('pkm.jobwaiting.documents.preview', ['order' => $order, 'document' => $gambarDocument]) : null,
                ],
                [
                    'label' => 'Scope of Work',
                    'icon' => 'clipboard-list',
                    'tone' => 'emerald',
                    'ready' => (bool) $order->scopeOfWork,
                    'url' => $order->scopeOfWork ? route('pkm.jobwaiting.scope-of-work.pdf', ['order' => $order, 'scopeOfWork' => $order->scopeOfWork]) : null,
                ],
                ...($initialWork ? [[
                    'label' => 'Initial Work',
                    'icon' => 'file-badge',
                    'tone' => 'violet',
                    'ready' => true,
                    'url' => route('pkm.jobwaiting.initial-work.pdf', ['order' => $order, 'initialWork' => $initialWork]),
                ]] : []),
            ],
        ];
    }

    private function startBlockedMessage(?PurchaseOrder $purchaseOrder): ?string
    {
        $hasTarget = $purchaseOrder?->target_penyelesaian !== null;
        $isApproved = $purchaseOrder?->approval_target === 'setuju';

        if (! $hasTarget && ! $isApproved) {
            return 'Estimasi penyelesaian belum diisi dan belum disetujui oleh Admin Bengkel.';
        }

        if (! $hasTarget) {
            return 'Estimasi penyelesaian wajib diisi sebelum pekerjaan dimulai.';
        }

        if (! $isApproved) {
            return 'Estimasi penyelesaian belum disetujui oleh Admin Bengkel.';
        }

        return null;
    }

    private function findDocument(Order $order, OrderDocumentType $type): mixed
    {
        return $order->documents->first(
            fn ($document) => $document->jenis_dokumen === $type
        );
    }

    private function priorityLabel(?string $priority): string
    {
        return match ($priority) {
            Order::PRIORITY_URGENT, Order::PRIORITY_HIGH => 'Emergency',
            Order::PRIORITY_MEDIUM => 'High',
            Order::PRIORITY_LOW => 'Medium',
            default => 'Medium',
        };
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized !== '' ? $normalized : null;
    }

    private function resolveStatusCode(Throwable $exception): int
    {
        if (method_exists($exception, 'getStatusCode')) {
            $statusCode = (int) $exception->getStatusCode();

            if ($statusCode >= 100 && $statusCode <= 599) {
                return $statusCode;
            }
        }

        $code = (int) $exception->getCode();

        if ($code >= 100 && $code <= 599) {
            return $code;
        }

        return Response::HTTP_INTERNAL_SERVER_ERROR;
    }

    /**
     * @return array{type: string, path?: string, content?: string}
     */
    private function hppMergeSource(Hpp $hpp): array
    {
        $finalDocumentSignature = $hpp->finalSignedDocumentSignature();

        if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
            $absolutePath = PrivateDocumentStorage::path($finalDocumentSignature->signed_document_path);

            abort_unless(
                $absolutePath !== null,
                Response::HTTP_NOT_FOUND,
                'File HPP final tidak ditemukan di storage.'
            );

            $source = app(PdfMergeService::class)->fileToMergeSource(
                $absolutePath,
                $finalDocumentSignature->signed_document_mime_type
                    ?: PrivateDocumentStorage::mimeType($finalDocumentSignature->signed_document_path),
            );

            if ($source !== null) {
                return $source;
            }
        }

        $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
        $content = $pdfCache->rememberBinary(
            'hpp-single',
            $pdfCache->hppRevision($hpp),
            fn (): string => Pdf::loadView('admin.hpp.hpppdf', [
                'hpp' => $hpp,
            ])->setPaper('a4', 'landscape')->output(),
            isFinal: $hpp->status === Hpp::STATUS_APPROVED,
        );

        return ['type' => 'string', 'content' => $content];
    }

    private function hppPdfOutput(Hpp $hpp): string
    {
        $finalDocumentSignature = $hpp->finalSignedDocumentSignature();

        if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
            $absolutePath = PrivateDocumentStorage::path($finalDocumentSignature->signed_document_path);

            abort_unless(
                $absolutePath !== null,
                Response::HTTP_NOT_FOUND,
                'File HPP final tidak ditemukan di storage.'
            );

            $pdfOutput = app(PdfMergeService::class)->fileToPdfOutput(
                $absolutePath,
                $finalDocumentSignature->signed_document_mime_type
                    ?: PrivateDocumentStorage::mimeType($finalDocumentSignature->signed_document_path),
            );

            if ($pdfOutput !== null) {
                return $pdfOutput;
            }
        }

        return Pdf::loadView('admin.hpp.hpppdf', [
            'hpp' => $hpp,
        ])->setPaper('a4', 'landscape')->output();
    }

    /**
     * @param  array<int, string>  $pdfOutputs
     */
    private function mergePdfOutputs(array $pdfOutputs): string
    {
        return app(PdfMergeService::class)->merge($pdfOutputs, context: [
            'controller' => static::class,
        ]);
    }

    private function isPdfPath(string $path, ?string $mimeType): bool
    {
        return str_contains(strtolower((string) $mimeType), 'pdf')
            || strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf';
    }

    /**
     * @return array<string, string>
     */
    private function pdfInlineHeaders(string $filename): array
    {
        return [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="%s"', $filename),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];
    }

    private function statusCodeFromThrowable(Throwable $exception): int
    {
        if ($exception instanceof HttpExceptionInterface) {
            return $exception->getStatusCode();
        }

        $code = (int) $exception->getCode();

        return $code >= 400 && $code < 600 ? $code : Response::HTTP_INTERNAL_SERVER_ERROR;
    }
}
