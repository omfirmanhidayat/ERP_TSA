<?php

use App\Http\Controllers\ProjectClosingController;
use App\Http\Controllers\ProjectComponentController;
use App\Http\Controllers\ProjectContractController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDocumentController;
use App\Http\Controllers\ProjectFieldController;
use App\Http\Controllers\ProjectFinanceController;
use App\Http\Controllers\ProjectNetworkController;
use App\Http\Controllers\ProjectOrderController;
use App\Http\Controllers\ProjectPlanController;
use App\Http\Controllers\ProjectQualityController;
use App\Http\Controllers\ProjectRabController;
use App\Http\Controllers\ProjectRateController;
use App\Http\Controllers\ProjectSettingsController;
use App\Http\Controllers\ProjectTeamController;
use App\Http\Controllers\ProjectWorkOrderController;
use App\Services\ProjectOrders;
use Illuminate\Support\Facades\Route;

/*
 * A technician's own orders. Technicians may hold only project.orders.work, so these routes check access per
 * order in the controller instead of requiring project.view.
 */
Route::middleware(['auth', 'employee.active'])->prefix('project')->name('project.')->controller(ProjectOrderController::class)->group(function () {
    Route::get('/my-orders', 'mine')->middleware('can:project.orders.work')->name('my-orders');
    Route::get('/{project}/orders/{order}', 'show')->whereNumber(['project', 'order'])->name('orders.show');
    Route::post('/{project}/orders/{order}/step/{step}', 'step')->whereNumber(['project', 'order'])->whereIn('step', array_keys(ProjectOrders::STEPS))->name('orders.step');
    Route::post('/{project}/orders/{order}/evidence', 'evidence')->whereNumber(['project', 'order'])->name('orders.evidence');
    Route::post('/{project}/orders/{order}/failed-visit', 'failedVisit')->whereNumber(['project', 'order'])->name('orders.failed');
    Route::delete('/{project}/orders/{order}/materials/{material}', 'destroyMaterial')->whereNumber(['project', 'order', 'material'])->name('orders.materials.destroy');
    Route::post('/{project}/orders/{order}/devices', 'storeDevice')->whereNumber(['project', 'order'])->name('orders.devices.store');
    Route::put('/{project}/orders/{order}/devices/{device}', 'updateDevice')->whereNumber(['project', 'order', 'device'])->name('orders.devices.update');
    Route::delete('/{project}/orders/{order}/devices/{device}', 'destroyDevice')->whereNumber(['project', 'order', 'device'])->name('orders.devices.destroy');
    Route::get('/{project}/order-photos/{photo}', 'photo')->whereNumber(['project', 'photo'])->name('orders.photo');
    Route::delete('/{project}/order-photos/{photo}', 'destroyPhoto')->whereNumber(['project', 'photo'])->name('orders.photo.destroy');
    Route::get('/{project}/order-events/{event}/photo', 'eventPhoto')->whereNumber(['project', 'event'])->name('orders.event-photo');
});

