<?php

use App\Http\Controllers\Admin\AccessControlController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\ApprovalSignatureReassignmentController;
use App\Http\Controllers\Admin\AppSheet\AppSheetController;
use App\Http\Controllers\Admin\AppSheet\AppSheetMediaController;
use App\Http\Controllers\Admin\AppSheet\ConsumableTransactionController;
use App\Http\Controllers\Admin\AppSheet\DailyReportController;
use App\Http\Controllers\Admin\AppSheet\GoogleOAuthController;
use App\Http\Controllers\Admin\AppSheet\StockUpdateController;
use App\Http\Controllers\Admin\BengkelPicController;
use App\Http\Controllers\Admin\BengkelTaskController;
use App\Http\Controllers\Admin\BudgetVerificationController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FabricationConstructionContractController;
use App\Http\Controllers\Admin\GaransiController;
use App\Http\Controllers\Admin\GlobalSearchController;
use App\Http\Controllers\Admin\Hpp\HppController;
use App\Http\Controllers\Admin\HppApprovalSettingController;
use App\Http\Controllers\Admin\InformationUploadController;
use App\Http\Controllers\Admin\LhppController as AdminLhppController;
use App\Http\Controllers\Admin\LpjPplController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\Orders\InitialWorkController as AdminInitialWorkController;
use App\Http\Controllers\Admin\Orders\OrderDocumentController;
use App\Http\Controllers\Admin\Orders\OrderScopeOfWorkController;
use App\Http\Controllers\Admin\OutlineAgreementController;
use App\Http\Controllers\Admin\OutlineAgreementMonthlyRealizationController;
use App\Http\Controllers\Admin\PurchaseOrderController;
use App\Http\Controllers\Admin\StructureOrganizationController;
use App\Http\Controllers\Admin\UserImpersonationController;
use App\Http\Controllers\Admin\UserPanelController;
use App\Http\Controllers\Admin\WorkshopHandoverController;
use App\Http\Controllers\Admin\WorkshopQualityControlController;
use App\Http\Controllers\Approval\BastDiropsDocumentUploadController;
use App\Http\Controllers\Approval\BastSignatureController;
use App\Http\Controllers\Approval\HppSignatureController;
use App\Http\Controllers\Approval\InitialWorkSignatureController;
use App\Http\Controllers\Approval\QualityControlSignatureController;
use App\Http\Controllers\Approval\WorkshopHandoverSignatureController;
use App\Http\Controllers\ApprovalDocumentController;
use App\Http\Controllers\Inspector\EquipmentFormController;
use App\Http\Controllers\Inspector\EquipmentInspectionController;
use App\Http\Controllers\Pkm\DashboardController as PkmDashboardController;
use App\Http\Controllers\Pkm\GlobalSearchController as PkmGlobalSearchController;
use App\Http\Controllers\Pkm\DocumentsController as PkmDocumentsController;
use App\Http\Controllers\Pkm\HppDraftController;
use App\Http\Controllers\Pkm\JobWaitingController;
use App\Http\Controllers\Pkm\LhppController;
use App\Http\Controllers\Pkm\PkmNotificationController;
use App\Http\Controllers\Pkm\UserPanelController as PkmUserPanelController;
use App\Http\Controllers\Pkm\VendorStructureController as PkmVendorStructureController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicEquipmentInspectionController;
use App\Http\Controllers\User\OrderTrackingController;
use App\Http\Controllers\User\UserNotificationController;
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
    Route::prefix('approval/equipment-inspection')->name('approval.equipment-inspection.')->middleware('role:approver')->group(function () {
        Route::get('{token}', [\App\Http\Controllers\Approval\EquipmentInspectionController::class, 'show'])->name('show');
        Route::post('{token}', [\App\Http\Controllers\Approval\EquipmentInspectionController::class, 'decide'])->middleware('throttle:20,1')->name('decide');
        Route::get('{token}/pdf', [\App\Http\Controllers\Approval\EquipmentInspectionController::class, 'pdf'])->name('pdf');
    });
    Route::prefix('admin/inspections')->name('admin.inspections.')->middleware(['role:admin', 'admin_menu:inspeksi'])->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'index'])->name('index');
        Route::post('approvals/resend-all', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'resendAllApprovals'])->middleware('throttle:3,1')->name('approvals.resend-all');
        Route::post('approvals/regenerate-expired-all', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'regenerateExpiredApprovals'])->middleware('throttle:3,1')->name('approvals.regenerate-expired-all');
        Route::get('{inspection}', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'show'])->name('show');
        Route::get('{inspection}/remarks', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'remarks'])->name('remarks');
        Route::get('{inspection}/approval-progress', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'approvalProgress'])->name('approval-progress');
        Route::delete('{inspection}', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'destroy'])->name('destroy');
        Route::get('{inspection}/pdf', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'pdf'])->name('pdf');
        Route::get('{inspection}/attachments/{attachment}', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'attachment'])->whereNumber('attachment')->name('attachment');
        Route::post('{inspection}/recover', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'recover'])->middleware('throttle:3,1')->name('recover');
        Route::post('{inspection}/approvals/{approval}/resend', [\App\Http\Controllers\Admin\EquipmentInspectionController::class, 'resend'])->whereNumber('approval')->middleware('throttle:3,1')->name('resend');
    });
    Route::prefix('admin/inspection-forms')->name('admin.inspection-forms.')->middleware(['role:admin', 'admin_menu:inspeksi'])->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'index'])->name('index');
        Route::get('create', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'store'])->name('store');
        Route::put('{equipmentInspectionForm}/qr', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'saveQr'])->name('qr.save');
        Route::get('{equipmentInspectionForm}/preview', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'preview'])->name('preview');
        Route::get('{equipmentInspectionForm}/edit', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'edit'])->name('edit');
        Route::put('{equipmentInspectionForm}', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'update'])->name('update');
        Route::patch('{equipmentInspectionForm}/activate', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'activate'])->name('activate');
        Route::patch('{equipmentInspectionForm}/deactivate', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'deactivate'])->name('deactivate');
        Route::get('{equipmentInspectionForm}/image', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'image'])->name('image');
        Route::get('{equipmentInspectionForm}/pic-photo', [\App\Http\Controllers\Admin\EquipmentInspectionFormController::class, 'picPhoto'])->name('pic-photo');
    });
    Route::prefix('admin/inspection-units')->name('admin.inspection-units.')->middleware(['role:admin', 'admin_menu:inspeksi'])->group(function () {
        Route::post('{equipmentInspectionUnit}/cilt', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'storeCilt'])->name('cilt.store');
        Route::get('{equipmentInspectionUnit}/cilt', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'previewCilt'])->name('cilt.preview');
        Route::delete('{equipmentInspectionUnit}/cilt', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'deleteCilt'])->name('cilt.destroy');
        Route::get('/', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'index'])->name('index');
        Route::get('create', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'store'])->name('store');
        Route::get('labels/active', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'activeLabels'])->name('labels.active');
        Route::get('{equipmentInspectionUnit}', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'show'])->name('show');
        Route::get('{equipmentInspectionUnit}/edit', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'edit'])->name('edit');
        Route::put('{equipmentInspectionUnit}', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'update'])->name('update');
        Route::patch('{equipmentInspectionUnit}/public-access', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'togglePublic'])->name('public-access');
        Route::patch('{equipmentInspectionUnit}/retire', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'retire'])->name('retire');
        Route::post('{equipmentInspectionUnit}/rotate-public-code', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'rotate'])->middleware('throttle:3,1')->name('rotate');
        Route::post('{equipmentInspectionUnit}/legacy-links', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'linkLegacy'])->name('legacy-links.store');
        Route::get('{equipmentInspectionUnit}/image', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'image'])->name('image');
        Route::get('{equipmentInspectionUnit}/qr.svg', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'qr'])->name('qr');
        Route::get('{equipmentInspectionUnit}/label', [\App\Http\Controllers\Admin\EquipmentInspectionUnitController::class, 'label'])->name('label');
    });
    Route::post('impersonation/stop', [UserImpersonationController::class, 'stop'])
        ->name('impersonation.stop');

    Route::get('approval/initial-work/{token}', [InitialWorkSignatureController::class, 'show'])
        ->name('approval.initial-work.show');
    Route::post('approval/initial-work/{token}', [InitialWorkSignatureController::class, 'sign'])
        ->name('approval.initial-work.sign');
    Route::get('approval/initial-work/{token}/pdf', [InitialWorkSignatureController::class, 'pdf'])
        ->name('approval.initial-work.pdf');
    Route::get('approval/initial-work/{token}/abnormalitas', [InitialWorkSignatureController::class, 'previewAbnormalitas'])
        ->name('approval.initial-work.abnormalitas');
    Route::get('approval/initial-work/{token}/gambar-teknik', [InitialWorkSignatureController::class, 'previewGambarTeknik'])
        ->name('approval.initial-work.gambar-teknik');
    Route::get('approval/quality-control/{token}', [QualityControlSignatureController::class, 'show'])
        ->name('approval.quality-control.show');
    Route::post('approval/quality-control/{token}', [QualityControlSignatureController::class, 'sign'])
        ->name('approval.quality-control.sign');
    Route::get('approval/quality-control/{token}/pdf', [QualityControlSignatureController::class, 'pdf'])
        ->name('approval.quality-control.pdf');
    Route::get('approval/hpp/{token}', [HppSignatureController::class, 'show'])
        ->name('approval.hpp.show');
    Route::post('approval/hpp/{token}', [HppSignatureController::class, 'sign'])
        ->name('approval.hpp.sign');
    Route::get('approval/hpp/{token}/pdf', [HppSignatureController::class, 'pdf'])
        ->name('approval.hpp.pdf');
    Route::get('approval/hpp/{token}/abnormalitas', [HppSignatureController::class, 'previewAbnormalitas'])
        ->name('approval.hpp.abnormalitas');
    Route::get('approval/hpp/{token}/gambar-teknik', [HppSignatureController::class, 'previewGambarTeknik'])
        ->name('approval.hpp.gambar-teknik');
    Route::get('approval/bast/{token}', [BastSignatureController::class, 'show'])
        ->name('approval.bast.show');
    Route::post('approval/bast/{token}', [BastSignatureController::class, 'sign'])
        ->name('approval.bast.sign');
    Route::get('approval/bast/{token}/pdf', [BastSignatureController::class, 'pdf'])
        ->name('approval.bast.pdf');
    Route::get('approval/bast/{token}/hpp', [BastSignatureController::class, 'previewHpp'])
        ->name('approval.bast.hpp');
    Route::get('approval/bast/{token}/abnormalitas', [BastSignatureController::class, 'previewAbnormalitas'])
        ->name('approval.bast.abnormalitas');
    Route::get('approval/bast/{token}/termin-1', [BastSignatureController::class, 'previewTerminOne'])
        ->name('approval.bast.termin-one');
    Route::get('approval/workshop-handover/{token}', [WorkshopHandoverSignatureController::class, 'show'])
        ->name('approval.workshop-handover.show');
    Route::post('approval/workshop-handover/{token}', [WorkshopHandoverSignatureController::class, 'sign'])
        ->name('approval.workshop-handover.sign');
    Route::get('approval/workshop-handover/{token}/pdf', [WorkshopHandoverSignatureController::class, 'pdf'])
        ->name('approval.workshop-handover.pdf');
    Route::get('approval/workshop-handover/{token}/photo/{index}', [WorkshopHandoverSignatureController::class, 'photo'])
        ->whereNumber('index')
        ->name('approval.workshop-handover.photo');

    Route::get('admin/dashboard', AdminDashboardController::class)
        ->middleware('role:admin')
        ->name('admin.dashboard');
    Route::get('admin/global-search', GlobalSearchController::class)
        ->middleware(['role:admin', 'throttle:30,1'])
        ->name('admin.global-search.index');
    Route::get('admin/get-years', [AdminDashboardController::class, 'years'])
        ->middleware('role:admin')
        ->name('admin.dashboard.years');
    Route::get('admin/realisasi-biaya', [AdminDashboardController::class, 'realizationChart'])
        ->middleware('role:admin')
        ->name('admin.dashboard.realization-chart');
    Route::get('admin/profile', [ProfileController::class, 'editAdmin'])
        ->middleware('role:admin')
        ->name('admin.profile.edit');
    Route::patch('admin/profile', [ProfileController::class, 'updateAdmin'])
        ->middleware('role:admin')
        ->name('admin.profile.update');
    Route::patch('admin/profile/password', [ProfileController::class, 'updateAdminPassword'])
        ->middleware('role:admin')
        ->name('admin.profile.password.update');
    Route::post('admin/notifications/read', [AdminNotificationController::class, 'read'])
        ->middleware('role:admin')
        ->name('admin.notifications.read');
    Route::post('admin/notifications/read-all', [AdminNotificationController::class, 'readAll'])
        ->middleware('role:admin')
        ->name('admin.notifications.read-all');
    Route::get('admin/notifications/action-feed', [AdminNotificationController::class, 'actionFeed'])
        ->middleware('role:admin')
        ->name('admin.notifications.action-feed');
    Route::get('admin/notifications/panel', [AdminNotificationController::class, 'panel'])
        ->middleware('role:admin')
        ->name('admin.notifications.panel');

    Route::prefix('admin/appsheet')
        ->name('admin.appsheet.')
        ->middleware('role:admin')
        ->group(function () {
            Route::middleware('admin_menu:appsheet_history_consumable,appsheet_stock_consumable,daily_report')->group(function () {
                Route::get('google/connect', [GoogleOAuthController::class, 'connect'])
                    ->name('google.connect');
                Route::get('google/callback', [GoogleOAuthController::class, 'callback'])
                    ->name('google.callback');
                Route::get('media/{key}', [AppSheetMediaController::class, 'show'])
                    ->where('key', '[a-f0-9]{64}')
                    ->name('media.show');
            });

            Route::middleware('admin_menu:appsheet_history_consumable')->group(function () {
                Route::get('history-consumable', [AppSheetController::class, 'historyConsumable'])
                    ->name('history-consumable.index');
                Route::post('history-consumable/transactions', [ConsumableTransactionController::class, 'store'])
                    ->name('history-consumable.transactions.store');
            });

            Route::middleware('admin_menu:appsheet_stock_consumable')->group(function () {
                Route::get('stock-consumable', [AppSheetController::class, 'stockConsumable'])
                    ->name('stock-consumable.index');
                Route::get('stock-consumable-gudang', [AppSheetController::class, 'stockConsumableGudang'])
                    ->name('stock-consumable-gudang.index');
                Route::get('stock-material-bms', [AppSheetController::class, 'stockMaterialBms'])
                    ->name('stock-material-bms.index');
                Route::get('stock-material-gudang', [AppSheetController::class, 'stockMaterialGudang'])
                    ->name('stock-material-gudang.index');
                Route::patch('stock/{stockKind}', StockUpdateController::class)
                    ->whereIn('stockKind', [
                        'consumable-bms',
                        'consumable-gudang',
                        'material-bms',
                        'material-gudang',
                    ])
                    ->name('stock.update');
            });
        });

    Route::get('admin/laporan-harian', DailyReportController::class)
        ->middleware(['role:admin', 'admin_menu:daily_report'])
        ->name('admin.daily-report.index');

    Route::get('admin/access-control', [AccessControlController::class, 'index'])
        ->middleware(['role:admin', 'admin_role:super_admin'])
        ->name('admin.access-control.index');

    Route::prefix('admin/maintenance')
        ->name('admin.maintenance.')
        ->middleware(['role:admin', 'admin_role:super_admin'])
        ->group(function () {
            Route::get('/', [MaintenanceController::class, 'index'])->name('index');
            Route::post('scan/quick', [MaintenanceController::class, 'quickScan'])
                ->middleware('throttle:180,1')
                ->name('scan.quick');
            Route::post('scan/deep/start', [MaintenanceController::class, 'startDeepScan'])
                ->middleware('throttle:180,1')
                ->name('scan.deep.start');
            Route::post('scan/deep/step', [MaintenanceController::class, 'stepDeepScan'])
                ->middleware('throttle:180,1')
                ->name('scan.deep.step');
            Route::post('scan/deep/finalize', [MaintenanceController::class, 'finalizeDeepScan'])
                ->middleware('throttle:180,1')
                ->name('scan.deep.finalize');
            Route::post('scan/deep/cancel', [MaintenanceController::class, 'cancelDeepScan'])
                ->middleware('throttle:180,1')
                ->name('scan.deep.cancel');
        });
    Route::put('admin/access-control', [AccessControlController::class, 'update'])
        ->middleware(['role:admin', 'admin_role:super_admin'])
        ->name('admin.access-control.update');

    Route::get('admin/upload-informasi', [InformationUploadController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:upload_informasi'])
        ->name('admin.information-upload.index');
    Route::post('admin/upload-informasi', [InformationUploadController::class, 'store'])
        ->middleware(['role:admin', 'admin_menu:upload_informasi'])
        ->name('admin.information-upload.store');
    Route::get('admin/upload-informasi/{informationUpload}/preview', [InformationUploadController::class, 'preview'])
        ->middleware(['role:admin', 'admin_menu:upload_informasi'])
        ->name('admin.information-upload.preview');
    Route::get('admin/upload-informasi/{informationUpload}/download', [InformationUploadController::class, 'download'])
        ->middleware(['role:admin', 'admin_menu:upload_informasi'])
        ->name('admin.information-upload.download');
    Route::delete('admin/upload-informasi/{informationUpload}', [InformationUploadController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:upload_informasi'])
        ->name('admin.information-upload.destroy');

    Route::get('admin/verifikasi-anggaran', [BudgetVerificationController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:verifikasi_anggaran'])
        ->name('admin.budget-verification.index');
    Route::get('admin/verifikasi-anggaran/{hpp:nomor_order}/dokumen-hpp-abnormalitas', [BudgetVerificationController::class, 'mergedDocument'])
        ->middleware(['role:admin', 'admin_menu:verifikasi_anggaran'])
        ->name('admin.budget-verification.merged-document');
    Route::patch('admin/verifikasi-anggaran/{hpp:nomor_order}', [BudgetVerificationController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:verifikasi_anggaran'])
        ->name('admin.budget-verification.update');

    Route::get('admin/purchase-order', [PurchaseOrderController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:purchase_order'])
        ->name('admin.purchase-order.index');
    Route::post('admin/purchase-order/estimate-approval/approve-all', [PurchaseOrderController::class, 'approveAllEstimates'])
        ->middleware(['role:admin', 'admin_menu:purchase_order'])
        ->name('admin.purchase-order.estimate-approval.approve-all');
    Route::patch('admin/purchase-order/{hpp:nomor_order}', [PurchaseOrderController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:purchase_order'])
        ->name('admin.purchase-order.update');
    Route::get('admin/purchase-order/{hpp:nomor_order}/document', [PurchaseOrderController::class, 'document'])
        ->middleware(['role:admin', 'admin_menu:purchase_order'])
        ->name('admin.purchase-order.document');

    Route::get('admin/lhpp', [AdminLhppController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->name('admin.lhpp.index');
    Route::patch('admin/lhpp/{lhppId}/quality-control', [AdminLhppController::class, 'updateQualityControl'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->whereNumber('lhppId')
        ->name('admin.lhpp.quality-control');
    Route::delete('admin/lhpp/{lhppBast}', [AdminLhppController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->whereNumber('lhppBast')
        ->name('admin.lhpp.destroy');
    Route::patch('admin/approval-signatures/bast/{signature}/reassign', [ApprovalSignatureReassignmentController::class, 'bast'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->whereNumber('signature')
        ->name('admin.approval-signatures.bast.reassign');
    Route::post('admin/lhpp/{lhppBast}/signatures/{signature}/rollback', [AdminLhppController::class, 'rollbackSignature'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->whereNumber(['lhppBast', 'signature'])
        ->name('admin.lhpp.approval-signatures.rollback');
    Route::get('admin/lhpp/{nomorOrder}/{termin}/pdf', [AdminLhppController::class, 'pdfByOrder'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->where('termin', 'termin-1|termin-2')
        ->name('admin.lhpp.pdf');
    Route::get('admin/lhpp/{lhppId}/pdf', [AdminLhppController::class, 'pdf'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->whereNumber('lhppId')
        ->name('admin.lhpp.pdf.legacy');
    Route::get('admin/lhpp/{lhppId}/dirops-signed-document', [AdminLhppController::class, 'diropsSignedDocument'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->whereNumber('lhppId')
        ->name('admin.lhpp.dirops-document.show');
    Route::post('admin/lhpp/{lhppId}/dirops-signed-document', BastDiropsDocumentUploadController::class)
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->whereNumber('lhppId')
        ->name('admin.lhpp.dirops-document.upload');
    Route::post('admin/lhpp/{lhppId}/resend-active-approval', [AdminLhppController::class, 'resendActiveApproval'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->whereNumber('lhppId')
        ->name('admin.lhpp.approval.resend');
    Route::post('admin/lhpp/resend-all-active-approvals', [AdminLhppController::class, 'resendAllActiveApprovals'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->name('admin.lhpp.approval.resend-all');
    Route::post('admin/lhpp/regenerate-all-expired-approval-tokens', [AdminLhppController::class, 'regenerateAllExpiredApprovalTokens'])
        ->middleware(['role:admin', 'admin_menu:lhpp_bast'])
        ->name('admin.lhpp.approval-token.regenerate-expired-all');
    Route::get('admin/lpj', [LpjPplController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:lpj_ppl'])
        ->name('admin.lpj.index');
    Route::patch('admin/lpj/{lhppId}', [LpjPplController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:lpj_ppl'])
        ->whereNumber('lhppId')
        ->name('admin.lpj.update');

    Route::get('admin/garansi', [GaransiController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:garansi'])
        ->name('admin.garansi.index');
    Route::match(['post', 'patch'], 'admin/garansi/{order:nomor_order}', [GaransiController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:garansi'])
        ->name('admin.garansi.update');
    Route::get('admin/garansi/images/{image}', [GaransiController::class, 'image'])
        ->middleware(['role:admin', 'admin_menu:garansi'])
        ->whereNumber('image')
        ->name('admin.garansi.image');

    Route::get('admin/display-pekerjaan-bengkel', [BengkelTaskController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-tasks.index');
    Route::get('admin/quality-control-bengkel', WorkshopQualityControlController::class)
        ->middleware(['role:admin', 'admin_menu:quality_control_bengkel'])
        ->name('admin.workshop-quality-control.index');
    Route::get('admin/serah-terima-bengkel', WorkshopHandoverController::class)
        ->middleware(['role:admin', 'admin_menu:serah_terima_bengkel'])
        ->name('admin.workshop-handover.index');
    Route::post('admin/serah-terima-bengkel/{order:nomor_order}/process', [WorkshopHandoverController::class, 'process'])
        ->middleware(['role:admin', 'admin_menu:serah_terima_bengkel'])
        ->name('admin.workshop-handover.process');
    Route::post('admin/serah-terima-bengkel/{workshopHandover}/resend', [WorkshopHandoverController::class, 'resend'])
        ->middleware(['role:admin', 'admin_menu:serah_terima_bengkel'])
        ->whereNumber('workshopHandover')
        ->name('admin.workshop-handover.resend');
    Route::post('admin/serah-terima-bengkel/{workshopHandover}/regenerate', [WorkshopHandoverController::class, 'regenerate'])
        ->middleware(['role:admin', 'admin_menu:serah_terima_bengkel'])
        ->whereNumber('workshopHandover')
        ->name('admin.workshop-handover.regenerate');
    Route::get('admin/serah-terima-bengkel/{workshopHandover}/photo/{index}', [WorkshopHandoverController::class, 'photo'])
        ->middleware(['role:admin', 'admin_menu:serah_terima_bengkel'])
        ->whereNumber(['workshopHandover', 'index'])
        ->name('admin.workshop-handover.photo');
    Route::get('admin/serah-terima-bengkel/{workshopHandover}/pdf', [WorkshopHandoverController::class, 'pdf'])
        ->middleware(['role:admin', 'admin_menu:serah_terima_bengkel'])
        ->whereNumber('workshopHandover')
        ->name('admin.workshop-handover.pdf');
    Route::get('admin/display-pekerjaan-bengkel/create', [BengkelTaskController::class, 'create'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-tasks.create');
    Route::post('admin/display-pekerjaan-bengkel', [BengkelTaskController::class, 'store'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-tasks.store');
    Route::get('admin/display-pekerjaan-bengkel/{bengkel_task}/edit', [BengkelTaskController::class, 'edit'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.edit');
    Route::get('admin/display-pekerjaan-bengkel/{bengkel_task}/attachment', [BengkelTaskController::class, 'attachment'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.attachment');
    Route::put('admin/display-pekerjaan-bengkel/{bengkel_task}', [BengkelTaskController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.update');
    Route::patch('admin/display-pekerjaan-bengkel/{bengkel_task}/progress', [BengkelTaskController::class, 'updateProgress'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.progress.update');
    Route::patch('admin/display-pekerjaan-bengkel/{bengkel_task}/start', [BengkelTaskController::class, 'start'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.start');
    Route::patch('admin/display-pekerjaan-bengkel/{bengkel_task}/preparation', [BengkelTaskController::class, 'updatePreparation'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.preparation.update');
    Route::patch('admin/display-pekerjaan-bengkel/{bengkel_task}/complete', [BengkelTaskController::class, 'complete'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.complete');
    Route::patch('admin/display-pekerjaan-bengkel/bulk-archive', [BengkelTaskController::class, 'bulkArchive'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-tasks.bulk-archive');
    Route::patch('admin/display-pekerjaan-bengkel/{bengkel_task}/archive', [BengkelTaskController::class, 'archive'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.archive');
    Route::delete('admin/display-pekerjaan-bengkel/bulk-destroy', [BengkelTaskController::class, 'bulkDestroy'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-tasks.bulk-destroy');
    Route::delete('admin/display-pekerjaan-bengkel/{bengkel_task}', [BengkelTaskController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_task')
        ->name('admin.bengkel-tasks.destroy');
    Route::patch('admin/display-pekerjaan-bengkel/settings', [BengkelTaskController::class, 'updateDisplaySettings'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-tasks.display-settings.update');

    Route::get('admin/display-pekerjaan-bengkel/pics', [BengkelPicController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-pics.index');
    Route::get('admin/display-pekerjaan-bengkel/pics/create', [BengkelPicController::class, 'create'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-pics.create');
    Route::post('admin/display-pekerjaan-bengkel/pics', [BengkelPicController::class, 'store'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->name('admin.bengkel-pics.store');
    Route::get('admin/display-pekerjaan-bengkel/pics/{bengkel_pic}/edit', [BengkelPicController::class, 'edit'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_pic')
        ->name('admin.bengkel-pics.edit');
    Route::put('admin/display-pekerjaan-bengkel/pics/{bengkel_pic}', [BengkelPicController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_pic')
        ->name('admin.bengkel-pics.update');
    Route::delete('admin/display-pekerjaan-bengkel/pics/{bengkel_pic}', [BengkelPicController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:display_pekerjaan_bengkel'])
        ->whereNumber('bengkel_pic')
        ->name('admin.bengkel-pics.destroy');

    Route::get('admin/outline-agreements', [OutlineAgreementController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:kuota_anggaran_oa'])
        ->name('admin.outline-agreements.index');
    Route::post('admin/outline-agreements', [OutlineAgreementController::class, 'store'])
        ->middleware(['role:admin', 'admin_menu:kuota_anggaran_oa'])
        ->name('admin.outline-agreements.store');
    Route::put('admin/outline-agreements/{outlineAgreement}', [OutlineAgreementController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:kuota_anggaran_oa'])
        ->name('admin.outline-agreements.update');
    Route::patch('admin/outline-agreements/{outlineAgreement}/status', [OutlineAgreementController::class, 'toggleStatus'])
        ->middleware(['role:admin', 'admin_menu:kuota_anggaran_oa'])
        ->name('admin.outline-agreements.status.toggle');
    Route::delete('admin/outline-agreements/{outlineAgreement}', [OutlineAgreementController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:kuota_anggaran_oa'])
        ->name('admin.outline-agreements.destroy');
    Route::post('admin/outline-agreements/{outlineAgreement}/amendments', [OutlineAgreementController::class, 'addAmendment'])
        ->middleware(['role:admin', 'admin_menu:kuota_anggaran_oa'])
        ->name('admin.outline-agreements.amendments.store');
    Route::post('admin/outline-agreements/{outlineAgreement}/monthly-realizations', [OutlineAgreementMonthlyRealizationController::class, 'store'])
        ->middleware(['role:admin', 'admin_menu:kuota_anggaran_oa'])
        ->name('admin.outline-agreements.monthly-realizations.store');
    Route::delete('admin/outline-agreements/{outlineAgreement}/monthly-realizations/{monthlyRealization}', [OutlineAgreementMonthlyRealizationController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:kuota_anggaran_oa'])
        ->name('admin.outline-agreements.monthly-realizations.destroy');

    Route::get('admin/user-panel', [UserPanelController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:user_panel'])
        ->name('admin.user-panel.index');
    Route::post('admin/user-panel', [UserPanelController::class, 'store'])
        ->middleware(['role:admin', 'admin_menu:user_panel'])
        ->name('admin.user-panel.store');
    Route::put('admin/user-panel/{user}', [UserPanelController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:user_panel'])
        ->name('admin.user-panel.update');
    Route::delete('admin/user-panel/{user}', [UserPanelController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:user_panel'])
        ->name('admin.user-panel.destroy');
    Route::post('admin/user-panel/{user}/impersonate', [UserImpersonationController::class, 'start'])
        ->middleware(['role:admin', 'admin_role:super_admin'])
        ->name('admin.user-panel.impersonate');

    Route::get('admin/struktur-organisasi', [StructureOrganizationController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.index');

    Route::get('admin/struktur-organisasi/preview', [StructureOrganizationController::class, 'preview'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.preview');

    Route::get('admin/struktur-organisasi/user-options', [StructureOrganizationController::class, 'userOptions'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.user-options');

    Route::post('admin/struktur-organisasi', [StructureOrganizationController::class, 'store'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.store');

    Route::put('admin/struktur-organisasi/hpp-approval-setting', [HppApprovalSettingController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.hpp-approval-setting.update');

    Route::put('admin/struktur-organisasi/departments/{department}', [StructureOrganizationController::class, 'updateDepartment'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.departments.update');

    Route::post('admin/struktur-organisasi/vendor-structures', [StructureOrganizationController::class, 'storeVendorStructure'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.vendor-structures.store');

    Route::put('admin/struktur-organisasi/vendor-structures/{vendorWorkType}', [StructureOrganizationController::class, 'updateVendorStructure'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.vendor-structures.update');

    Route::delete('admin/struktur-organisasi/vendor-structures/{vendorWorkType}', [StructureOrganizationController::class, 'destroyVendorStructure'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.vendor-structures.destroy');

    Route::put('admin/struktur-organisasi/{unitWork}', [StructureOrganizationController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.update');

    Route::delete('admin/struktur-organisasi/{unitWork}', [StructureOrganizationController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:struktur_organisasi'])
        ->name('admin.structure.destroy');

    Route::get('admin/kontrak-jasa-fabrikasi-konstruksi', [FabricationConstructionContractController::class, 'index'])
        ->middleware(['role:admin', 'admin_menu:kontrak_jasa_fabrikasi_konstruksi'])
        ->name('admin.fabrication-construction-contracts.index');
    Route::get('admin/kontrak-jasa-fabrikasi-konstruksi/create', [FabricationConstructionContractController::class, 'create'])
        ->middleware(['role:admin', 'admin_menu:kontrak_jasa_fabrikasi_konstruksi'])
        ->name('admin.fabrication-construction-contracts.create');
    Route::post('admin/kontrak-jasa-fabrikasi-konstruksi', [FabricationConstructionContractController::class, 'store'])
        ->middleware(['role:admin', 'admin_menu:kontrak_jasa_fabrikasi_konstruksi'])
        ->name('admin.fabrication-construction-contracts.store');
    Route::get('admin/kontrak-jasa-fabrikasi-konstruksi/{contract}/edit', [FabricationConstructionContractController::class, 'edit'])
        ->middleware(['role:admin', 'admin_menu:kontrak_jasa_fabrikasi_konstruksi'])
        ->name('admin.fabrication-construction-contracts.edit');
    Route::put('admin/kontrak-jasa-fabrikasi-konstruksi/{contract}', [FabricationConstructionContractController::class, 'update'])
        ->middleware(['role:admin', 'admin_menu:kontrak_jasa_fabrikasi_konstruksi'])
        ->name('admin.fabrication-construction-contracts.update');
    Route::delete('admin/kontrak-jasa-fabrikasi-konstruksi/{contract}', [FabricationConstructionContractController::class, 'destroy'])
        ->middleware(['role:admin', 'admin_menu:kontrak_jasa_fabrikasi_konstruksi'])
        ->name('admin.fabrication-construction-contracts.destroy');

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

    Route::get('user/dashboard', [OrderTrackingController::class, 'index'])
        ->middleware('role:user,approver,pkm')
        ->name('user.dashboard');
    Route::post('user/notifications/read', [UserNotificationController::class, 'read'])
        ->middleware('role:user,approver')
        ->name('user.notifications.read');
    Route::post('user/notifications/read-all', [UserNotificationController::class, 'readAll'])
        ->middleware('role:user,approver')
        ->name('user.notifications.read-all');
    Route::get('user/orders/{order}', [OrderTrackingController::class, 'show'])
        ->middleware('role:user,approver,pkm')
        ->name('user.orders.show');
    Route::get('user/orders/{order}/documents/{document}', [OrderTrackingController::class, 'previewDocument'])
        ->middleware('role:user,approver,pkm')
        ->whereNumber('document')
        ->name('user.orders.documents.preview');
    Route::get('user/orders/{order}/scope-of-work/pdf', [OrderTrackingController::class, 'scopeOfWorkPdf'])
        ->middleware('role:user,approver,pkm')
        ->name('user.orders.scope-of-work.pdf');
    Route::get('user/orders/{order}/initial-work/pdf', [OrderTrackingController::class, 'initialWorkPdf'])
        ->middleware('role:user,approver,pkm')
        ->name('user.orders.initial-work.pdf');
    Route::get('user/orders/{order}/hpp/pdf', [OrderTrackingController::class, 'hppPdf'])
        ->middleware('role:user,approver,pkm')
        ->name('user.orders.hpp.pdf');
    Route::get('user/orders/{order}/purchase-order/document', [OrderTrackingController::class, 'purchaseOrderDocument'])
        ->middleware('role:user,approver,pkm')
        ->name('user.orders.purchase-order.document');
    Route::get('user/orders/{order}/quality-control/pdf', [OrderTrackingController::class, 'qualityControlPdf'])
        ->middleware('role:user,approver,pkm')
        ->name('user.orders.quality-control.pdf');
    Route::get('user/orders/{order}/workshop-handover/pdf', [OrderTrackingController::class, 'workshopHandoverPdf'])
        ->middleware('role:user,approver,pkm')
        ->name('user.orders.workshop-handover.pdf');
    Route::get('user/orders/{order}/{termin}/bast/pdf', [OrderTrackingController::class, 'bastPdf'])
        ->middleware('role:user,approver,pkm')
        ->where('termin', 'termin-1|termin-2')
        ->name('user.orders.bast.pdf');
    Route::get('user/orders/{order}/laporan/{kind}/{termin}', [OrderTrackingController::class, 'previewLpjPpl'])
        ->middleware('role:user,approver,pkm')
        ->where('kind', 'lpj|ppl')
        ->whereNumber('termin')
        ->name('user.orders.laporan.preview');

    Route::get('approval-documents', [ApprovalDocumentController::class, 'index'])
        ->middleware('role:approver')
        ->name('approval-documents.index');
    Route::get('approval-documents/{type}/{id}/open', [ApprovalDocumentController::class, 'open'])
        ->middleware('role:approver')
        ->where('type', 'hpp|bast|initial_work|quality_control|equipment_inspection|workshop_handover')
        ->whereNumber('id')
        ->name('approval-documents.open');

    Route::get('pkm/dashboard', [PkmDashboardController::class, 'index'])
        ->middleware('pkm_panel')
        ->name('pkm.dashboard');
    Route::get('pkm/global-search', PkmGlobalSearchController::class)
        ->middleware(['pkm_panel', 'throttle:30,1'])
        ->name('pkm.global-search.index');
    Route::get('pkm/user-panel', [PkmUserPanelController::class, 'index'])
        ->middleware('pkm_panel')
        ->name('pkm.user-panel.index');
    Route::post('pkm/user-panel', [PkmUserPanelController::class, 'store'])
        ->middleware('pkm_panel')
        ->name('pkm.user-panel.store');
    Route::put('pkm/user-panel/{user}', [PkmUserPanelController::class, 'update'])
        ->middleware('pkm_panel')
        ->whereNumber('user')
        ->name('pkm.user-panel.update');
    Route::delete('pkm/user-panel/{user}', [PkmUserPanelController::class, 'destroy'])
        ->middleware('pkm_panel')
        ->whereNumber('user')
        ->name('pkm.user-panel.destroy');
    Route::get('pkm/profile', [ProfileController::class, 'editPkm'])
        ->middleware('pkm_panel')
        ->name('pkm.profile.edit');
    Route::patch('pkm/profile', [ProfileController::class, 'updatePkm'])
        ->middleware('pkm_panel')
        ->name('pkm.profile.update');
    Route::patch('pkm/profile/password', [ProfileController::class, 'updatePkmPassword'])
        ->middleware('pkm_panel')
        ->name('pkm.profile.password.update');
    Route::post('pkm/notifications/read', [PkmNotificationController::class, 'read'])
        ->middleware('pkm_panel')
        ->name('pkm.notifications.read');
    Route::post('pkm/notifications/read-all', [PkmNotificationController::class, 'readAll'])
        ->middleware('pkm_panel')
        ->name('pkm.notifications.read-all');
    Route::put('pkm/vendor-structure/{vendorWorkType}', [PkmVendorStructureController::class, 'update'])
        ->middleware('pkm_panel')
        ->name('pkm.vendor-structure.update');
    Route::post('pkm/vendor-structure/managers', [PkmVendorStructureController::class, 'storeManager'])
        ->middleware('pkm_panel')
        ->name('pkm.vendor-managers.store');

    Route::get('pkm/jobwaiting', [JobWaitingController::class, 'index'])
        ->middleware('pkm_panel')
        ->name('pkm.jobwaiting');
    Route::patch('pkm/jobwaiting/{order}', [JobWaitingController::class, 'update'])
        ->middleware('pkm_panel')
        ->name('pkm.jobwaiting.update');
    Route::get('pkm/jobwaiting/{order}/documents/{document}/preview', [OrderDocumentController::class, 'preview'])
        ->middleware('pkm_panel')
        ->name('pkm.jobwaiting.documents.preview');
    Route::get('pkm/jobwaiting/{order}/scope-of-work/{scopeOfWork}/pdf', [OrderScopeOfWorkController::class, 'pdf'])
        ->middleware('pkm_panel')
        ->name('pkm.jobwaiting.scope-of-work.pdf');
    Route::get('pkm/jobwaiting/{hpp:nomor_order}/hpp-merged-document', [JobWaitingController::class, 'mergedHppDocument'])
        ->middleware('pkm_panel')
        ->name('pkm.jobwaiting.hpp.merged-document');
    Route::get('pkm/jobwaiting/{hpp:nomor_order}/hpp', [HppController::class, 'pdf'])
        ->middleware('pkm_panel')
        ->name('pkm.jobwaiting.hpp.pdf');
    Route::get('pkm/jobwaiting/{hpp:nomor_order}/purchase-order', [PurchaseOrderController::class, 'document'])
        ->middleware('pkm_panel')
        ->name('pkm.jobwaiting.purchase-order.document');
    Route::get('pkm/jobwaiting/{order}/initial-work/{initialWork}/pdf', [AdminInitialWorkController::class, 'pdf'])
        ->middleware('pkm_panel')
        ->name('pkm.jobwaiting.initial-work.pdf');

    Route::view('pkm/items', 'dashboards.pkm', [
        'pageTitle' => 'Item Kebutuhan',
        'pageDescription' => 'Placeholder frontend untuk item kebutuhan, material, dan komponen pekerjaan.',
    ])->middleware('pkm_panel')->name('pkm.items.index');

    Route::prefix('pkm/hpp')
        ->name('pkm.hpp.')
        ->middleware('pkm_panel')
        ->group(function (): void {
            Route::get('/', [HppDraftController::class, 'index'])->name('index');
            Route::post('/resend-all-active-approvals', [HppDraftController::class, 'resendAllActiveApprovals'])
                ->name('approval.resend-all');
            Route::get('/create', [HppDraftController::class, 'create'])->name('create');
            Route::post('/', [HppDraftController::class, 'store'])->name('store');
            Route::get('/{hpp}/edit', [HppDraftController::class, 'edit'])->whereNumber('hpp')->name('edit');
            Route::put('/{hpp}', [HppDraftController::class, 'update'])->whereNumber('hpp')->name('update');
            Route::get('/{hpp}/pdf', [HppDraftController::class, 'pdf'])->whereNumber('hpp')->name('pdf');
            Route::post('/{hpp}/resend-active-approval', [HppDraftController::class, 'resendActiveApproval'])
                ->whereNumber('hpp')
                ->name('approval.resend');
        });

    Route::get('pkm/lhpp', [LhppController::class, 'index'])
        ->middleware('pkm_panel')
        ->name('pkm.lhpp.index');
    Route::get('pkm/lhpp/create', [LhppController::class, 'create'])
        ->middleware('pkm_panel')
        ->name('pkm.lhpp.create');
    Route::get('pkm/lhpp/{nomorOrder}/termin-2/create', [LhppController::class, 'createTerminTwo'])
        ->middleware('pkm_panel')
        ->name('pkm.lhpp.termin2.create');
    Route::get('pkm/lhpp/{nomorOrder}/{termin}/edit', [LhppController::class, 'edit'])
        ->middleware('pkm_panel')
        ->where('termin', 'termin-[12]')
        ->name('pkm.lhpp.edit');
    Route::post('pkm/lhpp/calculate', [LhppController::class, 'calculate'])
        ->middleware('pkm_panel')
        ->name('pkm.lhpp.calculate');
    Route::post('pkm/lhpp', [LhppController::class, 'store'])
        ->middleware('pkm_panel')
        ->name('pkm.lhpp.store');
    Route::patch('pkm/lhpp/{nomorOrder}/{termin}', [LhppController::class, 'update'])
        ->middleware('pkm_panel')
        ->where('termin', 'termin-[12]')
        ->name('pkm.lhpp.update');
    Route::delete('pkm/lhpp/{nomorOrder}/{termin}', [LhppController::class, 'destroy'])
        ->middleware('pkm_panel')
        ->where('termin', 'termin-[12]')
        ->name('pkm.lhpp.destroy');
    Route::get('pkm/lhpp/{lhppId}/dirops-signed-document', [LhppController::class, 'diropsSignedDocument'])
        ->middleware('pkm_panel')
        ->whereNumber('lhppId')
        ->name('pkm.lhpp.dirops-document.show');
    Route::post('pkm/lhpp/{lhppId}/dirops-signed-document', BastDiropsDocumentUploadController::class)
        ->middleware('pkm_panel')
        ->whereNumber('lhppId')
        ->name('pkm.lhpp.dirops-document.upload');
    Route::post('pkm/lhpp/{lhppId}/regenerate-active-approval-token', [LhppController::class, 'regenerateActiveApprovalToken'])
        ->middleware('pkm_panel')
        ->whereNumber('lhppId')
        ->name('pkm.lhpp.approval-token.regenerate');
    Route::post('pkm/lhpp/{lhppId}/resend-active-approval', [LhppController::class, 'resendActiveApproval'])
        ->middleware('pkm_panel')
        ->whereNumber('lhppId')
        ->name('pkm.lhpp.approval.resend');
    Route::post('pkm/lhpp/resend-all-active-approvals', [LhppController::class, 'resendAllActiveApprovals'])
        ->middleware('pkm_panel')
        ->name('pkm.lhpp.approval.resend-all');
    Route::get('pkm/lhpp/{nomorOrder}/{termin}/pdf', [LhppController::class, 'pdf'])
        ->middleware('pkm_panel')
        ->where('termin', 'termin-[12]')
        ->name('pkm.lhpp.pdf');

    Route::get('pkm/laporan', [PkmDocumentsController::class, 'index'])
        ->middleware('pkm_panel')
        ->name('pkm.laporan');
    Route::get('pkm/laporan/{order:nomor_order}/dokumen-gabungan', [PkmDocumentsController::class, 'mergedDocuments'])
        ->middleware('pkm_panel')
        ->name('pkm.laporan.merged-documents');
    Route::get('pkm/laporan/{nomorOrder}/files/{kind}/{termin}', [PkmDocumentsController::class, 'previewLpjPpl'])
        ->middleware('pkm_panel')
        ->where('nomorOrder', '[0-9A-Za-z\-]+')
        ->where('kind', 'lpj|ppl')
        ->where('termin', '[12]')
        ->name('pkm.laporan.preview');

    Route::get('approver/dashboard', fn () => redirect()->route('user.dashboard'))
        ->middleware('role:approver')
        ->name('approver.dashboard');

    Route::get('settings', fn () => redirect()->route('settings.profile'));

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Route::redirect('settings/password', 'settings/profile')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/admin/orders.php';
require __DIR__.'/auth.php';

Route::prefix('admin/hpp')
    ->name('admin.hpp.')
    ->middleware(['auth', 'role:admin', 'admin_menu:create_hpp'])
    ->group(function () {
        Route::get('/', [HppController::class, 'index'])->name('index');
        Route::post('/resend-all-active-approvals', [HppController::class, 'resendAllActiveApprovals'])
            ->name('approval.resend-all');
        Route::post('/regenerate-all-expired-approval-tokens', [HppController::class, 'regenerateAllExpiredApprovalTokens'])
            ->name('approval-token.regenerate-expired-all');
        Route::get('/create', [HppController::class, 'create'])->name('create');
        Route::prefix('id/{hpp}')
            ->whereNumber('hpp')
            ->group(function () {
                Route::get('/pdf', [HppController::class, 'pdf'])->name('pdf.by-id');
                Route::get('/supporting-documents/{document}/preview', [HppController::class, 'supportingDocument'])
                    ->whereNumber('document')
                    ->name('supporting-documents.preview.by-id');
                Route::get('/scope-of-work/{scopeOfWork}/pdf', [HppController::class, 'scopeOfWorkDocument'])
                    ->whereNumber('scopeOfWork')
                    ->name('scope-of-work.pdf.by-id');
                Route::get('/dirops-signed-document', [HppController::class, 'diropsSignedDocument'])->name('dirops-document.show.by-id');
                Route::post('/dirops-signed-document', [HppController::class, 'uploadDiropsSignedDocument'])->name('dirops-document.upload.by-id');
                Route::patch('/dirops-signed-document', [HppController::class, 'replaceDiropsSignedDocument'])
                    ->middleware('admin_role:super_admin')
                    ->name('dirops-document.replace.by-id');
                Route::post('/regenerate-active-approval-token', [HppController::class, 'regenerateActiveApprovalToken'])->name('approval-token.regenerate.by-id');
                Route::post('/resend-active-approval', [HppController::class, 'resendActiveApproval'])->name('approval.resend.by-id');
                Route::post('/signatures/{signature}/rollback', [HppController::class, 'rollbackSignature'])
                    ->whereNumber('signature')
                    ->name('approval-signatures.rollback.by-id');
                Route::get('/edit', [HppController::class, 'edit'])->name('edit.by-id');
            });
        Route::get('/{hpp:nomor_order}/pdf', [HppController::class, 'pdf'])->name('pdf');
        Route::get('/{hpp:nomor_order}/dirops-signed-document', [HppController::class, 'diropsSignedDocument'])->name('dirops-document.show');
        Route::post('/{hpp:nomor_order}/dirops-signed-document', [HppController::class, 'uploadDiropsSignedDocument'])->name('dirops-document.upload');
        Route::patch('/{hpp:nomor_order}/dirops-signed-document', [HppController::class, 'replaceDiropsSignedDocument'])
            ->middleware('admin_role:super_admin')
            ->name('dirops-document.replace');
        Route::post('/{hpp:nomor_order}/regenerate-active-approval-token', [HppController::class, 'regenerateActiveApprovalToken'])->name('approval-token.regenerate');
        Route::post('/{hpp:nomor_order}/resend-active-approval', [HppController::class, 'resendActiveApproval'])->name('approval.resend');
        Route::post('/{hpp:nomor_order}/signatures/{signature}/rollback', [HppController::class, 'rollbackSignature'])
            ->whereNumber('signature')
            ->name('approval-signatures.rollback');
        Route::patch('/approval-signatures/{signature}/reassign', [ApprovalSignatureReassignmentController::class, 'hpp'])
            ->whereNumber('signature')
            ->name('approval-signatures.reassign');
        Route::get('/{hpp:nomor_order}/edit', [HppController::class, 'edit'])->name('edit');
        Route::post('/', [HppController::class, 'store'])->name('store');
        Route::put('/{hpp}', [HppController::class, 'update'])->name('update');
        Route::delete('/{hpp}', [HppController::class, 'destroy'])->name('destroy');
    });
