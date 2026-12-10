<?php

use App\Http\Controllers\AccountingController;
use App\Services\AccountingEntryTemplates;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'employee.active', 'can:accounting.view'])->prefix('accounting')->name('accounting.')->controller(AccountingController::class)->group(function () {
    Route::get('/', 'overview')->name('index');
    Route::get('/documents/{id}/print', 'printDocument')->whereNumber('id')->name('documents.print');
    Route::get('/guide', 'guide')->name('guide');
    Route::get('/reports', 'reports')->name('reports');
    Route::middleware('can:asset.view')->prefix('asset-disposal')->name('assets.disposals')->group(function () {
        Route::get('/', 'disposals');
        Route::get('/{id}', 'showDisposal')->whereNumber('id')->name('.show');
        Route::post('/{id}', 'postDisposal')->whereNumber('id')->middleware('can:accounting.adjustments.edit')->name('.post');
    });
    Route::get('/{section}/create', 'create')->whereIn('section', array_keys(AccountingController::CREATE_FORMS))->name('create');
    Route::get('/{section}', 'index')->whereIn('section', array_keys(AccountingController::SECTIONS))->name('section');
    Route::middleware('can:accounting.ledger.edit')->group(function () {
        Route::post('/accounts', 'account')->name('accounts.store');
        Route::patch('/accounts/{id}/group', 'updateAccountGroup')->whereNumber('id')->name('accounts.group');
        Route::post('/journals', 'journal')->name('journals.store');
    });
    Route::middleware(['can:asset.view', 'can:accounting.adjustments.edit'])->group(function () {
        Route::post('/asset-sources/{id}/post', 'postAsset')->whereNumber('id')->name('assets.post');
        Route::post('/asset-sources/{id}/reverse', 'reverseAsset')->whereNumber('id')->name('assets.reverse');
    });
    Route::post('/entries/{section}', 'template')->middleware('can:accounting.adjustments.edit')
        ->whereIn('section', array_keys(AccountingEntryTemplates::MENUS))->name('entries.store');
    Route::middleware('can:accounting.documents.edit')->group(function () {
        Route::post('/documents', 'document')->name('documents.store');
        Route::post('/documents/{id}/post', 'postDocument')->whereNumber('id')->name('documents.post');
        Route::post('/documents/{id}/settle', 'settle')->whereNumber('id')->name('documents.settle');
    });
    Route::middleware('can:accounting.cash.edit')->group(function () {
        Route::post('/cash', 'cash')->name('cash.store');
        Route::post('/cash/{id}/reconcile', 'reconcile')->whereNumber('id')->name('cash.reconcile');
    });
    Route::post('/petty-cash', 'pettyCash')->middleware('can:accounting.petty_cash.edit')->name('petty-cash.store');
    Route::post('/budgets', 'budget')->middleware('can:accounting.budget.edit')->name('budgets.store');
});
