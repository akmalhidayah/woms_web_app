<?php

namespace App\Http\Controllers;

use App\Models\EquipmentInspection;
use App\Models\EquipmentInspectionUnit;
use App\Services\Inspector\EquipmentCiltService;
use App\Services\Inspector\EquipmentInspectionPdfService;
use App\Services\Inspector\PublicEquipmentHistoryService;
use App\Support\Inspector\EquipmentInspectionFormImageStorage;
use App\Support\Inspector\EquipmentInspectionPicImageStorage;
use App\Support\Inspector\EquipmentInspectionUnitImageStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicEquipmentInspectionController extends Controller
{
    public function show(string $publicCode, PublicEquipmentHistoryService $history, EquipmentCiltService $cilt): Response
    {
        $unit = $this->publishedUnit($publicCode);

        return response()->view('public.equipment-history', [
            ...$history->history($unit),
            'cilt' => $cilt->describe($unit),
        ], 200, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function image(
        Request $request,
        string $publicCode,
        EquipmentInspectionUnitImageStorage $unitImages,
        EquipmentInspectionFormImageStorage $formImages,
    ): Response {
        $unit = $this->publishedUnit($publicCode);
        $unit->loadMissing('form');
        if ($unit->form?->image_path && $unit->form?->image_sha256) {
            $sha256 = $unit->form->image_sha256;
            $mime = $unit->form->image_mime_type ?: 'image/jpeg';
            $readBinary = fn (): string => $formImages->read($unit->form->image_path, $sha256);
        } elseif ($unit->image_path && $unit->image_sha256) {
            $sha256 = $unit->image_sha256;
            $mime = $unit->image_mime_type ?: 'image/jpeg';
            $readBinary = fn (): string => $unitImages->read($unit->image_path, $sha256);
        } else {
            abort(404);
        }

        return $this->hashedImageResponse($request, $sha256, $mime, $readBinary);
    }

    public function picPhoto(Request $request, string $publicCode, EquipmentInspectionPicImageStorage $images): Response
    {
        $unit = $this->publishedUnit($publicCode);
        $unit->loadMissing('form');
        abort_if(blank($unit->form?->pic_photo_path) || blank($unit->form?->pic_photo_sha256), 404);

        $sha256 = $unit->form->pic_photo_sha256;
        $mime = $unit->form->pic_photo_mime_type ?: 'image/jpeg';

        return $this->hashedImageResponse(
            $request,
            $sha256,
            $mime,
            fn (): string => $images->read($unit->form->pic_photo_path, $sha256),
        );
    }

    /**
     * @param  callable(): string  $readBinary
     */
    private function hashedImageResponse(Request $request, string $sha256, string $mime, callable $readBinary): Response
    {
        $headers = [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-cache, must-revalidate',
            'ETag' => '"'.$sha256.'"',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ];

        $probe = response('', 200, $headers);
        if ($probe->isNotModified($request)) {
            return $probe;
        }

        return response($readBinary(), 200, $headers);
    }

    public function pdf(
        string $publicCode,
        string $inspectionPublicId,
        PublicEquipmentHistoryService $history,
        EquipmentInspectionPdfService $pdf,
    ): Response {
        $unit = $this->publishedUnit($publicCode);
        $inspection = EquipmentInspection::query()
            ->where('public_id', $inspectionPublicId)
            ->whereIn('status', [EquipmentInspection::STATUS_MANAGER, EquipmentInspection::STATUS_APPROVED])
            ->whereHas('unitLink', fn ($query) => $query->where('equipment_inspection_unit_id', $unit->id))
            ->firstOrFail();

        abort_unless($history->isPublishable($inspection, $unit), 404);

        $response = $pdf->response($inspection);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function cilt(string $publicCode, EquipmentCiltService $cilt): Response
    {
        return $cilt->response($this->publishedUnit($publicCode));
    }

    private function publishedUnit(string $publicCode): EquipmentInspectionUnit
    {
        return EquipmentInspectionUnit::query()
            ->where('public_code', $publicCode)
            ->where('public_enabled', true)
            ->where('lifecycle_status', '!=', EquipmentInspectionUnit::STATUS_RETIRED)
            ->firstOrFail();
    }
}