Route::middleware(['auth', 'employee.active', 'can:project.view'])->prefix('project')->name('project.')->controller(ProjectController::class)->group(function () {
    Route::middleware('can:project.orders.dispatch')->controller(ProjectOrderController::class)->group(function () {
        Route::get('/{project}/orders/template', 'template')->whereNumber('project')->name('orders.template');
        Route::post('/{project}/orders/import', 'import')->whereNumber('project')->name('orders.import');
    });
    Route::middleware('can:project.rates.manage')->controller(ProjectRateController::class)->group(function () {
        Route::put('/{project}/billing-terms', 'updateTerms')->whereNumber('project')->name('billing-terms.update');
        Route::post('/{project}/rates', 'store')->whereNumber('project')->name('rates.store');
        Route::put('/{project}/rates/{rate}', 'update')->whereNumber(['project', 'rate'])->name('rates.update');
        Route::delete('/{project}/rates/{rate}', 'destroy')->whereNumber(['project', 'rate'])->name('rates.destroy');
    });
    Route::get('/', 'index')->name('index');
    Route::get('/projects', 'projects')->name('projects');
    Route::get('/guide', 'guide')->name('guide');
    Route::middleware(['can:accounting.view', 'can:project.amounts.view'])->group(function () {
        Route::get('/rab', [ProjectRabController::class, 'index'])->name('rab.index');
        Route::put('/{project}/rab', [ProjectRabController::class, 'update'])->whereNumber('project')->name('rab.update');
    });

    Route::middleware('can:project.settings.manage')->group(function () {
        $settings = array_keys(ProjectSettingsController::SECTIONS);
        Route::get('/settings/qc', [ProjectSettingsController::class, 'qcTemplates'])->name('settings.qc');
        Route::post('/settings/qc', [ProjectSettingsController::class, 'storeQcTemplate'])->name('settings.qc.store');
        Route::put('/settings/qc/{template}', [ProjectSettingsController::class, 'updateQcTemplate'])->whereNumber('template')->name('settings.qc.update');
        Route::delete('/settings/qc/{template}', [ProjectSettingsController::class, 'destroyQcTemplate'])->whereNumber('template')->name('settings.qc.destroy');
        Route::get('/settings/{section?}', [ProjectSettingsController::class, 'index'])->whereIn('section', $settings)->name('settings');
        Route::post('/settings/{section}', [ProjectSettingsController::class, 'store'])->whereIn('section', $settings)->name('settings.store');
        Route::put('/settings/{section}/{record}', [ProjectSettingsController::class, 'update'])->whereIn('section', $settings)->whereNumber('record')->name('settings.update');
        Route::delete('/settings/{section}/{record}', [ProjectSettingsController::class, 'destroy'])->whereIn('section', $settings)->whereNumber('record')->name('settings.destroy');
        Route::get('/settings/types/{type}/template', [ProjectSettingsController::class, 'template'])->whereNumber('type')->name('settings.template');
        Route::post('/settings/types/{type}/template', [ProjectSettingsController::class, 'storeTemplate'])->whereNumber('type')->name('settings.template.store');
        Route::delete('/settings/types/{type}/template/{row}', [ProjectSettingsController::class, 'destroyTemplate'])->whereNumber(['type', 'row'])->name('settings.template.destroy');
        Route::controller(ProjectComponentController::class)->group(function () {
            Route::get('/settings/types/{type}/components', 'index')->whereNumber('type')->name('settings.components');
            Route::post('/settings/types/{type}/components', 'store')->whereNumber('type')->name('settings.components.store');
            Route::post('/settings/types/{type}/components/defaults', 'defaults')->whereNumber('type')->name('settings.components.defaults');
            Route::put('/settings/types/{type}/components/{component}', 'update')->whereNumber(['type', 'component'])->name('settings.components.update');
            Route::delete('/settings/types/{type}/components/{component}', 'destroy')->whereNumber(['type', 'component'])->name('settings.components.destroy');
        });
    });

    Route::middleware('can:project.manage')->group(function () {
        Route::get('/create', 'create')->name('create');
        Route::post('/projects', 'store')->name('store');
        Route::get('/{project}/edit', 'edit')->whereNumber('project')->name('edit');
        Route::put('/{project}', 'update')->whereNumber('project')->name('update');
    });
    Route::delete('/{project}', 'destroy')->middleware('can:project.delete')->whereNumber('project')->name('destroy');

    Route::middleware('can:project.plan.manage')->group(function () {
        Route::post('/{project}/template', 'applyTemplate')->whereNumber('project')->name('template.apply');
        Route::post('/{project}/teams', [ProjectTeamController::class, 'store'])->whereNumber('project')->name('teams.store');
        Route::put('/{project}/teams/{team}', [ProjectTeamController::class, 'update'])->whereNumber(['project', 'team'])->name('teams.update');
        Route::delete('/{project}/teams/{team}', [ProjectTeamController::class, 'destroy'])->whereNumber(['project', 'team'])->name('teams.destroy');
        Route::controller(ProjectPlanController::class)->group(function () {
            Route::post('/{project}/areas', 'storeArea')->whereNumber('project')->name('areas.store');
            Route::put('/{project}/areas/{area}', 'updateArea')->whereNumber(['project', 'area'])->name('areas.update');
            Route::delete('/{project}/areas/{area}', 'destroyArea')->whereNumber(['project', 'area'])->name('areas.destroy');
            Route::post('/{project}/work-items', 'storeItem')->whereNumber('project')->name('work-items.store');
            Route::post('/{project}/work-items/components', 'storeComponents')->whereNumber('project')->name('work-items.components');
            Route::put('/{project}/work-items/{item}', 'updateItem')->whereNumber(['project', 'item'])->name('work-items.update');
            Route::delete('/{project}/work-items/{item}', 'destroyItem')->whereNumber(['project', 'item'])->name('work-items.destroy');
        });
        Route::post('/{project}/milestones', 'milestone')->whereNumber('project')->name('milestones.store');
        Route::patch('/{project}/milestones/{milestone}', 'complete')->whereNumber(['project', 'milestone'])->name('milestones.complete');
        Route::get('/{project}/schedule/{milestone}/edit', 'editMilestone')->whereNumber(['project', 'milestone'])->name('milestones.edit');
        Route::put('/{project}/schedule/{milestone}', 'updateMilestone')->whereNumber(['project', 'milestone'])->name('milestones.update');
    });

    Route::get('/{project}/progress/{report}/photo', [ProjectFieldController::class, 'photo'])->whereNumber(['project', 'report'])->name('progress.photo');
    Route::controller(ProjectQualityController::class)->group(function () {
        Route::get('/{project}/opnames/{opname}', 'showOpname')->whereNumber(['project', 'opname'])->name('opnames.show');
        Route::get('/{project}/acceptances/{acceptance}/print', 'printAcceptance')->whereNumber(['project', 'acceptance'])->name('acceptances.print');
    });
    Route::middleware('can:project.field.manage')->controller(ProjectFieldController::class)->group(function () {
        Route::post('/{project}/progress', 'storeReport')->whereNumber('project')->name('progress.store');
        Route::delete('/{project}/progress/{report}', 'destroyReport')->whereNumber(['project', 'report'])->name('progress.destroy');
        Route::post('/{project}/field-orders', 'storeOrder')->whereNumber('project')->name('field-orders.store');
        Route::put('/{project}/field-orders/{order}', 'updateOrder')->whereNumber(['project', 'order'])->name('field-orders.update');
        Route::patch('/{project}/field-orders/{order}/complete', 'completeOrder')->whereNumber(['project', 'order'])->name('field-orders.complete');
        Route::delete('/{project}/field-orders/{order}', 'destroyOrder')->whereNumber(['project', 'order'])->name('field-orders.destroy');
        Route::post('/{project}/issues', 'storeIssue')->whereNumber('project')->name('issues.store');
        Route::put('/{project}/issues/{issue}', 'updateIssue')->whereNumber(['project', 'issue'])->name('issues.update');
        Route::delete('/{project}/issues/{issue}', 'destroyIssue')->whereNumber(['project', 'issue'])->name('issues.destroy');
    });
    Route::controller(ProjectQualityController::class)->group(function () {
        Route::middleware('can:project.qc.manage')->group(function () {
            Route::post('/{project}/qc', 'storeCheck')->whereNumber('project')->name('qc.store');
            Route::patch('/{project}/qc/{check}/rework', 'completeRework')->whereNumber(['project', 'check'])->name('qc.rework');
            Route::delete('/{project}/qc/{check}', 'destroyCheck')->whereNumber(['project', 'check'])->name('qc.destroy');
        });
        Route::middleware('can:project.opname.manage')->group(function () {
            Route::post('/{project}/opnames', 'storeOpname')->whereNumber('project')->name('opnames.store');
            Route::put('/{project}/opnames/{opname}/verify', 'verifyOpname')->whereNumber(['project', 'opname'])->name('opnames.verify');
            Route::delete('/{project}/opnames/{opname}', 'destroyOpname')->whereNumber(['project', 'opname'])->name('opnames.destroy');
        });
        Route::put('/{project}/opnames/{opname}/approve', 'approveOpname')->middleware('can:project.opname.approve')->whereNumber(['project', 'opname'])->name('opnames.approve');
        Route::middleware('can:project.acceptance.manage')->group(function () {
            Route::post('/{project}/acceptances', 'storeAcceptance')->whereNumber('project')->name('acceptances.store');
            Route::delete('/{project}/acceptances/{acceptance}', 'destroyAcceptance')->whereNumber(['project', 'acceptance'])->name('acceptances.destroy');
        });
    });
    Route::controller(ProjectNetworkController::class)->group(function () {
        Route::get('/{project}/network.kml', 'kml')->whereNumber('project')->name('network.kml');
        Route::put('/{project}/clusters/{area}', 'updateCluster')->middleware('can:project.network.manage')->whereNumber(['project', 'area'])->name('clusters.update');
        Route::post('/{project}/network', 'storePoint')->middleware('can:project.network.manage')->whereNumber('project')->name('network.store');
        Route::put('/{project}/network/{point}', 'updatePoint')->middleware('can:project.network.manage')->whereNumber(['project', 'point'])->name('network.update');
        Route::delete('/{project}/network/{point}', 'destroyPoint')->middleware('can:project.network.manage')->whereNumber(['project', 'point'])->name('network.destroy');
    });
    Route::controller(ProjectFinanceController::class)->group(function () {
        Route::post('/{project}/funds', 'storeFund')->middleware(['can:project.funds.view', 'can:project.funds.request'])->whereNumber('project')->name('funds.store');
        Route::delete('/{project}/funds/{fund}', 'destroyFund')->middleware(['can:project.funds.view', 'can:project.funds.request'])->whereNumber(['project', 'fund'])->name('funds.destroy');
        Route::put('/{project}/funds/{fund}/decision', 'decideFund')->middleware(['can:project.funds.view', 'can:project.funds.approve'])->whereNumber(['project', 'fund'])->name('funds.decide');
        Route::put('/{project}/funds/{fund}/disburse', 'disburseFund')->middleware(['can:project.funds.view', 'can:accounting.cash.edit'])->whereNumber(['project', 'fund'])->name('funds.disburse');
    });
    Route::post('/{project}/employees', 'assignEmployee')->middleware('can:hris.employee.manage')->whereNumber('project')->name('employees.assign');
    Route::delete('/{project}/employees/{employee}', 'releaseEmployee')->middleware('can:hris.employee.manage')->whereNumber(['project', 'employee'])->name('employees.release');
    Route::post('/{project}/assets', 'assignAsset')->middleware('can:asset.projects.manage')->whereNumber('project')->name('assets.assign');
    Route::delete('/{project}/assets/{asset}', 'releaseAsset')->middleware('can:asset.projects.manage')->whereNumber(['project', 'asset'])->name('assets.release');
    Route::middleware('can:project.documents.view')->group(function () {
        Route::post('/{project}/spk', [ProjectWorkOrderController::class, 'store'])->whereNumber('project')->middleware('can:project.contracts.manage')->name('work-orders.store');
        Route::get('/{project}/spk/{order}/download', [ProjectWorkOrderController::class, 'download'])->whereNumber(['project', 'order'])->name('work-orders.download');
        Route::get('/{project}/contracts/{contract}/download', [ProjectContractController::class, 'download'])->whereNumber(['project', 'contract'])->name('contracts.download');
        Route::get('/{project}/documents/{document}/download', [ProjectDocumentController::class, 'download'])->whereNumber(['project', 'document'])->name('documents.download');
        Route::post('/{project}/documents', [ProjectDocumentController::class, 'store'])->whereNumber('project')->middleware('can:project.contracts.manage')->name('documents.store');
        Route::delete('/{project}/documents/{document}', [ProjectDocumentController::class, 'destroy'])->whereNumber(['project', 'document'])->middleware('can:project.contracts.manage')->name('documents.destroy');
        Route::middleware('can:project.contracts.manage')->controller(ProjectContractController::class)->group(function () {
            Route::post('/{project}/contracts', 'store')->whereNumber('project')->name('contracts.store');
            Route::delete('/{project}/contracts/{contract}', 'destroy')->whereNumber(['project', 'contract'])->name('contracts.destroy');
            Route::post('/{project}/terms', 'storeTerm')->whereNumber('project')->name('terms.store');
            Route::put('/{project}/terms/{term}', 'updateTerm')->whereNumber(['project', 'term'])->name('terms.update');
            Route::delete('/{project}/terms/{term}', 'destroyTerm')->whereNumber(['project', 'term'])->name('terms.destroy');
        });
        Route::middleware('can:project.contracts.manage')->controller(ProjectFinanceController::class)->group(function () {
            Route::post('/{project}/subcontracts', 'storeSubcontract')->whereNumber('project')->name('subcontracts.store');
            Route::put('/{project}/subcontracts/{subcontract}', 'updateSubcontract')->whereNumber(['project', 'subcontract'])->name('subcontracts.update');
            Route::delete('/{project}/subcontracts/{subcontract}', 'destroySubcontract')->whereNumber(['project', 'subcontract'])->name('subcontracts.destroy');
        });
    });
    Route::controller(ProjectClosingController::class)->group(function () {
        Route::middleware('can:project.customers.manage')->group(function () {
            Route::post('/{project}/customers', 'storeSnapshot')->whereNumber('project')->name('customers.store');
            Route::delete('/{project}/customers/{snapshot}', 'destroySnapshot')->whereNumber(['project', 'snapshot'])->name('customers.destroy');
        });
        Route::get('/{project}/recons/{recon}/print', 'printRecon')->middleware('can:project.reports.view')->whereNumber(['project', 'recon'])->name('recons.print');
        Route::middleware('can:project.recon.manage')->group(function () {
            Route::post('/{project}/recons', 'storeRecon')->whereNumber('project')->name('recons.store');
            Route::put('/{project}/recons/{recon}/lines/{line}', 'updateLine')->whereNumber(['project', 'recon', 'line'])->name('recons.lines.update');
            Route::put('/{project}/recons/{recon}/agree', 'agreeRecon')->whereNumber(['project', 'recon'])->name('recons.agree');
            Route::delete('/{project}/recons/{recon}', 'destroyRecon')->whereNumber(['project', 'recon'])->name('recons.destroy');
        });
        Route::get('/{project}/invoices/{invoice}/print', 'printInvoice')->middleware(['can:project.documents.view', 'can:project.amounts.view'])->whereNumber(['project', 'invoice'])->name('invoices.print');
        Route::middleware('can:project.billing.manage')->group(function () {
            Route::post('/{project}/invoices', 'storeInvoice')->whereNumber('project')->name('invoices.store');
            Route::put('/{project}/invoices/{invoice}', 'updateInvoice')->whereNumber(['project', 'invoice'])->name('invoices.update');
            Route::delete('/{project}/invoices/{invoice}', 'destroyInvoice')->whereNumber(['project', 'invoice'])->name('invoices.destroy');
            Route::post('/{project}/invoices/{invoice}/followups', 'storeFollowup')->whereNumber(['project', 'invoice'])->name('invoices.followups.store');
        });
        Route::post('/{project}/pm', 'storePlan')->middleware('can:project.orders.dispatch')->whereNumber('project')->name('pm.store');
        Route::get('/{project}/handovers/{handover}/print', 'printHandover')->whereNumber(['project', 'handover'])->name('handovers.print');
        Route::middleware('can:project.materials.manage')->group(function () {
            Route::post('/{project}/handovers', 'storeHandover')->whereNumber('project')->name('handovers.store');
            Route::post('/{project}/salvages', 'storeSalvage')->whereNumber('project')->name('salvages.store');
            Route::delete('/{project}/salvages/{salvage}', 'destroySalvage')->whereNumber(['project', 'salvage'])->name('salvages.destroy');
            Route::post('/{project}/minimums', 'storeMinimum')->whereNumber('project')->name('minimums.store');
            Route::delete('/{project}/minimums/{minimum}', 'destroyMinimum')->whereNumber(['project', 'minimum'])->name('minimums.destroy');
        });
        Route::post('/{project}/fees/send', 'sendFees')->middleware('can:project.fees.manage')->whereNumber('project')->name('fees.send');
    });
    Route::get('/{project}', 'show')->whereNumber('project')->name('show');
});
