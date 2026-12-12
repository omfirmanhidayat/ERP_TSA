<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AccountPasswordController;
use App\Http\Controllers\ChatBackgroundController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\EmployeePhotoController;
use App\Http\Controllers\MobileWebController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\SuperuserActivityController;
use App\Http\Controllers\SuperuserController;
use App\Http\Controllers\SuperuserDataArchiveController;
use App\Http\Controllers\SuperuserDatabaseController;
use App\Http\Controllers\SuperuserDatabaseMaintenanceController;
use App\Http\Controllers\SuperuserSystemController;
use App\Services\DataArchiver;
use App\Services\DatabaseBackups;
use App\Services\ModuleDemoCleanup;
use Illuminate\Support\Facades\Route;
use Nwidart\Modules\Facades\Module;

// Every module folder brings its own routes, so a module added later works without touching this file. A module the
// superuser switched off keeps its routes; EnsureModuleIsActive closes its pages.
foreach (Module::getOrdered() as $module) {
    if (is_file($routes = $module->getPath().'/routes/web.php')) {
        require $routes;
    }
}

Route::get('/branding/logo/{variant}', [SuperuserController::class, 'logo'])->whereIn('variant', ['light', 'dark'])->name('branding.logo');
Route::get('/branding/mobile-logo/{variant}', [SuperuserSystemController::class, 'mobileLogo'])->whereIn('variant', ['light', 'dark'])->name('branding.mobile-logo');
Route::get('/branding/chat-background/{variant}', [ChatBackgroundController::class, 'show'])->whereIn('variant', ['wide', 'mobile'])->name('branding.chat-background');
Route::get('/branding/login-background', [ChatBackgroundController::class, 'login'])->name('branding.login-background');
Route::get('/mobile/open/{token}', [MobileWebController::class, 'open'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('mobile.open');

Route::middleware('auth')->group(function () {
    Route::get('/chat', [ChatController::class, 'page'])->middleware('employee.active')->name('chat.index');
    Route::prefix('chat/data')->middleware('employee.active')->name('chat.')->group(function () {
        require base_path('routes/chat.php');
    });
    Route::get('/account/password', [AccountPasswordController::class, 'edit'])->name('account.password');
    Route::put('/account/password', [AccountPasswordController::class, 'update'])->middleware('throttle:6,1,account-password')->name('account.password.update');
    Route::post('/account/photo', [EmployeePhotoController::class, 'update'])->middleware('throttle:20,1,account-photo')->name('account.photo.update');
    Route::get('/employees/{employee}/photo', [EmployeePhotoController::class, 'show'])->name('employees.photo');
    Route::get('/mobile-app/download', [SuperuserSystemController::class, 'downloadMobileApp'])->name('mobile-app.download');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');

    Route::get('/settings/access', fn () => redirect()->route('access.index', request()->query()))->middleware('can:access.manage');
    Route::middleware('can:access.manage')->prefix('superuser/access')->name('access.')->group(function () {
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
        Route::get('/chat-background', [SuperuserController::class, 'chatBackground'])->name('chat-background');
        Route::post('/chat-background', [SuperuserController::class, 'updateChatBackground'])->name('chat-background.update');
        Route::get('/login-background', [SuperuserController::class, 'loginBackground'])->name('login-background');
        Route::post('/login-background', [SuperuserController::class, 'updateLoginBackground'])->name('login-background.update');
        Route::get('/modules', [SuperuserSystemController::class, 'modules'])->name('modules');
        Route::put('/modules', [SuperuserSystemController::class, 'updateModules'])->name('modules.update');
        Route::put('/modules/links', [SuperuserSystemController::class, 'updateModuleLinks'])->name('modules.links.update');
        Route::get('/project-options', [SuperuserSystemController::class, 'projectOptions'])->name('project-options');
        Route::put('/project-options', [SuperuserSystemController::class, 'updateProjectOptions'])->name('project-options.update');
        Route::get('/attendance-photos', [SuperuserSystemController::class, 'photos'])->name('attendance-photos');
        Route::put('/attendance-photos', [SuperuserSystemController::class, 'updatePhotos'])->name('attendance-photos.update');
        Route::post('/attendance-photos/prune', [SuperuserSystemController::class, 'prunePhotos'])->name('attendance-photos.prune');
        Route::get('/mobile-app', [SuperuserSystemController::class, 'mobileApp'])->name('mobile-app');
        Route::post('/mobile-app/branding', [SuperuserSystemController::class, 'updateMobileAppBranding'])->name('mobile-app.branding.update');
        Route::delete('/mobile-app/logo/{variant}', [SuperuserSystemController::class, 'destroyMobileAppLogo'])->whereIn('variant', ['light', 'dark'])->name('mobile-app.logo.destroy');
        Route::post('/mobile-app/chunk', [SuperuserSystemController::class, 'uploadMobileAppChunk'])->middleware('throttle:120,1,mobile-upload')->name('mobile-app.chunk');
        Route::post('/mobile-app', [SuperuserSystemController::class, 'publishMobileApp'])->middleware('throttle:120,1,mobile-upload')->name('mobile-app.publish');
        Route::post('/mobile-app/announce', [SuperuserSystemController::class, 'announceMobileApp'])->name('mobile-app.announce');
        Route::delete('/mobile-app', [SuperuserSystemController::class, 'destroyMobileApp'])->name('mobile-app.destroy');
        Route::get('/activity', [SuperuserActivityController::class, 'index'])->name('activity');
        Route::get('/activity/export', [SuperuserActivityController::class, 'export'])->name('activity.export');
        Route::get('/database', [SuperuserDatabaseController::class, 'index'])->name('database.index');
        Route::get('/database-backups', [SuperuserDatabaseMaintenanceController::class, 'backups'])->name('database-backups');
        Route::put('/database-backups', [SuperuserDatabaseMaintenanceController::class, 'saveBackupSettings'])->name('database-backups.settings');
        Route::post('/database-backups', [SuperuserDatabaseMaintenanceController::class, 'createBackup'])->middleware('throttle:5,1,db-backup')->name('database-backups.create');
        Route::get('/database-backups/{file}', [SuperuserDatabaseMaintenanceController::class, 'downloadBackup'])->where('file', DatabaseBackups::NAME_PATTERN)->name('database-backups.download');
        Route::get('/data-archive', [SuperuserDataArchiveController::class, 'index'])->name('data-archive');
        Route::post('/data-archive', [SuperuserDataArchiveController::class, 'store'])->middleware('throttle:5,1,data-archive')->name('data-archive.store');
        Route::get('/data-archive/{file}', [SuperuserDataArchiveController::class, 'download'])->where('file', DataArchiver::NAME_PATTERN)->name('data-archive.download');
        Route::delete('/data-archive/{file}', [SuperuserDataArchiveController::class, 'destroy'])->where('file', DataArchiver::NAME_PATTERN)->name('data-archive.destroy');
        Route::get('/demo-data', [SuperuserDatabaseMaintenanceController::class, 'demo'])->name('demo-data');
        Route::delete('/demo-data/{module}', [SuperuserDatabaseMaintenanceController::class, 'deleteDemo'])->whereIn('module', array_keys(ModuleDemoCleanup::MODULES))->name('demo-data.destroy');
        Route::get('/diagram', [SuperuserDatabaseController::class, 'diagram'])->name('diagram');
        Route::post('/database/cleanup/{key}', [SuperuserDatabaseController::class, 'cleanup'])->name('database.cleanup');
        Route::get('/database/{table}', [SuperuserDatabaseController::class, 'show'])->where('table', '[A-Za-z0-9_]+')->name('database.show');
        Route::delete('/database/{table}/rows', [SuperuserDatabaseController::class, 'destroyRows'])->where('table', '[A-Za-z0-9_]+')->name('database.rows.destroy');
        Route::delete('/database/{table}', [SuperuserDatabaseController::class, 'empty'])->where('table', '[A-Za-z0-9_]+')->name('database.empty');
    });
});

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('hris.index')
        : redirect()->route('login');
});

require __DIR__.'/auth.php';
