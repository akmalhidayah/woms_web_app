<?php

namespace App\Http\Controllers\Approval;

use App\Domain\Orders\Enums\OrderDocumentType;
use App\Http\Controllers\Admin\Orders\InitialWorkController as AdminInitialWorkController;
use App\Http\Controllers\Admin\Orders\OrderDocumentController;
use App\Http\Controllers\Controller;
use App\Models\InitialWorkSignature;
use App\Services\InitialWorks\InitialWorkSignatureService;
use App\Support\RecentApprovalSignatureResolver;
use App\Support\SignatureImageStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class InitialWorkSignatureController extends Controller
{
    public function __construct(
        private readonly InitialWorkSignatureService $signatureService,
        private readonly RecentApprovalSignatureResolver $recentSignatureResolver,
    ) {}

    public function show(Request $request, string $token): View
    {
        $signature = $this->resolveSignatureByToken($token);
        $this->authorizeSigner($request, $signature);

        $signature->loadMissing([
            'initialWork.order.documents',
            'initialWork.outlineAgreement.unitWork',
            'signer',
        ]);

        $orderDocuments = $signature->initialWork->order?->documents ?? collect();
        $hasAbnormalitas = $this->hasOrderDocument($orderDocuments, OrderDocumentType::Abnormalitas);
        $hasGambarTeknik = $this->hasOrderDocument($orderDocuments, OrderDocumentType::GambarTeknik);

        return view('approval.initial-work-signature', [
            'signature' => $signature,
            'token' => $token,
            'isExpired' => $signature->isPending() && $signature->tokenExpired(),
            'abnormalitasUrl' => $hasAbnormalitas ? route('approval.initial-work.abnormalitas', $token) : null,
            'gambarTeknikUrl' => $hasGambarTeknik ? route('approval.initial-work.gambar-teknik', $token) : null,
            'initialWorkPdfUrl' => route('approval.initial-work.pdf', $token),
            'recentSignatureDataUrl' => $this->recentSignatureResolver->latestFullSignatureForUser($request->user()),
        ]);
    }

    public function pdf(Request $request, string $token): Response
    {
        $signature = $this->resolveSignatureByToken($token);
        $this->authorizeSigner($request, $signature);

        $signature->loadMissing([
            'initialWork.order',
            'initialWork.outlineAgreement.unitWork',
            'signer',
        ]);

        return app(AdminInitialWorkController::class)
            ->pdf($signature->initialWork->order, $signature->initialWork, approvalPreview: true);
    }

    public function sign(Request $request, string $token): RedirectResponse
    {
        $signature = $this->resolveSignatureByToken($token);
        $this->authorizeSigner($request, $signature);

        if ($signature->isSigned()) {
            return redirect()
                ->route('approval.initial-work.show', $token)
                ->with('status', 'Dokumen ini sudah ditandatangani.');
        }

        abort_unless($signature->isPending(), 403, 'Tahap tanda tangan ini belum aktif.');
        abort_unless(! $signature->tokenExpired(), 403, 'Token approval sudah kedaluwarsa.');

        $validated = $request->validate([
            'signature_file' => ['nullable', 'file', 'mimetypes:image/png,image/jpeg', 'max:2048'],
            'signature_data' => ['nullable', 'string'],
        ]);

        $signaturePath = SignatureImageStorage::storeFromRequest(
            $request,
            'initial-work-signatures/'.$signature->initial_work_id,
            $signature->role_key,
        );

        try {
            $result = DB::transaction(function () use ($request, $signature, $signaturePath): array {
                $lockedSignature = InitialWorkSignature::query()
                    ->whereKey($signature->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->authorizeSigner($request, $lockedSignature);

                if ($lockedSignature->isSigned()) {
                    return ['processed' => false];
                }

                abort_unless($lockedSignature->isPending(), 403, 'Tahap tanda tangan ini belum aktif.');
                abort_unless(! $lockedSignature->tokenExpired(), 403, 'Token approval sudah kedaluwarsa.');

                $lockedSignature->update([
                    'status' => InitialWorkSignature::STATUS_SIGNED,
                    'signature_path' => $signaturePath,
                    'signed_at' => now(),
                    'signed_ip' => $request->ip(),
                    'signed_user_agent' => substr((string) $request->userAgent(), 0, 2000),
                ]);

                $this->signatureService->activateNextSignature($lockedSignature);

                $initialWork = $lockedSignature->initialWork()
                    ->with('signatures')
                    ->first();

                return [
                    'processed' => true,
                    'completed' => $initialWork?->approvalCompleted() ?? false,
                ];
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($signaturePath);

            throw $exception;
        }

        if (! $result['processed']) {
            Storage::disk('public')->delete($signaturePath);

            return redirect()
                ->route('approval.initial-work.show', $token)
                ->with('status', 'Dokumen ini sudah ditandatangani.');
        }

        return redirect()
            ->route('approval.initial-work.show', $token)
            ->with('approval_signed', true)
            ->with('status', $result['completed']
                ? 'Tanda tangan berhasil disimpan. Approval Initial Work selesai.'
                : 'Tanda tangan berhasil disimpan.');
    }

    private function resolveSignatureByToken(string $token): InitialWorkSignature
    {
        return InitialWorkSignature::query()
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();
    }

    private function authorizeSigner(Request $request, InitialWorkSignature $signature): void
    {
        $authenticatedUserId = $request->user()?->id;
        $expectedSignerUserId = $signature->signer_user_id;
        $authorized = $expectedSignerUserId !== null
            && (int) $authenticatedUserId === (int) $expectedSignerUserId;

        if (! $authorized) {
            Log::warning('Initial Work approval signer authorization denied.', [
                'status_code' => Response::HTTP_FORBIDDEN,
                'initial_work_signature_id' => $signature->id,
                'initial_work_id' => $signature->initial_work_id,
                'role_key' => $signature->role_key,
                'role_label' => $signature->role_label,
                'authenticated_user_id' => $authenticatedUserId,
                'authenticated_user_role' => $request->user()?->role,
                'expected_signer_user_id' => $expectedSignerUserId,
            ]);
        }

        abort_unless(
            $authorized,
            Response::HTTP_FORBIDDEN,
            'Link approval ini hanya untuk penanda tangan yang ditetapkan.'
        );
    }

    public function previewAbnormalitas(Request $request, string $token): Response
    {
        return $this->previewOrderDocument($request, $token, OrderDocumentType::Abnormalitas, 'Dokumen abnormalitas tidak ditemukan.');
    }

    public function previewGambarTeknik(Request $request, string $token): Response
    {
        return $this->previewOrderDocument($request, $token, OrderDocumentType::GambarTeknik, 'Dokumen gambar teknik tidak ditemukan.');
    }

    private function previewOrderDocument(Request $request, string $token, OrderDocumentType $type, string $missingMessage): Response
    {
        $signature = $this->resolveSignatureByToken($token);
        $this->authorizeSigner($request, $signature);

        $signature->loadMissing(['initialWork.order.documents']);

        $order = $signature->initialWork->order;
        abort_unless($order, 404, 'Order sumber Initial Work tidak ditemukan.');

        $document = $order->documents->first(fn ($document): bool => $this->documentMatchesType($document, $type));
        abort_unless($document, 404, $missingMessage);

        return app(OrderDocumentController::class)
            ->preview($order, $document, approvalPreview: true);
    }

    private function hasOrderDocument(iterable $documents, OrderDocumentType $type): bool
    {
        foreach ($documents as $document) {
            if ($this->documentMatchesType($document, $type)) {
                return true;
            }
        }

        return false;
    }

    private function documentMatchesType(mixed $document, OrderDocumentType $type): bool
    {
        $documentType = $document->jenis_dokumen;

        return $documentType instanceof OrderDocumentType
            ? $documentType === $type
            : (string) $documentType === $type->value;
    }
}
