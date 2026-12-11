<?php

use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryMasterController;
use App\Http\Controllers\InventoryReportController;
use App\Http\Controllers\InventoryRequestController;
use App\Http\Controllers\InventoryScannerController;
use App\Http\Controllers\InventorySettingsController;
use App\Http\Controllers\InventoryTransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'employee.active', 'can:inventory.view'])
    ->prefix('inventory')
    ->name('inventory.')
    ->group(function () {
        Route::get('/', [InventoryController::class, 'index'])->name('index');
        Route::get('/guide', [InventoryController::class, 'guide'])->name('guide');

        Route::prefix('master')->name('master.')->controller(InventoryMasterController::class)->group(function () {
            Route::middleware('can:inventory.master.view')->group(function () {
                Route::get('/items', 'items')->name('items');
                Route::get('/categories', 'categories')->name('categories');
                Route::get('/uoms', 'uoms')->name('uoms');
                Route::get('/warehouses', 'warehouses')->name('warehouses');
                Route::get('/suppliers', 'suppliers')->name('suppliers');
            });

            Route::middleware('can:inventory.master.manage')->group(function () {
                Route::post('/items', 'storeItem')->name('items.store');
                Route::put('/items/{item}', 'updateItem')->whereNumber('item')->name('items.update');
                Route::post('/categories', 'storeCategory')->name('categories.store');
                Route::put('/categories/{category}', 'updateCategory')->whereNumber('category')->name('categories.update');
                Route::post('/uoms', 'storeUom')->name('uoms.store');
                Route::post('/uom-conversions', 'storeConversion')->name('uom-conversions.store');
                Route::post('/warehouses', 'storeWarehouse')->name('warehouses.store');
                Route::put('/warehouses/{warehouse}', 'updateWarehouse')->whereNumber('warehouse')->name('warehouses.update');
                Route::post('/warehouses/sync-work-sites', 'syncWarehousesFromWorkSites')->name('warehouses.sync-work-sites');
                Route::post('/locations', 'storeLocation')->name('locations.store');
                Route::post('/suppliers', 'storeSupplier')->name('suppliers.store');
                Route::put('/suppliers/{supplier}', 'updateSupplier')->whereNumber('supplier')->name('suppliers.update');
            });
        });

        Route::prefix('transactions')->name('transactions.')->controller(InventoryTransactionController::class)->group(function () {
            Route::middleware('can:inventory.transactions.view')->group(function () {
                Route::get('/grn', 'grn')->name('grn');
                Route::get('/issue', 'issue')->name('issue');
                Route::get('/transfer', 'transfer')->name('transfer');
                Route::get('/return', 'returns')->name('return');
                Route::get('/adjustment', 'adjustment')->name('adjustment');
                Route::get('/opname', 'opname')->name('opname');
                Route::get('/opname/{opname}', 'showOpname')->whereNumber('opname')->name('opname.show');
            });

            Route::middleware('can:inventory.transactions.manage')->group(function () {
                Route::post('/grn', 'storeGrn')->name('grn.store');
                Route::post('/grn/po/{purchaseOrder}', 'storeGrnFromPo')->whereNumber('purchaseOrder')->name('grn.po');
                Route::post('/issue', 'storeIssue')->name('issue.store');
                Route::post('/transfer', 'storeTransfer')->name('transfer.store');
                Route::post('/return', 'storeReturn')->name('return.store');
                Route::post('/adjustment', 'storeAdjustment')->name('adjustment.store');
                Route::post('/opname', 'storeOpname')->name('opname.store');
                Route::post('/opname/{opname}/post', 'postOpname')->whereNumber('opname')->name('opname.post');
            });
        });

        Route::controller(InventoryRequestController::class)->group(function () {
            Route::get('/requests', 'index')->middleware('can:inventory.requests.view')->name('requests.index');
            Route::post('/requests', 'store')->middleware('can:inventory.requests.create')->name('requests.store');
            Route::post('/requests/{inventoryRequest}/decide', 'decide')->whereNumber('inventoryRequest')->middleware('can:inventory.requests.approve')->name('requests.decide');
            Route::post('/requests/{inventoryRequest}/fulfill', 'fulfill')->whereNumber('inventoryRequest')->middleware('can:inventory.requests.approve')->name('requests.fulfill');

            Route::get('/purchase-orders', 'purchaseOrders')->middleware('can:inventory.requests.view')->name('purchase-orders.index');
            Route::post('/purchase-orders', 'storePurchaseOrder')->middleware('can:inventory.requests.approve')->name('purchase-orders.store');
            Route::post('/purchase-orders/{purchaseOrder}/approve', 'approvePurchaseOrder')->whereNumber('purchaseOrder')->middleware('can:inventory.requests.approve')->name('purchase-orders.approve');
        });

        Route::prefix('reports')->name('reports.')->middleware('can:inventory.reports.view')->controller(InventoryReportController::class)->group(function () {
            Route::get('/current-stock', 'currentStock')->name('current-stock');
            Route::get('/stock-card', 'stockCard')->name('stock-card');
            Route::get('/reorder-alerts', 'reorderAlerts')->name('reorder-alerts');
            Route::get('/mutations', 'mutations')->name('mutations');
            Route::get('/valuation', 'valuation')->name('valuation');
            Route::get('/usage', 'usage')->name('usage');
            Route::get('/aging', 'aging')->name('aging');
        });

        Route::controller(InventoryScannerController::class)->prefix('scanner')->name('scanner.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/check-serial', 'checkSerial')->name('check');
            Route::post('/', 'store')->name('store');
            Route::post('/{scanReport}/approve', 'approve')->whereNumber('scanReport')->name('approve');
            Route::post('/{scanReport}/reject', 'reject')->whereNumber('scanReport')->name('reject');
        });

        Route::middleware('can:inventory.settings.manage')->controller(InventorySettingsController::class)->group(function () {
            Route::get('/settings', 'index')->name('settings.index');
            Route::put('/settings', 'update')->name('settings.update');
            Route::get('/activity', 'activity')->name('activity');
        });
    });
