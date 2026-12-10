<?php

use App\Http\Controllers\ProjectController;
use App\Http\Controllers\Report\AttendanceReportController;
use App\Http\Controllers\Report\CashPayrollReportController;
use App\Http\Controllers\Report\OrganizationReportController;
use App\Http\Controllers\Report\ReportHomeController;
use App\Http\Controllers\Report\RequestReportController;
use Illuminate\Support\Facades\Route;

// Log aktivitas moved to the superuser portal; old bookmarks still land there.
Route::permanentRedirect('/report/activity', '/superuser/activity');

Route::middleware(['auth', 'can:report.access'])->prefix('report')->name('report.')->group(function () {
    Route::get('/', ReportHomeController::class)->name('index');
    Route::get('/projects', [ProjectController::class, 'report'])->middleware(['employee.active', 'can:project.view'])->name('projects');

    Route::middleware('can:report.organization.view')->group(function () {
        Route::get('/ranks', [OrganizationReportController::class, 'ranks'])->name('ranks');
        Route::get('/ranks/export', [OrganizationReportController::class, 'exportRanks'])->name('ranks.export');
        Route::get('/structure/positions', [OrganizationReportController::class, 'positions'])->name('structure.positions');
        Route::get('/structure/employees', [OrganizationReportController::class, 'employees'])->name('structure.employees');
        Route::get('/structure/export', [OrganizationReportController::class, 'exportStructure'])->name('structure.export');
    });

    Route::middleware('can:report.attendance.view')->group(function () {
        Route::get('/attendance', [AttendanceReportController::class, 'index'])->name('attendance');
        Route::get('/attendance/export', [AttendanceReportController::class, 'export'])->name('attendance.export');
        Route::get('/photos', [AttendanceReportController::class, 'photos'])->name('photos');
    });

    Route::middleware('can:report.requests.view')->group(function () {
        Route::get('/requests/{type}', [RequestReportController::class, 'index'])->whereIn('type', ['leave', 'permit', 'overtime'])->name('requests');
        Route::get('/requests/{type}/export', [RequestReportController::class, 'export'])->whereIn('type', ['leave', 'permit', 'overtime'])->name('requests.export');
    });

    Route::middleware('can:report.payroll.view')->group(function () {
        Route::get('/cash-payroll', [CashPayrollReportController::class, 'index'])->name('cash-payroll');
        Route::get('/cash-payroll/export', [CashPayrollReportController::class, 'export'])->name('cash-payroll.export');
    });
});
