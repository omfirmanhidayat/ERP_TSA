<?php

use App\Http\Controllers\ApprovalWorkflowController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceCorrectionController;
use App\Http\Controllers\CashAdvanceController;
use App\Http\Controllers\HrisDashboardController;
use App\Http\Controllers\HrisEmployeeAccountController;
use App\Http\Controllers\HrisEmployeeController;
use App\Http\Controllers\HrisRecruitmentController;
use App\Http\Controllers\HrisWorkspaceController;
use App\Http\Controllers\MyAttendanceController;
use App\Http\Controllers\PayrollComponentController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollRuleController;
use App\Http\Controllers\PayrollWorkOrderBonusController;
use App\Http\Controllers\PersonalProfileController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\ProcessGuideController;
use App\Http\Controllers\RequestTypeController;
use App\Http\Controllers\WorkShiftController;
use App\Http\Controllers\WorkSiteController;
use App\Models\RecruitmentCandidate;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'employee.active'])->prefix('hris')->name('hris.')->group(function () {
    Route::get('/', HrisDashboardController::class)->name('index');

    Route::get('/guide', ProcessGuideController::class)->name('guide');

    Route::prefix('me')->group(function () {
        Route::get('/', [MyAttendanceController::class, 'index'])->name('me');
        Route::post('/check-in', [MyAttendanceController::class, 'checkIn'])->middleware('throttle:10,1')->name('me.check-in');
        Route::post('/check-out', [MyAttendanceController::class, 'checkOut'])->middleware('throttle:10,1')->name('me.check-out');
        Route::post('/corrections', [MyAttendanceController::class, 'requestCorrection'])->name('me.corrections.store');
        Route::get('/payslips', [PayrollController::class, 'mine'])->name('me.payslips');
        Route::post('/payslips/unlock', [PayrollController::class, 'unlock'])->middleware('throttle:20,1')->name('me.payslips.unlock');
        Route::get('/profile', [PersonalProfileController::class, 'edit'])->name('me.profile');
        Route::put('/profile', [PersonalProfileController::class, 'update'])->name('me.profile.update');
    });

    Route::prefix('recruitment')->name('recruitment.')->group(function () {
        Route::get('/', [HrisRecruitmentController::class, 'index'])->name('index');
        Route::post('/key', [HrisRecruitmentController::class, 'generateKey'])->name('key');
        Route::post('/pin', [HrisRecruitmentController::class, 'savePin'])->name('pin');
        Route::get('/{candidate}', [HrisRecruitmentController::class, 'show'])->whereNumber('candidate')->name('show');
        Route::post('/{candidate}/dismiss', [HrisRecruitmentController::class, 'dismiss'])->whereNumber('candidate')->name('dismiss');
        Route::post('/{candidate}/restore', [HrisRecruitmentController::class, 'restore'])->whereNumber('candidate')->name('restore');
        Route::delete('/{candidate}', [HrisRecruitmentController::class, 'destroy'])->whereNumber('candidate')->name('destroy');
        Route::get('/{candidate}/files/{kind}', [HrisRecruitmentController::class, 'document'])->whereNumber('candidate')->whereIn('kind', array_keys(RecruitmentCandidate::DOCUMENTS))->name('document');
    });

    Route::prefix('employees')->name('employees.')->group(function () {
        Route::get('/', [HrisEmployeeController::class, 'index'])->name('index');
        Route::get('/create', [HrisEmployeeController::class, 'create'])->name('create');
        Route::get('/export', [HrisEmployeeController::class, 'export'])->name('export');
        Route::post('/', [HrisEmployeeController::class, 'store'])->name('store');
        Route::get('/{employee}', [HrisEmployeeController::class, 'show'])->name('show');
        Route::get('/{employee}/edit', [HrisEmployeeController::class, 'edit'])->name('edit');
        Route::put('/{employee}', [HrisEmployeeController::class, 'update'])->name('update');
        Route::delete('/{employee}', [HrisEmployeeController::class, 'destroy'])->name('destroy');
        Route::put('/{employee}/account', HrisEmployeeAccountController::class)->name('account');
        Route::put('/{employee}/work-sites', [HrisEmployeeController::class, 'updateSites'])->name('sites');
        Route::put('/{employee}/work-shift', [HrisEmployeeController::class, 'updateShift'])->name('shift');
    });

    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::get('/recap', [AttendanceController::class, 'recap'])->name('recap');
        Route::get('/recap/export', [AttendanceController::class, 'export'])->name('export');
        Route::get('/corrections', [AttendanceCorrectionController::class, 'index'])->name('corrections');
        Route::put('/corrections/settings', [AttendanceCorrectionController::class, 'saveSettings'])->middleware('can:hris.settings.manage')->name('corrections.settings');
        Route::post('/corrections/{correction}', [AttendanceCorrectionController::class, 'decide'])->name('corrections.decide');
        Route::get('/photos/{record}/{moment}', [AttendanceController::class, 'photo'])->whereIn('moment', ['in', 'out'])->name('photo');
        Route::get('/{employee}/{date}', [AttendanceController::class, 'show'])->where('date', '\d{4}-\d{2}-\d{2}')->name('show');
        Route::put('/{employee}/{date}', [AttendanceController::class, 'update'])->where('date', '\d{4}-\d{2}-\d{2}')->name('update');
    });

    Route::prefix('cash-advances')->name('cash-advances.')->group(function () {
        Route::get('/', [CashAdvanceController::class, 'index'])->name('index');
        Route::post('/', [CashAdvanceController::class, 'store'])->name('store');
        Route::get('/export', [CashAdvanceController::class, 'export'])->name('export');
        Route::get('/settings', [CashAdvanceController::class, 'settings'])->name('settings');
        Route::put('/settings', [CashAdvanceController::class, 'saveSettings'])->name('settings.save');
        Route::get('/quote/{employee}', [CashAdvanceController::class, 'quote'])->name('quote');
        Route::get('/{id}/print', [CashAdvanceController::class, 'print'])->whereNumber('id')->name('print');
    });

    Route::get('/approvals', [ApprovalWorkflowController::class, 'inbox'])->name('approvals.inbox');
    Route::post('/approvals/{id}/decision', [HrisWorkspaceController::class, 'decide'])->name('approvals.decide');

    Route::middleware('can:hris.work_sites.manage')->group(function () {
        Route::get('/work-sites', [WorkSiteController::class, 'index'])->name('work-sites.index');
        Route::post('/work-sites', [WorkSiteController::class, 'store'])->name('work-sites.store');
        Route::put('/work-sites/{site}', [WorkSiteController::class, 'update'])->name('work-sites.update');
        Route::delete('/work-sites/{site}', [WorkSiteController::class, 'destroy'])->name('work-sites.destroy');
        Route::post('/work-sites/{siteId}/employees', [WorkSiteController::class, 'assign'])->whereNumber('siteId')->name('work-sites.assign');
        Route::post('/work-sites/unplaced', [WorkSiteController::class, 'assignUnplaced'])->name('work-sites.assign-unplaced');
    });

    Route::middleware('can:hris.settings.manage')->group(function () {
        Route::get('/approval-workflows', [ApprovalWorkflowController::class, 'index'])->name('approvals.index');
        Route::post('/approval-workflows', [ApprovalWorkflowController::class, 'store'])->name('approvals.store');

        Route::get('/request-types', [RequestTypeController::class, 'index'])->name('request-types.index');
        Route::post('/request-types/{kind}', [RequestTypeController::class, 'store'])->whereIn('kind', ['leave', 'permit'])->name('request-types.store');
        Route::put('/request-types/{kind}/{id}', [RequestTypeController::class, 'update'])->whereIn('kind', ['leave', 'permit'])->whereNumber('id')->name('request-types.update');
        Route::delete('/request-types/{kind}/{id}', [RequestTypeController::class, 'destroy'])->whereIn('kind', ['leave', 'permit'])->whereNumber('id')->name('request-types.destroy');

        Route::get('/positions', [PositionController::class, 'index'])->name('positions.index');
        Route::post('/positions', [PositionController::class, 'store'])->name('positions.store');
        Route::put('/positions/{position}', [PositionController::class, 'update'])->name('positions.update');
        Route::delete('/positions/{position}', [PositionController::class, 'destroy'])->name('positions.destroy');
        Route::post('/units', [PositionController::class, 'storeUnit'])->name('units.store');
        Route::put('/units/{unit}', [PositionController::class, 'updateUnit'])->name('units.update');
        Route::delete('/units/{unit}', [PositionController::class, 'destroyUnit'])->name('units.destroy');

        Route::get('/work-shifts', [WorkShiftController::class, 'index'])->name('work-shifts.index');
        Route::post('/work-shifts', [WorkShiftController::class, 'store'])->name('work-shifts.store');
        Route::post('/work-shifts/employees', [WorkShiftController::class, 'assign'])->name('work-shifts.assign');
        Route::put('/work-shifts/{shift}', [WorkShiftController::class, 'update'])->name('work-shifts.update');
        Route::delete('/work-shifts/{shift}', [WorkShiftController::class, 'destroy'])->name('work-shifts.destroy');
        Route::post('/holidays', [WorkShiftController::class, 'storeHoliday'])->name('holidays.store');
        Route::delete('/holidays/{holiday}', [WorkShiftController::class, 'destroyHoliday'])->name('holidays.destroy');
    });

    Route::prefix('payroll')->name('payroll.')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('index');
        Route::get('/payslips/{item}', [PayrollController::class, 'payslip'])->name('payslip');
        Route::get('/{period}', [PayrollController::class, 'show'])->name('show');
        Route::get('/{period}/export', [PayrollController::class, 'export'])->name('export');
        Route::get('/{period}/wo-bonuses', [PayrollWorkOrderBonusController::class, 'index'])->middleware('can:hris.payroll.view')->name('wo-bonuses.index');
        Route::middleware('can:hris.settings.manage')->group(function () {
            Route::put('/{period}/wo-bonuses/projects/{project}/scheme', [PayrollWorkOrderBonusController::class, 'saveScheme'])->middleware('can:hris.payroll.view')->name('wo-bonuses.scheme');
            Route::put('/{period}/wo-bonuses/projects/{project}/counts', [PayrollWorkOrderBonusController::class, 'saveCounts'])->middleware('can:hris.payroll.view')->name('wo-bonuses.counts');
            Route::delete('/{period}/wo-bonuses/projects/{project}/counts/{employee}', [PayrollWorkOrderBonusController::class, 'removeCount'])->middleware('can:hris.payroll.view')->whereNumber('employee')->name('wo-bonuses.counts.destroy');
            Route::post('/{period}/wo-bonuses', [PayrollWorkOrderBonusController::class, 'store'])->middleware('can:hris.payroll.view')->name('wo-bonuses.store');
            Route::match(['post', 'put'], '/{period}/wo-bonuses/preview', [PayrollWorkOrderBonusController::class, 'preview'])->middleware('can:hris.payroll.view')->name('wo-bonuses.preview');
            Route::put('/{period}/wo-bonuses/{entry}', [PayrollWorkOrderBonusController::class, 'update'])->middleware('can:hris.payroll.view')->whereNumber('entry')->name('wo-bonuses.update');
            Route::delete('/{period}/wo-bonuses/{entry}', [PayrollWorkOrderBonusController::class, 'destroy'])->middleware('can:hris.payroll.view')->whereNumber('entry')->name('wo-bonuses.destroy');
            Route::delete('/{period}/wo-bonuses/teams/{team}', [PayrollWorkOrderBonusController::class, 'destroyTeam'])->middleware('can:hris.payroll.view')->whereNumber('team')->name('wo-bonuses.teams.destroy');
            Route::post('/', [PayrollController::class, 'store'])->name('store');
            Route::post('/{period}/calculate', [PayrollController::class, 'calculate'])->name('calculate');
            Route::post('/{period}/approve', [PayrollController::class, 'approve'])->name('approve');
            Route::post('/{period}/reopen', [PayrollController::class, 'reopen'])->name('reopen');
            Route::post('/{period}/paid', [PayrollController::class, 'markPaid'])->name('paid');
            Route::delete('/{period}', [PayrollController::class, 'destroy'])->name('destroy');
        });
    });

    Route::middleware('can:hris.settings.manage')->group(function () {
        Route::get('/payroll-rules', [PayrollRuleController::class, 'index'])->name('payroll-rules.index');
        Route::get('/payroll-rules/{type}', [PayrollRuleController::class, 'create'])->whereIn('type', ['bpjs', 'pph21'])->name('payroll-rules.create');
        Route::post('/payroll-rules/{type}', [PayrollRuleController::class, 'store'])->whereIn('type', ['bpjs', 'pph21'])->name('payroll-rules.store');

        Route::get('/payroll-components', [PayrollComponentController::class, 'index'])->name('payroll-components.index');
        Route::post('/payroll-components', [PayrollComponentController::class, 'store'])->name('payroll-components.store');
        Route::post('/payroll-components/probation', [PayrollComponentController::class, 'probation'])->name('payroll-components.probation');
        Route::put('/payroll-components/{component}', [PayrollComponentController::class, 'update'])->name('payroll-components.update');
        Route::post('/employees/{employee}/salary', [PayrollComponentController::class, 'assign'])->name('salary.assign');
        Route::delete('/employees/{employee}/salary/{amount}', [PayrollComponentController::class, 'unassign'])->name('salary.unassign');
        Route::put('/employees/{employee}/tax-opening', [PayrollComponentController::class, 'openingBalance'])->name('salary.opening');
    });

    Route::get('/attachments/{type}/{id}', [HrisWorkspaceController::class, 'attachment'])->whereNumber('id')->name('requests.attachment');
    Route::redirect('/menu/attendance', '/hris/attendance');
    Route::redirect('/menu/cash-advance', '/hris/cash-advances');
    Route::redirect('/menu/payroll', '/hris/payroll');
    Route::redirect('/menu/payroll-components', '/hris/payroll-components');
    Route::redirect('/menu/payroll-rules', '/hris/payroll-rules');
    Route::get('/menu/{slug}', [HrisWorkspaceController::class, 'show'])->name('feature');
    Route::post('/menu/{slug}', [HrisWorkspaceController::class, 'store'])->name('feature.store');
});
