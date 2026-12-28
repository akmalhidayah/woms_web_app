<?php

use App\Http\Controllers\Admin\Hpp\HppController;
use App\Http\Controllers\Admin\Orders\InitialWorkController as AdminInitialWorkController;
use App\Http\Controllers\Admin\Orders\OrderDocumentController;
use App\Http\Controllers\Admin\Orders\OrderScopeOfWorkController;
use App\Http\Controllers\Admin\PurchaseOrderController;
use App\Http\Controllers\Approval\BastDiropsDocumentUploadController;
use App\Http\Controllers\Pkm\DashboardController as PkmDashboardController;
use App\Http\Controllers\Pkm\DocumentsController as PkmDocumentsController;
use App\Http\Controllers\Pkm\GlobalSearchController as PkmGlobalSearchController;
use App\Http\Controllers\Pkm\HppDraftController;
use App\Http\Controllers\Pkm\JobWaitingController;
use App\Http\Controllers\Pkm\LhppController;
use App\Http\Controllers\Pkm\PkmNotificationController;
use App\Http\Controllers\Pkm\UserPanelController as PkmUserPanelController;
use App\Http\Controllers\Pkm\VendorStructureController as PkmVendorStructureController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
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
    Route::get('pkm/laporan/{order}/dokumen-gabungan', [PkmDocumentsController::class, 'mergedDocuments'])
        ->middleware('pkm_panel')
        ->name('pkm.laporan.merged-documents');
    Route::get('pkm/laporan/{nomorOrder}/files/{kind}/{termin}', [PkmDocumentsController::class, 'previewLpjPpl'])
        ->middleware('pkm_panel')
        ->where('nomorOrder', '[0-9A-Za-z\-]+')
        ->where('kind', 'lpj|ppl')
        ->where('termin', '[12]')
        ->name('pkm.laporan.preview');
});
