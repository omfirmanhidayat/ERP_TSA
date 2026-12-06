<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccountPasswordController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\EmployeePhotoController;
use App\Http\Controllers\MobileWebController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SuperuserActivityController;
use App\Http\Controllers\SuperuserController;
use App\Http\Controllers\SuperuserDatabaseController;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;

if (Module::isEnabled('Hris')) {
    require base_path('Modules/Hris/routes/web.php');
}

if (Module::isEnabled('Asset')) {
    require base_path('Modules/Asset/routes/web.php');
}

if (Module::isEnabled('Report')) {
    require base_path('Modules/Report/routes/web.php');
}

Route::get('/branding/logo/{variant}', [SuperuserController::class, 'logo'])->whereIn('variant', ['light', 'dark'])->name('branding.logo');
Route::get('/mobile/open/{token}', [MobileWebController::class, 'open'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('mobile.open');

Route::middleware('auth')->group(function () {
    Route::get('/chat', [ChatController::class, 'page'])->middleware('employee.active')->name('chat.index');
    Route::prefix('chat/data')->middleware('employee.active')->name('chat.')->group(function () {
        require base_path('routes/chat.php');
    });
    Route::get('/account/password', [AccountPasswordController::class, 'edit'])->name('account.password');
    Route::put('/account/password', [AccountPasswordController::class, 'update'])->name('account.password.update');
    Route::post('/account/photo', [EmployeePhotoController::class, 'update'])->name('account.photo.update');
    Route::get('/employees/{employee}/photo', [EmployeePhotoController::class, 'show'])->name('employees.photo');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');

    Route::middleware('can:access.manage')->prefix('settings/access')->name('access.')->group(function () {
        Route::get('/', [AccessController::class, 'index'])->name('index');
        Route::put('/permissions', [AccessController::class, 'savePermissions'])->name('permissions');
        Route::post('/roles', [AccessController::class, 'storeRole'])->name('roles.store');
        Route::put('/roles/{role}', [AccessController::class, 'updateRole'])->name('roles.update');
        Route::delete('/roles/{role}', [AccessController::class, 'destroyRole'])->name('roles.destroy');
        Route::put('/accounts/{account}', [AccessController::class, 'updateAccount'])->name('accounts.update');
    });

    Route::middleware('can:superuser')->prefix('superuser')->name('superuser.')->group(function () {
        Route::get('/', [SuperuserController::class, 'index'])->name('index');
        Route::get('/identity', [SuperuserController::class, 'identity'])->name('identity');
        Route::put('/identity', [SuperuserController::class, 'updateIdentity'])->name('identity.update');
        Route::get('/appearance', [SuperuserController::class, 'appearance'])->name('appearance');
        Route::post('/appearance', [SuperuserController::class, 'updateAppearance'])->name('appearance.update');
        Route::delete('/logo/{variant}', [SuperuserController::class, 'destroyLogo'])->whereIn('variant', ['light', 'dark'])->name('logo.destroy');
        Route::get('/texts', [SuperuserController::class, 'texts'])->name('texts');
        Route::put('/texts', [SuperuserController::class, 'updateTexts'])->name('texts.update');
        Route::get('/activity', [SuperuserActivityController::class, 'index'])->name('activity');
        Route::get('/activity/export', [SuperuserActivityController::class, 'export'])->name('activity.export');
        Route::get('/database', [SuperuserDatabaseController::class, 'index'])->name('database.index');
        Route::get('/diagram', [SuperuserDatabaseController::class, 'diagram'])->name('diagram');
        Route::post('/database/cleanup/{key}', [SuperuserDatabaseController::class, 'cleanup'])->name('database.cleanup');
        Route::get('/database/{table}', [SuperuserDatabaseController::class, 'show'])->where('table', '[A-Za-z0-9_]+')->name('database.show');
        Route::delete('/database/{table}/rows', [SuperuserDatabaseController::class, 'destroyRows'])->where('table', '[A-Za-z0-9_]+')->name('database.rows.destroy');
        Route::delete('/database/{table}', [SuperuserDatabaseController::class, 'empty'])->where('table', '[A-Za-z0-9_]+')->name('database.empty');
    });
});

Route::get('/', function () {
    return redirect()->route('login');
});

require __DIR__.'/auth.php';
