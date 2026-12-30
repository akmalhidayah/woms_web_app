<?php

use App\Services\Approvals\ApprovalPreviewFiles;
use App\Services\AppSheet\GoogleDriveMediaService;
use App\Services\Maintenance\MaintenanceSnapshotRepository;
use App\Services\Pdf\GeneratedPdfCache;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('maintenance:scan quick')
    ->everyThirtyMinutes()
    ->withoutOverlapping();

Schedule::command('maintenance:scan deep')
    ->dailyAt((string) config('maintenance.deep_scan_time'))
    ->withoutOverlapping();

Schedule::call(fn () => app(MaintenanceSnapshotRepository::class)->recordHeartbeat())
    ->name('maintenance:scheduler-heartbeat')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::call(fn () => app(ApprovalPreviewFiles::class)->prune())
    ->name('approval:prune-pdf-previews')
    ->daily()
    ->withoutOverlapping();

Schedule::call(fn () => app(GeneratedPdfCache::class)->prune())
    ->name('pdf:prune-generated-cache')
    ->daily()
    ->withoutOverlapping();

Schedule::call(fn () => app(GoogleDriveMediaService::class)->prune())
    ->name('appsheet:prune-drive-media-cache')
    ->daily()
    ->withoutOverlapping();

Schedule::command('woms:sync-consumables')
    ->dailyAt('06:00')
    ->withoutOverlapping();
