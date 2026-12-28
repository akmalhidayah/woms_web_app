<?php

namespace App\Http\Controllers\Approval;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadBastDiropsSignedDocumentRequest;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Support\BastApprovalSignatureBuilder;
use App\Support\BastDisplayLabel;
use App\Support\PrivateDocumentStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BastDiropsDocumentUploadController extends Controller
{
    public function __construct(
        private readonly BastApprovalSignatureBuilder $signatureBuilder,
    ) {}

    public function __invoke(UploadBastDiropsSignedDocumentRequest $request, int $lhppId): JsonResponse|RedirectResponse
    {
        $lhpp = LhppBast::query()
            ->with(['garansi', 'parentLhppBast.garansi', 'activeSignature'])
            ->findOrFail($lhppId);
        $signature = $lhpp->activeSignature;
        $errorBag = UploadBastDiropsSignedDocumentRequest::errorBagFor($lhppId);

        if ($signature?->role_key !== 'dirops') {
            throw ValidationException::withMessages([
                'signed_document' => 'Upload PDF hanya tersedia saat tahap DIROPS BAST sedang aktif.',
            ])->errorBag($errorBag);
        }

        $file = $request->file('signed_document');
        $storedPath = PrivateDocumentStorage::storeUploadedFile(
            $file,
            'bast/dirops-signed/'.$lhpp->nomor_order.'/'.$lhpp->termin_type,
            'dirops-signed-'.now()->format('YmdHis').'-'.Str::uuid().'.pdf',
        );

        if ($storedPath === false) {
            throw ValidationException::withMessages([
                'signed_document' => 'PDF sudah diterima, tetapi gagal disimpan. Silakan coba lagi.',
            ])->errorBag($errorBag);
        }

        try {
            $processed = DB::transaction(function () use ($request, $signature, $file, $storedPath, $errorBag): bool {
                $lockedSignature = LhppBastSignature::query()
                    ->whereKey($signature->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedSignature->isSigned()) {
                    return false;
                }

                if (! $lockedSignature->isPending() || $lockedSignature->role_key !== 'dirops') {
                    throw ValidationException::withMessages([
                        'signed_document' => 'Tahap DIROPS BAST sudah berubah. Muat ulang halaman untuk melihat status terbaru.',
                    ])->errorBag($errorBag);
                }

                $lockedSignature->update([
                    'status' => LhppBastSignature::STATUS_SIGNED,
                    'opened_at' => $lockedSignature->opened_at ?: now(),
                    'signed_at' => now(),
                    'signed_document_path' => $storedPath,
                    'signed_document_original_name' => $file->getClientOriginalName(),
                    'signed_document_mime_type' => 'application/pdf',
                    'signed_document_uploaded_at' => now(),
                    'signed_ip' => $request->ip(),
                    'signed_user_agent' => substr((string) $request->userAgent(), 0, 2000),
                ]);

                $this->signatureBuilder->activateNextSignature($lockedSignature);

                return true;
            });
        } catch (Throwable $exception) {
            PrivateDocumentStorage::delete($storedPath);

            throw $exception;
        }

        if (! $processed) {
            PrivateDocumentStorage::delete($storedPath);
        }

        $garansiMonths = $lhpp->termin_type === 'termin_2'
            ? $lhpp->parentLhppBast?->garansi?->garansi_months
            : $lhpp->garansi?->garansi_months;
        $message = sprintf(
            'Dokumen final DIROPS %s untuk order %s %s diunggah.',
            BastDisplayLabel::bastLabel($lhpp->termin_type, $garansiMonths, false),
            $lhpp->nomor_order,
            $processed ? 'berhasil' : 'sudah pernah',
        );

        if ($request->expectsJson()) {
            $request->session()->flash('status', $message);

            return response()->json(['message' => $message]);
        }

        $indexRoute = $request->routeIs('admin.lhpp.dirops-document.upload')
            ? 'admin.lhpp.index'
            : 'pkm.lhpp.index';

        return redirect()->route($indexRoute)->with('status', $message);
    }
}
