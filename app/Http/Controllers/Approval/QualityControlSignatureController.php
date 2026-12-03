<?php

namespace App\Http\Controllers\Approval;

use App\Http\Controllers\Admin\Orders\OrderWorkshopQualityControlController;
use App\Http\Controllers\Controller;
use App\Models\QualityControlReport;
use App\Models\QualityControlSignature;
use App\Services\QualityControl\QualityControlSignatureService;
use App\Support\RecentApprovalSignatureResolver;
use App\Support\SignatureImageStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class QualityControlSignatureController extends Controller
{
    public function __construct(
        private readonly QualityControlSignatureService $signatureService,
        private readonly RecentApprovalSignatureResolver $recentSignatureResolver,
    ) {}

    public function show(Request $request, string $token): View
    {
        $signature = $this->resolveSignatureByToken($token);
        $this->authorizeSigner($request, $signature);

        $signature->loadMissing([
            'qualityControlReport.order',
            'signer',
        ]);

        return view('approval.quality-control-signature', [
            'signature' => $signature,
            'token' => $token,
            'isExpired' => $signature->isPending() && $signature->tokenExpired(),
            'qualityControlPdfUrl' => route('approval.quality-control.pdf', $token),
            'recentSignatureDataUrl' => $this->recentSignatureResolver->latestFullSignatureForUser($request->user()),
        ]);
    }

    public function pdf(Request $request, string $token): Response
    {
        $signature = $this->resolveSignatureByToken($token);
        $this->authorizeSigner($request, $signature);

        $signature->loadMissing([
            'qualityControlReport.order',
            'qualityControlReport.files',
            'qualityControlReport.signatures',
            'signer',
        ]);

        $report = $signature->qualityControlReport;

        return app(OrderWorkshopQualityControlController::class)
            ->pdf($report->order, $report, approvalPreview: true);
    }

    public function sign(Request $request, string $token): RedirectResponse
    {
        $signature = $this->resolveSignatureByToken($token);
        $this->authorizeSigner($request, $signature);

        if ($signature->isSigned()) {
            return redirect()
                ->route('approval.quality-control.show', $token)
                ->with('status', 'Dokumen QC ini sudah ditandatangani.');
        }

        abort_unless($signature->isPending(), 403, 'Tahap tanda tangan QC ini belum aktif.');
        abort_unless(! $signature->tokenExpired(), 403, 'Token approval QC sudah kedaluwarsa.');

        $validated = $request->validate([
            'signature_file' => ['nullable', 'file', 'mimetypes:image/png,image/jpeg', 'max:2048'],
            'signature_data' => ['nullable', 'string'],
        ]);

        $signaturePath = SignatureImageStorage::storeFromRequest(
            $request,
            'quality-control-signatures/'.$signature->quality_control_report_id,
            $signature->role_key,
        );

        try {
            $result = DB::transaction(function () use ($request, $signature, $signaturePath): array {
                $lockedSignature = QualityControlSignature::query()
                    ->whereKey($signature->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->authorizeSigner($request, $lockedSignature);

                if ($lockedSignature->isSigned()) {
                    return ['processed' => false];
                }

                abort_unless($lockedSignature->isPending(), 403, 'Tahap tanda tangan QC ini belum aktif.');
                abort_unless(! $lockedSignature->tokenExpired(), 403, 'Token approval QC sudah kedaluwarsa.');

                $lockedSignature->update([
                    'status' => QualityControlSignature::STATUS_SIGNED,
                    'signature_data' => $signaturePath,
                    'signed_at' => now(),
                    'signed_ip' => $request->ip(),
                    'signed_user_agent' => substr((string) $request->userAgent(), 0, 2000),
                ]);

                $this->signatureService->activateNextSignature($lockedSignature);

                $report = $lockedSignature->qualityControlReport()
                    ->with('signatures')
                    ->lockForUpdate()
                    ->first();

                if ($report?->approvalCompleted()) {
                    $report->update(['status' => QualityControlReport::STATUS_SUBMITTED]);
                }

                return [
                    'processed' => true,
                    'completed' => $report?->approvalCompleted() ?? false,
                ];
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($signaturePath);

            throw $exception;
        }

        if (! $result['processed']) {
            Storage::disk('public')->delete($signaturePath);

            return redirect()
                ->route('approval.quality-control.show', $token)
                ->with('status', 'Dokumen QC ini sudah ditandatangani.');
        }

        return redirect()
            ->route('approval.quality-control.show', $token)
            ->with('approval_signed', true)
            ->with('status', $result['completed']
                ? 'Tanda tangan QC berhasil disimpan. Approval Quality Control selesai.'
                : 'Tanda tangan QC berhasil disimpan.');
    }

    private function resolveSignatureByToken(string $token): QualityControlSignature
    {
        return QualityControlSignature::query()
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();
    }

    private function authorizeSigner(Request $request, QualityControlSignature $signature): void
    {
        $authenticatedUserId = $request->user()?->id;
        $expectedSignerUserId = $signature->signer_user_id;
        $authorized = $expectedSignerUserId !== null
            && (int) $authenticatedUserId === (int) $expectedSignerUserId;

        if (! $authorized) {
            Log::warning('Quality Control approval signer authorization denied.', [
                'status_code' => Response::HTTP_FORBIDDEN,
                'quality_control_signature_id' => $signature->id,
                'quality_control_report_id' => $signature->quality_control_report_id,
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
            'Link approval QC ini hanya untuk penanda tangan yang ditetapkan.'
        );
    }
}
