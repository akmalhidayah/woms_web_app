<?php

use App\Http\Controllers\Admin\AppSheet\AppSheetMediaController;
use App\Http\Controllers\Admin\BengkelPicController;
use App\Http\Controllers\Admin\InformationUploadController;
use App\Http\Controllers\Admin\UserImpersonationController;
use App\Http\Controllers\PublicEquipmentInspectionController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    if (request()->user()) {
        return redirect()->route(request()->user()->dashboardRouteName());
    }

    return redirect()->route('login');
})->name('home');

Route::get('display-pekerjaan-bengkel/pics/{bengkel_pic}/avatar', [BengkelPicController::class, 'avatar'])
    ->name('bengkel-pics.avatar');

Route::get('dashboard', function () {
    return redirect()->route(request()->user()->dashboardRouteName());
})
    ->middleware('auth')
    ->name('dashboard');

Route::get('informasi/{informationUpload}/preview', [InformationUploadController::class, 'preview'])
    ->middleware('throttle:60,1')
    ->whereNumber('informationUpload')
    ->name('public.information-upload.preview');

Route::view('display-pekerjaan-bengkel', 'display.bengkel')
    ->name('display.bengkel');

Route::get('display-pekerjaan-bengkel/laporan-harian/media/{key}', [AppSheetMediaController::class, 'showDailyReportDisplay'])
    ->where('key', '[a-f0-9]{64}')
    ->name('display.bengkel.daily-report-media');

Route::get('display-pekerjaan-bengkel/laporan-harian/avatar/{key}', [AppSheetMediaController::class, 'showDailyReportDisplayAvatar'])
    ->where('key', '[a-f0-9]{64}')
    ->name('display.bengkel.daily-report-avatar');

Route::prefix('equipment/q')->name('public.equipment-history.')->middleware('throttle:30,1')->group(function () {
    Route::get('{publicCode}/cilt', [PublicEquipmentInspectionController::class, 'cilt'])
        ->where('publicCode', '[A-Za-z0-9]{32}')
        ->name('cilt');
    Route::get('{publicCode}', [PublicEquipmentInspectionController::class, 'show'])
        ->where('publicCode', '[A-Za-z0-9]{32}')
        ->name('show');
    Route::get('{publicCode}/image', [PublicEquipmentInspectionController::class, 'image'])
        ->where('publicCode', '[A-Za-z0-9]{32}')
        ->name('image');
    Route::get('{publicCode}/pic-photo', [PublicEquipmentInspectionController::class, 'picPhoto'])
        ->where('publicCode', '[A-Za-z0-9]{32}')
        ->name('pic-photo');
    Route::get('{publicCode}/inspections/{inspectionPublicId}/pdf', [PublicEquipmentInspectionController::class, 'pdf'])
        ->where('publicCode', '[A-Za-z0-9]{32}')
        ->whereUuid('inspectionPublicId')
        ->name('pdf');
});

Route::middleware(['auth'])->group(function () {
    Route::post('impersonation/stop', [UserImpersonationController::class, 'stop'])
        ->name('impersonation.stop');

    Route::get('settings', fn () => redirect()->route('settings.profile'));

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Route::redirect('settings/password', 'settings/profile')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/approval.php';
require __DIR__.'/admin.php';
require __DIR__.'/inspector.php';
require __DIR__.'/user.php';
require __DIR__.'/pkm.php';
require __DIR__.'/auth.php';
