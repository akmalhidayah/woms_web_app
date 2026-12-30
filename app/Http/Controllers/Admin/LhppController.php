<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Hpp;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\User;
use App\Services\Approvals\ApprovalNotificationService;
use App\Services\Approvals\ApprovalSignatureRollbackService;
use App\Services\Approvals\BulkApprovalNotificationService;
use App\Services\Pdf\GeneratedPdfCache;
use App\Services\Pkm\BastDeletionService;
use App\Services\Pkm\BastPdfAttachmentService;
use App\Support\BastApprovalSignatureBuilder;
use App\Support\BastDisplayLabel;
use App\Support\BastEffectiveApprovalFlowResolver;
use App\Support\BastIndexTabs;
use App\Support\PdfMergeService;
use App\Support\PrivateDocumentStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class LhppController extends Controller
{
    public function __construct(
        private readonly BastApprovalSignatureBuilder $signatureBuilder,
        private readonly ApprovalNotificationService $approvalNotificationService,
        private readonly ApprovalSignatureRollbackService $rollbackService,
        private readonly BastDeletionService $bastDeletionService,
        private readonly BastEffectiveApprovalFlowResolver $effectiveFlowResolver,
        private readonly BastIndexTabs $indexTabs,
        private readonly BulkApprovalNotificationService $bulkNotificationService,
        private readonly BastPdfAttachmentService $bastPdfAttachmentService,
    ) {}

    public function destroy(Request $request, LhppBast $lhppBast): RedirectResponse
    {
        $auditContext = [
            'user_id' => $request->user()?->id,
            'bast_id' => $lhppBast->id,
            'order_id' => $lhppBast->order_id,
            'nomor_order' => $lhppBast->nomor_order,
            'termin_type' => $lhppBast->termin_type,
            'approval_status' => $lhppBast->approval_status,
        ];

        try {
            $this->bastDeletionService->delete($lhppBast);

            Log::warning('BAST deleted by admin for recreation.', $auditContext);

            return redirect()
                ->route('admin.lhpp.index', $request->only('tab', 'search', 'page'))
                ->with('status', sprintf(
                    'BAST order %s berhasil dihapus seluruhnya. PKM dapat membuat BAST ulang.',
                    $auditContext['nomor_order'],
                ));
        } catch (Throwable $exception) {
            Log::error('Failed to delete BAST by admin.', array_merge($auditContext, [
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]));

            return back()->withErrors([
                'delete_bast' => 'BAST gagal dihapus. Silakan coba kembali.',
            ]);
        }
    }

    public function updateQualityControl(Request $request, int $lhppId)
    {
        $lhpp = LhppBast::query()
            ->with('childLhppBasts')
            ->findOrFail($lhppId);

        $validated = $request->validate([
            'quality_control_status' => ['required', 'in:pending,approved,rejected'],
        ]);

        $approvalStartedDocument = collect([$lhpp])
            ->merge($lhpp->childLhppBasts)
            ->first(fn (LhppBast $document): bool => $document->hasApprovalStarted());

        if ($approvalStartedDocument) {
            Log::warning('Blocked BAST quality control status update after approval started.', [
                'status_code' => Response::HTTP_FORBIDDEN,
                'user_id' => $request->user()?->id,
                'lhpp_id' => $lhpp->id,
                'approval_started_lhpp_id' => $approvalStartedDocument->id,
                'nomor_order' => $lhpp->nomor_order,
                'termin_type' => $approvalStartedDocument->termin_type,
            ]);

            abort(
                Response::HTTP_FORBIDDEN,
                'Status Quality Control tidak dapat diubah setelah approval BAST dimulai.'
            );
        }

        try {
            $lhpp->quality_control_status = $validated['quality_control_status'];
            $lhpp->updated_by = $request->user()?->id;
            $lhpp->save();

            if ($validated['quality_control_status'] === 'approved') {
                $this->activateBastApprovalAfterQualityControl($lhpp);

                foreach ($lhpp->childLhppBasts as $childLhpp) {
                    $childLhpp->quality_control_status = 'approved';
                    $childLhpp->updated_by = $request->user()?->id;
                    $childLhpp->save();
                    $this->activateBastApprovalAfterQualityControl($childLhpp);
                }
            }

            return redirect()
                ->route('admin.lhpp.index', $request->only('tab', 'search', 'page'))
                ->with('status', sprintf('Quality control untuk order %s berhasil diperbarui.', $lhpp->nomor_order));
        } catch (Throwable $exception) {
            Log::error('Failed to update admin BAST quality control.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'lhpp_id' => $lhppId,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return back()->withErrors([
                'quality_control_status' => 'Terjadi kesalahan saat memperbarui quality control BAST.',
            ]);
        }
    }

    private function activateBastApprovalAfterQualityControl(LhppBast $lhpp): void
    {
        $lhpp->loadMissing('signatures');

        if ($lhpp->approval_status === LhppBast::APPROVAL_REJECTED || $lhpp->hasApprovalStarted()) {
            return;
        }

        $this->syncBastSignaturesBeforeApprovalStarts($lhpp);
        $this->signatureBuilder->ensureSignatures($lhpp);
        $this->signatureBuilder->activateFirstSignature($lhpp);
    }

    private function syncBastSignaturesBeforeApprovalStarts(LhppBast $lhpp): void
    {
        $lhpp->refresh();

        if ($lhpp->hasApprovalStarted()) {
            return;
        }

        $flow = is_array($lhpp->approval_flow)
            ? array_values(array_filter(
                array_map(static fn (mixed $role): string => trim((string) $role), $lhpp->approval_flow),
                static fn (string $role): bool => $role !== ''
            ))
            : [];

        if ($flow === []) {
            return;
        }

        $lockedSignatures = $lhpp->signatures()
            ->where('status', LhppBastSignature::STATUS_LOCKED)
            ->orderBy('step_order')
            ->get();
        $lockedFlow = $lockedSignatures->pluck('role_label')
            ->map(static fn (mixed $role): string => trim((string) $role))
            ->filter()->values()->all();

        if ($lockedFlow === []) {
            return;
        }

        $effectiveSteps = $this->effectiveFlowResolver->resolveSteps($lhpp, $flow);
        $effectiveFlow = collect($effectiveSteps)->pluck('flow_role_label')->values()->all();

        if ($effectiveFlow !== $flow) {
            return;
        }

        $expected = collect($effectiveSteps)
            ->map(fn (array $step, int $index): array => [
                'step_order' => $index + 1,
                'role_key' => $step['role_key'],
                'signer_user_id' => $step['user']->id,
            ]);
        $matches = $lockedSignatures->count() === $expected->count()
            && $lockedSignatures->values()->every(function (LhppBastSignature $signature, int $index) use ($expected): bool {
                $step = $expected[$index];

                return $signature->step_order === $step['step_order']
                    && $signature->role_key === $step['role_key']
                    && (int) $signature->signer_user_id === (int) $step['signer_user_id'];
            });

        if ($lockedFlow === $flow && $matches) {
            return;
        }

        $lhpp->signatures()
            ->where('status', LhppBastSignature::STATUS_LOCKED)
            ->delete();

        $lhpp->unsetRelation('signatures');
        $this->signatureBuilder->ensureSignatures($lhpp->fresh());
    }

    public function index(Request $request): View
    {
        try {
            $search = trim((string) $request->string('search'));
            $activeTab = $this->indexTabs->normalize($request->string('tab')->toString());

            $query = LhppBast::query()
                ->with([
                    'order:id,nomor_order,notifikasi,nama_pekerjaan,unit_kerja,seksi',
                    'hpp:id,total_keseluruhan',
                    'purchaseOrder:id,order_id,purchase_order_number',
                    'terminTwo.signatures.signer:id,name,nomor_hp',
                    'terminTwo.activeSignature.signer:id,name,nomor_hp',
                    'garansi',
                    'signatures.signer:id,name,nomor_hp',
                    'activeSignature.signer:id,name,nomor_hp',
                ])
                ->where('termin_type', 'termin_1')
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($builder) use ($search): void {
                        $builder
                            ->where('nomor_order', 'like', "%{$search}%")
                            ->orWhere('purchase_order_number', 'like', "%{$search}%")
                            ->orWhere('unit_kerja', 'like', "%{$search}%")
                            ->orWhere('seksi', 'like', "%{$search}%")
                            ->orWhere('deskripsi_pekerjaan', 'like', "%{$search}%");
                    });
                });

            $this->indexTabs->apply($query, $activeTab, BastIndexTabs::CONTEXT_ADMIN);
            $this->indexTabs->applyLatestActivityOrder($query);

            $lhpps = $query
                ->paginate(10)
                ->withQueryString();

            $approvalReassignmentUsers = in_array($activeTab, [BastIndexTabs::TAB_APPROVED, BastIndexTabs::TAB_HISTORY], true)
                ? collect()
                : User::query()
                    ->orderBy('name')
                    ->get(['id', 'name', 'email', 'role', 'nomor_hp']);

            return view('admin.lhpp.index', [
                'search' => $search,
                'activeTab' => $activeTab,
                'tabOptions' => $this->indexTabs->options(BastIndexTabs::CONTEXT_ADMIN),
                'tabCounts' => $this->indexTabs->counts(BastIndexTabs::CONTEXT_ADMIN),
                'lhpps' => $lhpps,
                'approvalReassignmentUsers' => $approvalReassignmentUsers,
            ]);
        } catch (Throwable $exception) {
            Log::error('Failed to load admin BAST index page.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat memuat halaman BAST admin.');
        }
    }

    public function resendActiveApproval(int $lhppId)
    {
        $lhpp = LhppBast::query()->findOrFail($lhppId);
        $signature = $lhpp->signatures()
            ->where('status', LhppBastSignature::STATUS_PENDING)
            ->orderBy('step_order')
            ->first();

        abort_unless(
            $signature && ! $signature->tokenExpired() && $signature->approvalUrl(),
            Response::HTTP_CONFLICT,
            'Tidak ada link approval BAST/LHPP aktif yang dapat dikirim ulang.'
        );

        if (! $this->approvalNotificationService->sendBast($signature, true)) {
            abort(Response::HTTP_BAD_GATEWAY, 'Email approval BAST/LHPP gagal dikirim.');
        }

        return back()->with('status', sprintf(
            'Link approval BAST/LHPP berhasil dikirim ulang ke %s.',
            $signature->signer?->email ?: 'email approver',
        ));
    }

    public function resendAllActiveApprovals(): RedirectResponse
    {
        $result = $this->bulkNotificationService->resendActiveBastApprovals();

        return back()->with('status', $this->bulkNotificationService->resultMessage('BAST/LHPP', $result));
    }

    public function regenerateAllExpiredApprovalTokens(): RedirectResponse
    {
        $result = $this->bulkNotificationService->regenerateExpiredBastApprovals();

        return back()->with('status', $this->bulkNotificationService->regenerationResultMessage('BAST/LHPP', $result));
    }

    public function rollbackSignature(Request $request, LhppBast $lhppBast, LhppBastSignature $signature): RedirectResponse
    {
        $validated = $request->validate([
            'rollback_reason' => ['required', 'string', 'min:5', 'max:2000'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $rolledBackSignature = $this->rollbackService->rollbackBast(
            $lhppBast,
            $signature,
            $request->user(),
            $validated['rollback_reason'],
            $request->boolean('send_email'),
        );

        return back()->with('status', sprintf(
            'Rollback TTD BAST/LHPP step %s berhasil. Step aktif kembali ke %s.',
            $rolledBackSignature->step_order,
            $rolledBackSignature->displayRoleLabel(),
        ));
    }

    public function pdf(Request $request, int $lhppId)
    {
        try {
            $lhpp = LhppBast::query()->findOrFail($lhppId);

            $lhpp->loadMissing([
                'images',
                'garansi',
                'signatures.signer:id,name,inisial',
                'parentLhppBast.images',
                'parentLhppBast.garansi',
                'parentLhppBast.signatures.signer:id,name,inisial',
                'parentLhppBast.purchaseOrder:id,order_id,purchase_order_number',
                'parentLhppBast.order.purchaseOrder:id,order_id,purchase_order_number',
                'hpp.order',
                'hpp.outlineAgreement.unitWork.department',
                'hpp.creator',
                'hpp.signatures.signer:id,name,inisial',
                'purchaseOrder:id,order_id,purchase_order_number',
                'order.purchaseOrder:id,order_id,purchase_order_number',
                'order.latestApprovedHpp.order',
                'order.latestApprovedHpp.outlineAgreement.unitWork.department',
                'order.latestApprovedHpp.creator',
                'order.latestApprovedHpp.signatures.signer:id,name,inisial',
            ]);

            $finalDocumentSignature = $lhpp->finalSignedDocumentSignature();

            if ($finalDocumentSignature?->hasUploadedSignedDocument()) {
                $absolutePath = PrivateDocumentStorage::path($finalDocumentSignature->signed_document_path);

                abort_unless($absolutePath !== null, Response::HTTP_NOT_FOUND);

                return response()->file(
                    $absolutePath,
                    [
                        'Content-Type' => $finalDocumentSignature->signed_document_mime_type
                            ?: (PrivateDocumentStorage::mimeType($finalDocumentSignature->signed_document_path) ?: 'application/octet-stream'),
                        'Content-Disposition' => 'inline; filename="'.$this->safeFilename(
                            $finalDocumentSignature->signed_document_original_name
                                ?: basename($finalDocumentSignature->signed_document_path)
                        ).'"',
                    ],
                );
            }

            $attachmentPath = $this->bastPdfAttachmentService->pdfPath($lhpp);
            $generatedFilename = BastDisplayLabel::generatedBastPdfFilename(
                $lhpp->nomor_order,
                $lhpp->termin_type,
                $lhpp->termin_type === 'termin_2'
                    ? $lhpp->parentLhppBast?->garansi?->garansi_months
                    : $lhpp->garansi?->garansi_months,
            );

            $attachedHpp = $lhpp->hpp ?: $lhpp->order?->latestApprovedHpp;
            $terminOne = $lhpp->termin_type === 'termin_2' ? $lhpp->parentLhppBast : null;
            $terminOneSignedSource = $terminOne ? $this->finalSignedMergeSource($terminOne) : null;
            $terminOneAttachmentPath = ($terminOne && $terminOneSignedSource === null)
                ? $this->bastPdfAttachmentService->pdfPath($terminOne)
                : null;
            $hppSignedSource = $attachedHpp ? $this->finalSignedMergeSource($attachedHpp) : null;

            $pdfCache = app(GeneratedPdfCache::class);
            $bundleRevision = hash('sha256', serialize([
                1,
                $pdfCache->bastSingleRevision($lhpp),
                $pdfCache->fileRevision($attachmentPath),
                $terminOne ? $pdfCache->bastSingleRevision($terminOne) : null,
                $pdfCache->fileRevision($terminOneAttachmentPath),
                $attachedHpp ? $pdfCache->hppRevision($attachedHpp) : null,
            ]));
            $isFinal = $lhpp->approval_status === LhppBast::APPROVAL_APPROVED
                && ($terminOne === null || $terminOne->approval_status === LhppBast::APPROVAL_APPROVED)
                && ($attachedHpp === null || $attachedHpp->status === Hpp::STATUS_APPROVED);

            return $pdfCache->inlineResponse(
                $request,
                'bast-bundle',
                $bundleRevision,
                $generatedFilename,
                function () use (
                    $pdfCache,
                    $lhpp,
                    $attachmentPath,
                    $terminOne,
                    $terminOneSignedSource,
                    $terminOneAttachmentPath,
                    $attachedHpp,
                    $hppSignedSource,
                ): string {
                    $bastPdf = $pdfCache->rememberBinary(
                        'bast-single',
                        $pdfCache->bastSingleRevision($lhpp),
                        fn (): string => Pdf::loadView('pkm.lhpp.pdf', [
                            'lhpp' => $lhpp,
                            'materialItems' => collect($lhpp->material_items ?? []),
                            'serviceItems' => collect($lhpp->service_items ?? []),
                        ])->setPaper('a4', 'portrait')->output(),
                        isFinal: $lhpp->approval_status === LhppBast::APPROVAL_APPROVED,
                    );

                    $sources = [['type' => 'string', 'content' => $bastPdf]];
                    if ($attachmentPath !== null) {
                        $sources[] = ['type' => 'file', 'path' => $attachmentPath];
                    }

                    if ($terminOne) {
                        if ($terminOneSignedSource !== null) {
                            $sources[] = $terminOneSignedSource;
                        } else {
                            $terminOnePdf = $pdfCache->rememberBinary(
                                'bast-single',
                                $pdfCache->bastSingleRevision($terminOne),
                                fn (): string => Pdf::loadView('pkm.lhpp.pdf', [
                                    'lhpp' => $terminOne,
                                    'materialItems' => collect($terminOne->material_items ?? []),
                                    'serviceItems' => collect($terminOne->service_items ?? []),
                                ])->setPaper('a4', 'portrait')->output(),
                                isFinal: $terminOne->approval_status === LhppBast::APPROVAL_APPROVED,
                            );
                            $sources[] = ['type' => 'string', 'content' => $terminOnePdf];
                        }

                        if ($terminOneAttachmentPath !== null) {
                            $sources[] = ['type' => 'file', 'path' => $terminOneAttachmentPath];
                        }
                    }

                    if ($attachedHpp) {
                        if ($hppSignedSource !== null) {
                            $sources[] = $hppSignedSource;
                        } else {
                            $hppPdf = $pdfCache->rememberBinary(
                                'hpp-single',
                                $pdfCache->hppRevision($attachedHpp),
                                fn (): string => Pdf::loadView('admin.hpp.hpppdf', [
                                    'hpp' => $attachedHpp,
                                ])->setPaper('a4', 'landscape')->output(),
                                isFinal: $attachedHpp->status === Hpp::STATUS_APPROVED,
                            );
                            $sources[] = ['type' => 'string', 'content' => $hppPdf];
                        }
                    }

                    return count($sources) > 1
                        ? app(PdfMergeService::class)->mergeSources($sources, context: ['controller' => static::class])
                        : $bastPdf;
                },
                isFinal: $isFinal,
                headers: $this->pdfInlineHeaders($generatedFilename),
            );
        } catch (Throwable $exception) {
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            Log::error('Failed to generate admin BAST PDF.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'lhpp_id' => $lhppId,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat membuat PDF BAST admin.');
        }
    }

    public function pdfByOrder(Request $request, string $nomorOrder, string $termin)
    {
        $terminType = $termin === 'termin-2' ? 'termin_2' : 'termin_1';

        try {
            $lhpp = LhppBast::query()
                ->where('nomor_order', $nomorOrder)
                ->where('termin_type', $terminType)
                ->firstOrFail();

            return $this->pdf($request, $lhpp->id);
        } catch (Throwable $exception) {
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            Log::error('Failed to generate admin BAST PDF by order.', [
                'status_code' => Response::HTTP_INTERNAL_SERVER_ERROR,
                'user_id' => $request->user()?->id,
                'nomor_order' => $nomorOrder,
                'termin_type' => $terminType,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            abort(Response::HTTP_INTERNAL_SERVER_ERROR, 'Terjadi kesalahan saat membuat PDF BAST admin.');
        }
    }

    public function diropsSignedDocument(int $lhppId): Response
    {
        $lhpp = LhppBast::query()->findOrFail($lhppId);
        $signature = $this->resolveDiropsSignature($lhpp);

        abort_unless($signature?->hasUploadedSignedDocument(), Response::HTTP_NOT_FOUND);
        $absolutePath = PrivateDocumentStorage::path($signature->signed_document_path);
        abort_unless($absolutePath !== null, Response::HTTP_NOT_FOUND);

        return response()->file(
            $absolutePath,
            [
                'Content-Type' => $signature->signed_document_mime_type ?: (PrivateDocumentStorage::mimeType($signature->signed_document_path) ?: 'application/octet-stream'),
                'Content-Disposition' => 'inline; filename="'.$this->safeFilename(
                    $signature->signed_document_original_name ?: basename($signature->signed_document_path)
                ).'"',
            ],
        );
    }

    /**
     * @return array{type: string, path?: string, content?: string}|null
     */
    private function finalSignedMergeSource(Hpp|LhppBast $document): ?array
    {
        $finalDocumentSignature = $document->finalSignedDocumentSignature();

        if (! $finalDocumentSignature?->hasUploadedSignedDocument()) {
            return null;
        }

        $path = PrivateDocumentStorage::path($finalDocumentSignature->signed_document_path);

        if ($path === null) {
            return null;
        }

        $mime = $finalDocumentSignature->signed_document_mime_type
            ?: PrivateDocumentStorage::mimeType($finalDocumentSignature->signed_document_path);
        $source = app(PdfMergeService::class)->fileToMergeSource($path, $mime);

        abort_if(
            $source === null,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Dokumen final harus berupa PDF.'
        );

        return $source;
    }

    private function finalSignedPdfOutput(Hpp|LhppBast $document): ?string
    {
        $finalDocumentSignature = $document->finalSignedDocumentSignature();

        if (! $finalDocumentSignature?->hasUploadedSignedDocument()) {
            return null;
        }

        $path = PrivateDocumentStorage::path($finalDocumentSignature->signed_document_path);

        if ($path === null) {
            return null;
        }

        $mime = $finalDocumentSignature->signed_document_mime_type
            ?: PrivateDocumentStorage::mimeType($finalDocumentSignature->signed_document_path);
        $pdfOutput = app(PdfMergeService::class)->fileToPdfOutput($path, $mime);

        abort_if(
            $pdfOutput === null,
            Response::HTTP_UNPROCESSABLE_ENTITY,
            'Dokumen final harus berupa PDF.'
        );

        return $pdfOutput;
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

    private function resolveDiropsSignature(LhppBast $lhpp): ?LhppBastSignature
    {
        $lhpp->loadMissing('signatures');

        return $lhpp->signatures->first(function (LhppBastSignature $signature): bool {
            return $signature->role_key === 'dirops';
        });
    }

    private function safeFilename(?string $filename): string
    {
        $filename = trim((string) $filename);

        return $filename !== '' ? str_replace('"', '', $filename) : 'document';
    }
}
