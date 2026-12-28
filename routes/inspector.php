<?php

use App\Http\Controllers\Inspector\EquipmentFormController;
use App\Http\Controllers\Inspector\EquipmentInspectionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::prefix('inspector')->name('inspector.')->middleware('role:inspector')->group(function () {
        Route::get('equipment-forms', [EquipmentFormController::class, 'index'])->name('equipment-forms.index');
        Route::get('equipment-forms/{equipmentForm}/image', [EquipmentFormController::class, 'image'])->name('equipment-forms.image');
        Route::get('equipment-forms/{equipmentForm}', [EquipmentFormController::class, 'show'])->name('equipment-forms.show');
        Route::post('equipment-forms/{equipmentForm}', [EquipmentInspectionController::class, 'store'])->name('inspections.store');
        Route::post('equipment-forms/{equipmentForm}/sign', [EquipmentInspectionController::class, 'storeAndSign'])->name('inspections.store-and-sign');
        Route::get('inspections', [EquipmentInspectionController::class, 'index'])->name('inspections.index');
        Route::get('inspections/{inspection}', [EquipmentInspectionController::class, 'show'])->name('inspections.show');
        Route::put('inspections/{inspection}', [EquipmentInspectionController::class, 'update'])->name('inspections.update');
        Route::delete('inspections/{inspection}', [EquipmentInspectionController::class, 'destroy'])->name('inspections.destroy');
        Route::put('inspections/{inspection}/sign', [EquipmentInspectionController::class, 'updateAndSign'])->name('inspections.update-and-sign');
        Route::post('inspections/{inspection}/sign', [EquipmentInspectionController::class, 'sign'])->name('inspections.sign');
        Route::post('inspections/{inspection}/revise', [EquipmentInspectionController::class, 'revise'])->name('inspections.revise');
        Route::get('inspections/{inspection}/pdf', [EquipmentInspectionController::class, 'pdf'])->name('inspections.pdf');
        Route::get('inspections/{inspection}/attachments/{attachment}', [EquipmentInspectionController::class, 'attachment'])->whereNumber('attachment')->name('inspections.attachments.show');
        Route::get('inspections/{inspection}/signature', [EquipmentInspectionController::class, 'signature'])->name('inspections.signature');
    });
});
