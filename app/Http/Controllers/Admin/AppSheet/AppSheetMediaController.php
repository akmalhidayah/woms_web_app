<?php

namespace App\Http\Controllers\Admin\AppSheet;

use App\Http\Controllers\Controller;
use App\Services\AppSheet\GoogleDriveMediaService;
use App\Support\AppSheet\GoogleDriveMedia;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AppSheetMediaController extends Controller
{
    public function show(Request $request, string $key, GoogleDriveMediaService $mediaService): Response
    {
        if ($notModified = $this->notModifiedFromMetadata($request, $key, $mediaService)) {
            return $notModified;
        }

        return $this->mediaResponse($request, $mediaService->media($key));
    }

    public function showDailyReportDisplay(
        Request $request,
        string $key,
        GoogleDriveMediaService $mediaService,
    ): Response
    {
        if ($notModified = $this->notModifiedFromMetadata(
            $request,
            $key,
            $mediaService,
            GoogleDriveMediaService::DAILY_REPORT_COLLECTION,
            GoogleDriveMediaService::VARIANT_DISPLAY,
        )) {
            return $notModified;
        }

        return $this->mediaResponse($request, $mediaService->media(
            $key,
            GoogleDriveMediaService::DAILY_REPORT_COLLECTION,
            GoogleDriveMediaService::VARIANT_DISPLAY,
        ));
    }

    public function showDailyReportDisplayAvatar(
        Request $request,
        string $key,
        GoogleDriveMediaService $mediaService,
    ): Response
    {
        if ($notModified = $this->notModifiedFromMetadata(
            $request,
            $key,
            $mediaService,
            GoogleDriveMediaService::REQUESTER_COLLECTION,
            GoogleDriveMediaService::VARIANT_THUMB,
        )) {
            return $notModified;
        }

        return $this->mediaResponse($request, $mediaService->media(
            $key,
            GoogleDriveMediaService::REQUESTER_COLLECTION,
            GoogleDriveMediaService::VARIANT_THUMB,
        ));
    }

    private function notModifiedFromMetadata(
        Request $request,
        string $key,
        GoogleDriveMediaService $mediaService,
        ?string $collection = null,
        ?string $variant = null,
    ): ?Response {
        if (! $request->headers->has('If-None-Match')) {
            return null;
        }

        $metadata = $mediaService->cachedMetadata($key, $collection, $variant);
        if ($metadata === null) {
            return null;
        }

        $response = response('', 200, [
            'Cache-Control' => 'private, max-age=86400, immutable',
            'Content-Type' => $metadata['mime_type'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setEtag($metadata['etag']);

        return $response->isNotModified($request) ? $response : null;
    }

    private function mediaResponse(Request $request, ?GoogleDriveMedia $media): Response
    {
        abort_if($media === null, 404);

        $response = response($media->contents, 200, [
            'Cache-Control' => 'private, max-age=86400, immutable',
            'Content-Length' => (string) strlen($media->contents),
            'Content-Type' => $media->mimeType,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setEtag(hash('sha256', $media->contents));
        $response->isNotModified($request);

        return $response;
    }
}
