<?php

use App\Http\Controllers\Approval\BastSignatureController;
use App\Http\Controllers\Approval\EquipmentInspectionController;
use App\Http\Controllers\Approval\HppSignatureController;
use App\Http\Controllers\Approval\InitialWorkSignatureController;
use App\Http\Controllers\Approval\QualityControlSignatureController;
use App\Http\Controllers\Approval\WorkshopHandoverSignatureController;
use App\Http\Controllers\ApprovalDocumentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::prefix('approval/equipment-inspection')->name('approval.equipment-inspection.')->middleware('role:approver')->group(function () {
        Route::get('{token}', [EquipmentInspectionController::class, 'show'])->name('show');
        Route::post('{token}', [EquipmentInspectionController::class, 'decide'])->middleware('throttle:20,1')->name('decide');
        Route::get('{token}/pdf', [EquipmentInspectionController::class, 'pdf'])->name('pdf');
    });

    Route::get('approval/initial-work/{token}', [InitialWorkSignatureController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('approval.initial-work.show');
    Route::post('approval/initial-work/{token}', [InitialWorkSignatureController::class, 'sign'])
        ->middleware('throttle:20,1')
        ->name('approval.initial-work.sign');
    Route::get('approval/initial-work/{token}/pdf', [InitialWorkSignatureController::class, 'pdf'])
        ->middleware('throttle:60,1')
        ->name('approval.initial-work.pdf');
    Route::get('approval/initial-work/{token}/abnormalitas', [InitialWorkSignatureController::class, 'previewAbnormalitas'])
        ->middleware('throttle:60,1')
        ->name('approval.initial-work.abnormalitas');
    Route::get('approval/initial-work/{token}/gambar-teknik', [InitialWorkSignatureController::class, 'previewGambarTeknik'])
        ->middleware('throttle:60,1')
        ->name('approval.initial-work.gambar-teknik');

    Route::get('approval/quality-control/{token}', [QualityControlSignatureController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('approval.quality-control.show');
    Route::post('approval/quality-control/{token}', [QualityControlSignatureController::class, 'sign'])
        ->middleware('throttle:20,1')
        ->name('approval.quality-control.sign');
    Route::get('approval/quality-control/{token}/pdf', [QualityControlSignatureController::class, 'pdf'])
        ->middleware('throttle:60,1')
        ->name('approval.quality-control.pdf');

    Route::get('approval/hpp/{token}', [HppSignatureController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('approval.hpp.show');
    Route::post('approval/hpp/{token}', [HppSignatureController::class, 'sign'])
        ->middleware('throttle:20,1')
        ->name('approval.hpp.sign');
    Route::get('approval/hpp/{token}/pdf', [HppSignatureController::class, 'pdf'])
        ->middleware('throttle:60,1')
        ->name('approval.hpp.pdf');
    Route::get('approval/hpp/{token}/abnormalitas', [HppSignatureController::class, 'previewAbnormalitas'])
        ->middleware('throttle:60,1')
        ->name('approval.hpp.abnormalitas');
    Route::get('approval/hpp/{token}/gambar-teknik', [HppSignatureController::class, 'previewGambarTeknik'])
        ->middleware('throttle:60,1')
        ->name('approval.hpp.gambar-teknik');

    Route::get('approval/bast/{token}', [BastSignatureController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('approval.bast.show');
    Route::post('approval/bast/{token}', [BastSignatureController::class, 'sign'])
        ->middleware('throttle:20,1')
        ->name('approval.bast.sign');
    Route::get('approval/bast/{token}/pdf', [BastSignatureController::class, 'pdf'])
        ->middleware('throttle:60,1')
        ->name('approval.bast.pdf');
    Route::get('approval/bast/{token}/hpp', [BastSignatureController::class, 'previewHpp'])
        ->middleware('throttle:60,1')
        ->name('approval.bast.hpp');
    Route::get('approval/bast/{token}/abnormalitas', [BastSignatureController::class, 'previewAbnormalitas'])
        ->middleware('throttle:60,1')
        ->name('approval.bast.abnormalitas');
    Route::get('approval/bast/{token}/termin-1', [BastSignatureController::class, 'previewTerminOne'])
        ->middleware('throttle:60,1')
        ->name('approval.bast.termin-one');

    Route::get('approval/workshop-handover/{token}', [WorkshopHandoverSignatureController::class, 'show'])
        ->middleware('throttle:60,1')
        ->name('approval.workshop-handover.show');
    Route::post('approval/workshop-handover/{token}', [WorkshopHandoverSignatureController::class, 'sign'])
        ->middleware('throttle:20,1')
        ->name('approval.workshop-handover.sign');
    Route::get('approval/workshop-handover/{token}/pdf', [WorkshopHandoverSignatureController::class, 'pdf'])
        ->middleware('throttle:60,1')
        ->name('approval.workshop-handover.pdf');
    Route::get('approval/workshop-handover/{token}/photo/{index}', [WorkshopHandoverSignatureController::class, 'photo'])
        ->middleware('throttle:60,1')
        ->whereNumber('index')
        ->name('approval.workshop-handover.photo');

    Route::get('approval-documents', [ApprovalDocumentController::class, 'index'])
        ->middleware('role:approver')
        ->name('approval-documents.index');
    Route::get('approval-documents/{type}/{id}/open', [ApprovalDocumentController::class, 'open'])
        ->middleware('role:approver')
        ->where('type', 'hpp|bast|initial_work|quality_control|equipment_inspection|workshop_handover')
        ->whereNumber('id')
        ->name('approval-documents.open');
});
