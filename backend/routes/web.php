<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BatchController;
use App\Http\Controllers\Admin\CollectionEventController;
use App\Http\Controllers\Admin\CollectorController;
use App\Http\Controllers\Admin\ContainerController;
use App\Http\Controllers\Admin\DailyTripController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LabResultController;
use App\Http\Controllers\Admin\RetainedSampleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StockLedgerController;
use App\Http\Controllers\Admin\StorageLocationController;
use App\Http\Controllers\Admin\VendorController;
use App\Http\Controllers\ConfirmController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('admin.dashboard'));

Route::get('/confirm/{token}', [ConfirmController::class, 'show'])->name('confirm.show');
Route::post('/confirm/{token}', [ConfirmController::class, 'respond'])->name('confirm.respond');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'role:admin'])
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/vendors', [VendorController::class, 'index'])->name('vendors.index');
        Route::get('/vendors/create', [VendorController::class, 'create'])->name('vendors.create');
        Route::post('/vendors', [VendorController::class, 'store'])->name('vendors.store');
        Route::get('/vendors/{vendor}/edit', [VendorController::class, 'edit'])->name('vendors.edit');
        Route::get('/vendors/{vendor}/history', [VendorController::class, 'history'])->name('vendors.history');
        Route::put('/vendors/{vendor}', [VendorController::class, 'update'])->name('vendors.update');
        Route::get('/vendors/{vendor}/iscc-doc', [VendorController::class, 'downloadIsccDoc'])->name('vendors.iscc-doc');
        Route::post('/vendors/{vendor}/documents', [VendorController::class, 'uploadDocument'])->name('vendors.documents.store');
        Route::get('/vendors/{vendor}/documents/{document}', [VendorController::class, 'downloadDocument'])->name('vendors.documents.download');
        Route::post('/vendors/{vendor}/documents/{document}/expire', [VendorController::class, 'markDocumentExpired'])->name('vendors.documents.expire');

        Route::get('/containers', [ContainerController::class, 'index'])->name('containers.index');
        Route::get('/containers/create', [ContainerController::class, 'create'])->name('containers.create');
        Route::post('/containers', [ContainerController::class, 'store'])->name('containers.store');
        Route::post('/containers/batch', [ContainerController::class, 'generateBatch'])->name('containers.batch');
        Route::get('/containers/print-qr', [ContainerController::class, 'printQrPdf'])->name('containers.print-qr');
        Route::get('/containers/{container}/edit', [ContainerController::class, 'edit'])->name('containers.edit');
        Route::put('/containers/{container}', [ContainerController::class, 'update'])->name('containers.update');
        Route::post('/containers/{container}/mark-at-depot', [ContainerController::class, 'markAtDepot'])->name('containers.mark-at-depot');
        Route::post('/containers/{container}/return-to-vendor', [ContainerController::class, 'returnToVendor'])->name('containers.return-to-vendor');

        Route::get('/collectors', [CollectorController::class, 'index'])->name('collectors.index');
        Route::get('/collectors/create', [CollectorController::class, 'create'])->name('collectors.create');
        Route::post('/collectors', [CollectorController::class, 'store'])->name('collectors.store');
        Route::get('/collectors/{collector}/edit', [CollectorController::class, 'edit'])->name('collectors.edit');
        Route::put('/collectors/{collector}', [CollectorController::class, 'update'])->name('collectors.update');

        Route::get('/events', [CollectionEventController::class, 'index'])->name('events.index');
        Route::get('/events/export', [CollectionEventController::class, 'exportCsv'])->name('events.export');
        Route::get('/events/{event}', [CollectionEventController::class, 'show'])->name('events.show');
        Route::post('/events/{event}/correction', [CollectionEventController::class, 'logCorrection'])->name('events.correction');
        Route::post('/events/{event}/set-vendor-gps', [CollectionEventController::class, 'setVendorGps'])->name('events.set-vendor-gps');
        Route::post('/events/{event}/receipt-dispatched', [CollectionEventController::class, 'logReceiptDispatched'])->name('events.receipt-dispatched');
        Route::get('/photos/{photo}', [CollectionEventController::class, 'showPhoto'])->name('photos.show');

        Route::get('/trips', [DailyTripController::class, 'index'])->name('trips.index');
        Route::put('/trips/{trip}', [DailyTripController::class, 'update'])->name('trips.update');

        // Phase 2: Storage Locations & Append-Only Batches (no edit/update/delete routes on batches)
        Route::get('/storage-locations', [StorageLocationController::class, 'index'])->name('storage-locations.index');
        Route::post('/storage-locations', [StorageLocationController::class, 'store'])->name('storage-locations.store');
        Route::put('/storage-locations/{storageLocation}', [StorageLocationController::class, 'update'])->name('storage-locations.update');
        Route::post('/storage-locations/{storageLocation}/toggle-active', [StorageLocationController::class, 'toggleActive'])->name('storage-locations.toggle-active');

        Route::get('/batches', [BatchController::class, 'index'])->name('batches.index');
        Route::get('/batches/create', [BatchController::class, 'create'])->name('batches.create');
        Route::post('/batches/review', [BatchController::class, 'review'])->name('batches.review');
        Route::post('/batches', [BatchController::class, 'store'])->name('batches.store');
        Route::get('/batches/{batch}', [BatchController::class, 'show'])->name('batches.show');
        Route::post('/batches/{batch}/corrections', [BatchController::class, 'storeCorrection'])->name('batches.corrections.store');
        Route::post('/batches/{batch}/samples', [RetainedSampleController::class, 'store'])->name('batches.samples.store');
        Route::post('/batches/{batch}/samples/{sample}/history', [RetainedSampleController::class, 'storeHistory'])->name('batches.samples.history.store');

        Route::get('/lab-results', [LabResultController::class, 'index'])->name('lab-results.index');
        Route::post('/lab-results', [LabResultController::class, 'store'])->name('lab-results.store');
        Route::get('/lab-results/{labResult}/certificate', [LabResultController::class, 'downloadCertificate'])->name('lab-results.certificate');

        Route::get('/stock-ledger', [StockLedgerController::class, 'index'])->name('stock-ledger.index');
        Route::get('/stock-ledger/export', [StockLedgerController::class, 'exportCsv'])->name('stock-ledger.export');
        Route::post('/stock-ledger/loss', [StockLedgerController::class, 'storeLoss'])->name('stock-ledger.loss.store');
        Route::post('/stock-ledger/{entry}/reverse', [StockLedgerController::class, 'reverse'])->name('stock-ledger.reverse');
        Route::post('/stock-ledger/period-close', [StockLedgerController::class, 'closePeriod'])->name('stock-ledger.period-close');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
    });
