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
use App\Http\Controllers\Admin\EquipmentInspectionController as AdminEquipmentInspectionController;
use App\Http\Controllers\Admin\EquipmentInspectionFormController as AdminEquipmentInspectionFormController;
use App\Http\Controllers\Admin\EquipmentInspectionUnitController as AdminEquipmentInspectionUnitController;
use App\Http\Controllers\Admin\FabricationConstructionContractController;
use App\Http\Controllers\Admin\GaransiController;
use App\Http\Controllers\Admin\GlobalSearchController;
use App\Http\Controllers\Admin\Hpp\HppController;
use App\Http\Controllers\Admin\HppApprovalSettingController;
use App\Http\Controllers\Admin\InformationUploadController;
use App\Http\Controllers\Admin\LhppController as AdminLhppController;
use App\Http\Controllers\Admin\LpjPplController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\OutlineAgreementController;
use App\Http\Controllers\Admin\OutlineAgreementMonthlyRealizationController;
use App\Http\Controllers\Admin\PurchaseOrderController;
use App\Http\Controllers\Admin\StructureOrganizationController;
use App\Http\Controllers\Admin\UserImpersonationController;
use App\Http\Controllers\Admin\UserPanelController;
use App\Http\Controllers\Admin\WorkshopEfficiencyController;
use App\Http\Controllers\Admin\WorkshopHandoverController;
use App\Http\Controllers\Admin\WorkshopQualityControlController;
use App\Http\Controllers\Approval\BastDiropsDocumentUploadController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::prefix('admin/inspections')->name('admin.inspections.')->middleware(['role:admin', 'admin_menu:inspeksi'])->group(function () {
        Route::get('/', [AdminEquipmentInspectionController::class, 'index'])->name('index');
        Route::post('approvals/resend-all', [AdminEquipmentInspectionController::class, 'resendAllApprovals'])->middleware('throttle:3,1')->name('approvals.resend-all');
        Route::post('approvals/regenerate-expired-all', [AdminEquipmentInspectionController::class, 'regenerateExpiredApprovals'])->middleware('throttle:3,1')->name('approvals.regenerate-expired-all');
        Route::get('{inspection}', [AdminEquipmentInspectionController::class, 'show'])->name('show');
        Route::get('{inspection}/remarks', [AdminEquipmentInspectionController::class, 'remarks'])->name('remarks');
        Route::get('{inspection}/approval-progress', [AdminEquipmentInspectionController::class, 'approvalProgress'])->name('approval-progress');
        Route::delete('{inspection}', [AdminEquipmentInspectionController::class, 'destroy'])->name('destroy');
        Route::get('{inspection}/pdf', [AdminEquipmentInspectionController::class, 'pdf'])->name('pdf');
        Route::get('{inspection}/attachments/{attachment}', [AdminEquipmentInspectionController::class, 'attachment'])->whereNumber('attachment')->name('attachment');
        Route::post('{inspection}/recover', [AdminEquipmentInspectionController::class, 'recover'])->middleware('throttle:3,1')->name('recover');
        Route::post('{inspection}/approvals/{approval}/resend', [AdminEquipmentInspectionController::class, 'resend'])->whereNumber('approval')->middleware('throttle:3,1')->name('resend');
    });

    Route::prefix('admin/inspection-forms')->name('admin.inspection-forms.')->middleware(['role:admin', 'admin_menu:inspeksi'])->group(function () {
        Route::get('/', [AdminEquipmentInspectionFormController::class, 'index'])->name('index');
        Route::get('create', [AdminEquipmentInspectionFormController::class, 'create'])->name('create');
        Route::post('/', [AdminEquipmentInspectionFormController::class, 'store'])->name('store');
        Route::put('{equipmentInspectionForm}/qr', [AdminEquipmentInspectionFormController::class, 'saveQr'])->name('qr.save');
        Route::get('{equipmentInspectionForm}/preview', [AdminEquipmentInspectionFormController::class, 'preview'])->name('preview');
        Route::get('{equipmentInspectionForm}/edit', [AdminEquipmentInspectionFormController::class, 'edit'])->name('edit');
        Route::put('{equipmentInspectionForm}', [AdminEquipmentInspectionFormController::class, 'update'])->name('update');
        Route::patch('{equipmentInspectionForm}/activate', [AdminEquipmentInspectionFormController::class, 'activate'])->name('activate');
        Route::patch('{equipmentInspectionForm}/deactivate', [AdminEquipmentInspectionFormController::class, 'deactivate'])->name('deactivate');
        Route::get('{equipmentInspectionForm}/image', [AdminEquipmentInspectionFormController::class, 'image'])->name('image');
        Route::get('{equipmentInspectionForm}/pic-photo', [AdminEquipmentInspectionFormController::class, 'picPhoto'])->name('pic-photo');
    });

    Route::prefix('admin/inspection-units')->name('admin.inspection-units.')->middleware(['role:admin', 'admin_menu:inspeksi'])->group(function () {
        Route::post('{equipmentInspectionUnit}/cilt', [AdminEquipmentInspectionUnitController::class, 'storeCilt'])->name('cilt.store');
        Route::get('{equipmentInspectionUnit}/cilt', [AdminEquipmentInspectionUnitController::class, 'previewCilt'])->name('cilt.preview');
        Route::delete('{equipmentInspectionUnit}/cilt', [AdminEquipmentInspectionUnitController::class, 'deleteCilt'])->name('cilt.destroy');
        Route::get('/', [AdminEquipmentInspectionUnitController::class, 'index'])->name('index');
        Route::get('create', [AdminEquipmentInspectionUnitController::class, 'create'])->name('create');
        Route::post('/', [AdminEquipmentInspectionUnitController::class, 'store'])->name('store');
        Route::get('labels/active', [AdminEquipmentInspectionUnitController::class, 'activeLabels'])->name('labels.active');
        Route::get('{equipmentInspectionUnit}', [AdminEquipmentInspectionUnitController::class, 'show'])->name('show');
        Route::get('{equipmentInspectionUnit}/edit', [AdminEquipmentInspectionUnitController::class, 'edit'])->name('edit');
        Route::put('{equipmentInspectionUnit}', [AdminEquipmentInspectionUnitController::class, 'update'])->name('update');
        Route::patch('{equipmentInspectionUnit}/public-access', [AdminEquipmentInspectionUnitController::class, 'togglePublic'])->name('public-access');
        Route::patch('{equipmentInspectionUnit}/retire', [AdminEquipmentInspectionUnitController::class, 'retire'])->name('retire');
        Route::post('{equipmentInspectionUnit}/rotate-public-code', [AdminEquipmentInspectionUnitController::class, 'rotate'])->middleware('throttle:3,1')->name('rotate');
        Route::post('{equipmentInspectionUnit}/legacy-links', [AdminEquipmentInspectionUnitController::class, 'linkLegacy'])->name('legacy-links.store');
        Route::get('{equipmentInspectionUnit}/image', [AdminEquipmentInspectionUnitController::class, 'image'])->name('image');
        Route::get('{equipmentInspectionUnit}/qr.svg', [AdminEquipmentInspectionUnitController::class, 'qr'])->name('qr');
        Route::get('{equipmentInspectionUnit}/label', [AdminEquipmentInspectionUnitController::class, 'label'])->name('label');
    });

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
            });

            Route::get('media/{key}', [AppSheetMediaController::class, 'show'])
                ->middleware('admin_menu:appsheet_history_consumable,appsheet_stock_consumable,daily_report,efisiensi_material_bekas')
                ->where('key', '[a-f0-9]{64}')
                ->name('media.show');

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

    Route::prefix('admin/efisiensi-material-bekas')
        ->name('admin.efficiency.')
        ->middleware(['role:admin', 'admin_menu:efisiensi_material_bekas'])
        ->group(function () {
            Route::get('/', [WorkshopEfficiencyController::class, 'index'])->name('index');
            Route::get('orders/search', [WorkshopEfficiencyController::class, 'searchOrders'])->middleware('throttle:60,1')->name('orders.search');

            Route::post('material-bekas', [WorkshopEfficiencyController::class, 'storeScrap'])->name('scrap.store');
            Route::put('material-bekas/{scrapUsage}', [WorkshopEfficiencyController::class, 'updateScrap'])->whereNumber('scrapUsage')->name('scrap.update');
            Route::delete('material-bekas/{scrapUsage}', [WorkshopEfficiencyController::class, 'destroyScrap'])->whereNumber('scrapUsage')->name('scrap.destroy');

            Route::post('consumable', [WorkshopEfficiencyController::class, 'storeConsumable'])->name('consumable.store');
            Route::put('consumable/{consumableUsage}', [WorkshopEfficiencyController::class, 'updateConsumable'])->whereNumber('consumableUsage')->name('consumable.update');
            Route::delete('consumable/{consumableUsage}', [WorkshopEfficiencyController::class, 'destroyConsumable'])->whereNumber('consumableUsage')->name('consumable.destroy');
            Route::post('consumable/sync-history', [WorkshopEfficiencyController::class, 'syncHistoryConsumable'])->name('consumable.sync');
            Route::post('consumable/apply-master-prices', [WorkshopEfficiencyController::class, 'applyConsumableMasterPrices'])->name('consumable.apply-prices');
            Route::post('consumable/set-item-price', [WorkshopEfficiencyController::class, 'setConsumableItemPrice'])->name('consumable.set-item-price');

            Route::post('biaya-os', [WorkshopEfficiencyController::class, 'upsertOsLaborCost'])->name('os-cost.upsert');
            Route::post('biaya-os/salin-sebelumnya', [WorkshopEfficiencyController::class, 'copyPreviousOsLaborCost'])->name('os-cost.copy-previous');

            Route::post('master/reference-prices', [WorkshopEfficiencyController::class, 'storeReferencePrice'])->name('reference-prices.store');
            Route::put('master/reference-prices/{referencePrice}', [WorkshopEfficiencyController::class, 'updateReferencePrice'])->whereNumber('referencePrice')->name('reference-prices.update');
            Route::patch('master/reference-prices/{referencePrice}/toggle', [WorkshopEfficiencyController::class, 'toggleReferencePrice'])->whereNumber('referencePrice')->name('reference-prices.toggle');
            Route::delete('master/reference-prices/{referencePrice}', [WorkshopEfficiencyController::class, 'destroyReferencePrice'])->whereNumber('referencePrice')->name('reference-prices.destroy');

            Route::post('master/consumable-prices', [WorkshopEfficiencyController::class, 'storeConsumablePrice'])->name('consumable-prices.store');
            Route::put('master/consumable-prices/{consumablePrice}', [WorkshopEfficiencyController::class, 'updateConsumablePrice'])->whereNumber('consumablePrice')->name('consumable-prices.update');
            Route::patch('master/consumable-prices/{consumablePrice}/toggle', [WorkshopEfficiencyController::class, 'toggleConsumablePrice'])->whereNumber('consumablePrice')->name('consumable-prices.toggle');
            Route::delete('master/consumable-prices/{consumablePrice}', [WorkshopEfficiencyController::class, 'destroyConsumablePrice'])->whereNumber('consumablePrice')->name('consumable-prices.destroy');
            Route::post('master/seed-defaults', [WorkshopEfficiencyController::class, 'seedDefaultPrices'])->name('master-prices.seed');

            Route::get('pdf/material-bekas', [WorkshopEfficiencyController::class, 'pdfScrap'])->name('pdf.scrap');
            Route::get('pdf/consumable', [WorkshopEfficiencyController::class, 'pdfConsumable'])->name('pdf.consumable');
            Route::get('pdf/gabungan', [WorkshopEfficiencyController::class, 'pdfCombined'])->name('pdf.combined');
        });

    Route::get('admin/efficiency/export/excel', [WorkshopEfficiencyController::class, 'exportExcel'])
        ->middleware(['role:admin', 'admin_menu:efisiensi_material_bekas'])
        ->name('admin.efficiency.export.excel');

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
    Route::match(['post', 'patch'], 'admin/garansi/{order}', [GaransiController::class, 'update'])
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
    Route::post('admin/serah-terima-bengkel/{order}/process', [WorkshopHandoverController::class, 'process'])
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
});

require __DIR__.'/admin/orders.php';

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
