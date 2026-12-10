<?php

use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectRabController;
use App\Http\Controllers\ProjectSettingsController;
use App\Http\Controllers\ProjectWorkOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'employee.active', 'can:project.view'])->prefix('project')->name('project.')->controller(ProjectController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/projects', 'projects')->name('projects');
    Route::get('/guide', 'guide')->name('guide');
    Route::middleware('can:accounting.view')->group(function () {
        Route::get('/rab', [ProjectRabController::class, 'index'])->name('rab.index');
        Route::put('/{project}/rab', [ProjectRabController::class, 'update'])->whereNumber('project')->name('rab.update');
    });

    Route::middleware('can:project.manage')->group(function () {
        $settings = array_keys(ProjectSettingsController::SECTIONS);
        Route::get('/settings/{section?}', [ProjectSettingsController::class, 'index'])->whereIn('section', $settings)->name('settings');
        Route::post('/settings/{section}', [ProjectSettingsController::class, 'store'])->whereIn('section', $settings)->name('settings.store');
        Route::put('/settings/{section}/{record}', [ProjectSettingsController::class, 'update'])->whereIn('section', $settings)->whereNumber('record')->name('settings.update');
        Route::get('/create', 'create')->name('create');
        Route::post('/projects', 'store')->name('store');
        Route::get('/{project}/edit', 'edit')->whereNumber('project')->name('edit');
        Route::put('/{project}', 'update')->whereNumber('project')->name('update');
        Route::post('/{project}/milestones', 'milestone')->whereNumber('project')->name('milestones.store');
        Route::patch('/{project}/milestones/{milestone}', 'complete')->whereNumber(['project', 'milestone'])->name('milestones.complete');
        Route::get('/{project}/schedule/{milestone}/edit', 'editMilestone')->whereNumber(['project', 'milestone'])->name('milestones.edit');
        Route::put('/{project}/schedule/{milestone}', 'updateMilestone')->whereNumber(['project', 'milestone'])->name('milestones.update');
    });

    Route::post('/{project}/employees', 'assignEmployee')->middleware('can:hris.employee.manage')->whereNumber('project')->name('employees.assign');
    Route::delete('/{project}/employees/{employee}', 'releaseEmployee')->middleware('can:hris.employee.manage')->whereNumber(['project', 'employee'])->name('employees.release');
    Route::post('/{project}/assets', 'assignAsset')->middleware('can:asset.projects.manage')->whereNumber('project')->name('assets.assign');
    Route::delete('/{project}/assets/{asset}', 'releaseAsset')->middleware('can:asset.projects.manage')->whereNumber(['project', 'asset'])->name('assets.release');
    Route::middleware('can:project.documents.view')->group(function () {
        Route::post('/{project}/spk', [ProjectWorkOrderController::class, 'store'])->whereNumber('project')->middleware('can:project.manage')->name('work-orders.store');
        Route::get('/{project}/spk/{order}/download', [ProjectWorkOrderController::class, 'download'])->whereNumber(['project', 'order'])->name('work-orders.download');
    });
    Route::get('/{project}', 'show')->whereNumber('project')->name('show');
});
