<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\Enums\OrderDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BudgetVerification\UpdateBudgetVerificationRequest;
use App\Models\BudgetVerification;
use App\Models\Hpp;
use App\Models\Order;
use App\Models\OrderDocument;
use App\Services\Orders\OrderDocumentService;
use App\Support\BudgetVerificationIndexTabs;
use App\Support\PdfMergeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class BudgetVerificationController extends Controller
{
    public function __construct(
        private readonly OrderDocumentService $documentService,
        private readonly BudgetVerificationIndexTabs $indexTabs,
    ) {}

    public function index(Request $request): View
    {
        try {
            $search = trim((string) $request->string('search'));
            $activeTab = $this->indexTabs->normalize($request->string('tab')->toString());

            $query = $this->indexTabs->baseQuery()
                ->with([
                    'budgetVerification:id,order_id,hpp_id,status_anggaran,kategori_item,kategori_biaya,cost_element,catatan,updated_at',
                    'purchaseOrder:id,hpp_id,purchase_order_number,updated_at',
                    'order:id,nomor_order,notifikasi,nama_pekerjaan,unit_kerja,seksi',
                    'order.documents:id,order_id,jenis_dokumen,nama_file_asli,path_file',
                    'order.scopeOfWork:id,order_id',
                ])
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $builder) use ($search): void {
                        $builder
                            ->where('nomor_order', 'like', "%{$search}%")
                            ->orWhere('nama_pekerjaan', 'like', "%{$search}%")
                            ->orWhere('unit_kerja', 'like', "%{$search}%")
                            ->orWhereHas('budgetVerification', fn (Builder $verificationQuery) => $verificationQuery->where('cost_element', 'like', "%{$search}%"))
                            ->orWhereHas('order', function (Builder $orderQuery) use ($search): void {
                                $orderQuery
                                    ->where('notifikasi', 'like', "%{$search}%")
                                    ->orWhere('seksi', 'like', "%{$search}%");
                            });
                    });
                });

            $this->indexTabs->apply($query, $activeTab);
            $this->indexTabs->applyLatestActivityOrder($query);

            $notifications = $query
                ->paginate(10)
                ->withQueryString();

            $notifications->setCollection(
                $notifications->getCollection()->map(fn (Hpp $hpp) => $this->mapRow($hpp))
            );

            return view('admin.budget-verification.index', [
                'notifications' => $notifications,
                'search' => $search,
                'activeTab' => $activeTab,
                'tabOptions' => $this->indexTabs->options(),
                'tabCounts' => $this->indexTabs->counts(),
                'statusOptions' => BudgetVerification::statusAnggaranOptions(),
                'kategoriItemOptions' => BudgetVerification::kategoriItemOptions(),
                'kategoriBiayaOptions' => BudgetVerification::kategoriBiayaOptions(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Failed to load budget verification index.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat memuat data verifikasi anggaran.');
        }
    }

    public function update(UpdateBudgetVerificationRequest $request, Hpp $hpp): RedirectResponse|JsonResponse
    {
        try {
            $hpp->loadMissing(['order', 'budgetVerification']);

            $verification = $hpp->budgetVerification ?? new BudgetVerification;

            if (! $verification->exists) {
                $verification->hpp()->associate($hpp);
                $verification->order()->associate($hpp->order);
                $verification->created_by = $request->user()?->id;
            }

            $validated = $request->validated();
            $allowedFields = [
                'status_anggaran',
                'kategori_item',
                'kategori_biaya',
                'cost_element',
                'catatan',
            ];
            $updates = [];

            foreach ($allowedFields as $field) {
                if (array_key_exists($field, $validated)) {
                    $updates[$field] = $this->normalizeNullableString($validated[$field]);
                }
            }

            $verification->fill($updates);
            $verification->updated_by = $request->user()?->id;
            $verification->save();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => sprintf(
                        'Verifikasi anggaran untuk order %s berhasil diperbarui.',
                        $hpp->nomor_order,
                    ),
                    'updated_fields' => $updates,
                    'data' => [
                        'status_anggaran' => $verification->status_anggaran,
                        'kategori_item' => $verification->kategori_item,
                        'kategori_biaya' => $verification->kategori_biaya,
                        'cost_element' => $verification->cost_element,
                        'catatan' => $verification->catatan,
                        'is_purchase_order_eligible' => $verification->isReadyForPurchaseOrder(),
                    ],
                ]);
            }

            return redirect()
                ->route('admin.budget-verification.index', [
                    'tab' => $request->input('_filter_tab'),
                    'search' => $request->input('_filter_search'),
                    'page' => $request->input('_filter_page'),
                ])
                ->with('status', sprintf(
                    'Verifikasi anggaran untuk order %s berhasil diperbarui.',
                    $hpp->nomor_order,
                ));
        } catch (Throwable $exception) {
            Log::error('Failed to update budget verification.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'hpp_id' => $hpp->id,
                'nomor_order' => $hpp->nomor_order,
                'user_id' => $request->user()?->id,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat menyimpan verifikasi anggaran.',
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat menyimpan verifikasi anggaran.');
        }
    }

    public function mergedDocument(Hpp $hpp): Response
    {
        try {
            $hpp->loadMissing([
                'order.documents',
                'outlineAgreement.unitWork.department',
                'creator',
                'signatures.signer:id,name,inisial',
            ]);

            $abnormalitas = $this->findDocument($hpp->order, OrderDocumentType::Abnormalitas->value);
            $validAbnormalitasPath = null;

            if ($abnormalitas) {
                $abnormalitasPath = $this->documentService->absolutePath($abnormalitas);
                $abnormalitasMime = (string) $this->documentService->mimeType($abnormalitas);

                if (
                    $abnormalitasPath
                    && is_file($abnormalitasPath)
                    && (
                        str_contains(strtolower($abnormalitasMime), 'pdf')
                        || strtolower(pathinfo($abnormalitasPath, PATHINFO_EXTENSION)) === 'pdf'
                    )
                ) {
                    $validAbnormalitasPath = $abnormalitasPath;
                }
            }

            $finalSignature = $hpp->finalSignedDocumentSignature();
            if ($finalSignature?->hasUploadedSignedDocument()) {
                abort_unless(
                    Storage::disk('public')->exists($finalSignature->signed_document_path),
                    Response::HTTP_NOT_FOUND,
                    'File HPP final tidak ditemukan di storage.'
                );
            }

            $pdfCache = app(\App\Services\Pdf\GeneratedPdfCache::class);
            $filename = 'hpp-abnormalitas-'.$hpp->nomor_order.'.pdf';
            $revision = hash('sha256', serialize([
                1,
                $pdfCache->hppRevision($hpp),
                $pdfCache->fileRevision($validAbnormalitasPath),
            ]));

            return $pdfCache->inlineResponse(
                request(),
                'budget-verification-merged',
                $revision,
                $filename,
                function () use ($hpp, $validAbnormalitasPath): string {
                    $sources = [$this->hppMergeSource($hpp)];
                    if ($validAbnormalitasPath !== null) {
                        $sources[] = ['type' => 'file', 'path' => $validAbnormalitasPath];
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

            Log::error('Failed to merge HPP and abnormalitas PDF.', [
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
    private function mapRow(Hpp $hpp): array
    {
        $order = $hpp->order;
        $verification = $hpp->budgetVerification;
        $abnormalitas = $this->findDocument($order, OrderDocumentType::Abnormalitas->value);
        $gambarTeknik = $this->findDocument($order, OrderDocumentType::GambarTeknik->value);
        $isHppApproved = $hpp->status === Hpp::STATUS_APPROVED;

        return [
            'nomor_order' => $hpp->nomor_order,
            'notifikasi' => $order?->notifikasi,
            'nama_pekerjaan' => $hpp->nama_pekerjaan,
            'unit' => $hpp->unit_kerja,
            'seksi' => $order?->seksi,
            'nilai_hpp' => (float) $hpp->total_keseluruhan,
            'status_anggaran' => $verification?->status_anggaran,
            'kategori_item' => $verification?->kategori_item,
            'kategori_biaya' => $verification?->kategori_biaya,
            'cost_element' => $verification?->cost_element,
            'catatan' => $verification?->catatan,
            'is_hpp_approved' => $isHppApproved,
            'is_purchase_order_eligible' => $verification?->isReadyForPurchaseOrder() ?? false,
            'hpp_approval_label' => $isHppApproved ? 'Approve HPP' : 'Belum Approve HPP',
            'update_url' => route('admin.budget-verification.update', ['hpp' => $hpp->nomor_order]),
            'dokumen' => [
                'abnormalitas' => [
                    'available' => $abnormalitas !== null,
                    'url' => $abnormalitas
                        ? route('admin.orders.documents.preview', ['order' => $order?->nomor_order, 'document' => $abnormalitas->id])
                        : null,
                ],
                'gambar_teknik' => [
                    'available' => $gambarTeknik !== null,
                    'url' => $gambarTeknik
                        ? route('admin.orders.documents.preview', ['order' => $order?->nomor_order, 'document' => $gambarTeknik->id])
                        : null,
                ],
                'scope_of_work' => [
                    'available' => $order?->scopeOfWork !== null,
                    'url' => $order?->scopeOfWork
                        ? route('admin.orders.scope-of-work.pdf', ['order' => $order->nomor_order, 'scopeOfWork' => $order->scopeOfWork->id])
                        : null,
                ],
                'hpp' => [
                    'available' => true,
                    'url' => route('admin.hpp.pdf', ['hpp' => $hpp->nomor_order]),
                ],
                'hpp_abnormalitas' => [
                    'available' => $abnormalitas !== null,
                    'url' => $abnormalitas
                        ? route('admin.budget-verification.merged-document', ['hpp' => $hpp->nomor_order])
                        : null,
                ],
            ],
        ];
    }

    private function findDocument(?Order $order, string $type): ?OrderDocument
    {
        if (! $order) {
            return null;
        }

        return $order->documents->first(function (OrderDocument $document) use ($type): bool {
            $documentType = $document->jenis_dokumen;

            return ($documentType instanceof OrderDocumentType ? $documentType->value : (string) $documentType) === $type;
        });
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized !== '' ? $normalized : null;
    }

    /**
     * @return array{type: string, path?: string, content?: string}
     */
    private function hppMergeSource(Hpp $hpp): array
    {
        $finalDocumentSignature = $hpp->finalSignedDocumentSignature();

        if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
            $disk = Storage::disk('public');

            abort_unless(
                $disk->exists($finalDocumentSignature->signed_document_path),
                Response::HTTP_NOT_FOUND,
                'File HPP final tidak ditemukan di storage.'
            );

            $source = app(PdfMergeService::class)->fileToMergeSource(
                $disk->path($finalDocumentSignature->signed_document_path),
                $finalDocumentSignature->signed_document_mime_type
                    ?: $disk->mimeType($finalDocumentSignature->signed_document_path),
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
            $disk = Storage::disk('public');

            abort_unless(
                $disk->exists($finalDocumentSignature->signed_document_path),
                Response::HTTP_NOT_FOUND,
                'File HPP final tidak ditemukan di storage.'
            );

            $pdfOutput = app(PdfMergeService::class)->fileToPdfOutput(
                $disk->path($finalDocumentSignature->signed_document_path),
                $finalDocumentSignature->signed_document_mime_type
                    ?: $disk->mimeType($finalDocumentSignature->signed_document_path),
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
