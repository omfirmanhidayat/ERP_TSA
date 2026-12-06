<?php

use App\Http\Controllers\Asset\AssetController;
use App\Http\Controllers\Asset\AssetDashboardController;
use App\Http\Controllers\Asset\AssetDepreciationController;
use App\Http\Controllers\Asset\AssetGuideController;
use App\Http\Controllers\Asset\AssetRequestController;
use App\Http\Controllers\Asset\AssetSettingsController;
use App\Http\Controllers\Asset\AssetTransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'employee.active'])->prefix('asset')->name('asset.')->group(function () {
    Route::get('/', AssetDashboardController::class)->name('index');

    Route::get('/mine', [AssetRequestController::class, 'mine'])->name('mine');
    Route::post('/mine/requests', [AssetRequestController::class, 'store'])->name('mine.store');
    Route::delete('/mine/requests/{id}', [AssetRequestController::class, 'cancel'])->whereNumber('id')->name('mine.cancel');
    Route::get('/guide', AssetGuideController::class)->name('guide');
    Route::get('/requests', [AssetRequestController::class, 'index'])->name('requests');

    Route::get('/assets', [AssetController::class, 'index'])->name('assets.index');
    Route::get('/assets/export', [AssetController::class, 'export'])->name('assets.export');
    Route::get('/assets/{asset}', [AssetController::class, 'show'])->name('assets.show');

    $types = ['in', 'out', 'assignment', 'adjustment', 'lost'];
    Route::get('/transactions/{type}', [AssetTransactionController::class, 'index'])->whereIn('type', $types)->name('transactions.index');
    Route::get('/transactions/{type}/create', [AssetTransactionController::class, 'create'])->whereIn('type', $types)->name('transactions.create');
    Route::post('/transactions/{type}', [AssetTransactionController::class, 'store'])->whereIn('type', $types)->name('transactions.store');
    Route::get('/documents/{transaction}', [AssetTransactionController::class, 'show'])->name('transactions.show');

    Route::get('/depreciation', [AssetDepreciationController::class, 'index'])->name('depreciation');
    Route::post('/depreciation', [AssetDepreciationController::class, 'store'])->name('depreciation.store');
    Route::delete('/depreciation/{transaction}', [AssetDepreciationController::class, 'destroy'])->name('depreciation.destroy');

    Route::get('/categories', [AssetSettingsController::class, 'categories'])->name('categories');
    Route::post('/categories', [AssetSettingsController::class, 'saveCategory'])->name('categories.store');
    Route::put('/categories/{category}', [AssetSettingsController::class, 'saveCategory'])->name('categories.update');
    Route::get('/items', [AssetSettingsController::class, 'items'])->name('items');
    Route::post('/items', [AssetSettingsController::class, 'saveItem'])->name('items.store');
    Route::put('/items/{item}', [AssetSettingsController::class, 'saveItem'])->name('items.update');
    Route::get('/branches', [AssetSettingsController::class, 'branches'])->name('branches');
    Route::post('/branches', [AssetSettingsController::class, 'saveBranch'])->name('branches.store');
    Route::put('/branches/{branch}', [AssetSettingsController::class, 'saveBranch'])->name('branches.update');
});
