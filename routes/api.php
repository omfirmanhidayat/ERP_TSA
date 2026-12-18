<?php

use App\Http\Controllers\Api\MobileAccountController;
use App\Http\Controllers\Api\MobileAssetController;
use App\Http\Controllers\Api\MobileAuthController;
use App\Http\Controllers\Api\MobileHrisController;
use App\Http\Controllers\Api\MobileInventoryController;
use App\Http\Controllers\Api\MobileTeamController;
use App\Http\Controllers\Api\RecruitmentCandidateController;
use App\Http\Controllers\Api\RecruitmentInterviewController;
use App\Http\Controllers\Api\RecruitmentPinController;
use App\Http\Controllers\Api\RecruitmentWhatsAppController;
use App\Http\Controllers\Api\RecruitmentWhatsAppNumberController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use App\Http\Controllers\ChatBackgroundController;
use App\Http\Controllers\MobileWebController;
use App\Http\Controllers\PersonalProfileController;
use App\Http\Controllers\SuperuserSystemController;
use Illuminate\Support\Facades\Route;

Route::post('/recruitment/candidates', [RecruitmentCandidateController::class, 'store'])->middleware('throttle:60,1,recruitment')->name('api.recruitment.candidates');
Route::get('/recruitment/interviews', [RecruitmentInterviewController::class, 'index'])->middleware('throttle:120,1,recruitment-interviews')->name('api.recruitment.interviews.index');
Route::post('/recruitment/interviews', [RecruitmentInterviewController::class, 'store'])->middleware('throttle:30,1,recruitment-interviews-send')->name('api.recruitment.interviews.store');
Route::get('/recruitment/whatsapp', [RecruitmentWhatsAppController::class, 'index'])->middleware('throttle:240,1,recruitment-whatsapp')->name('api.recruitment.whatsapp.index');
Route::post('/recruitment/whatsapp', [RecruitmentWhatsAppController::class, 'store'])->middleware('throttle:60,1,recruitment-whatsapp-send')->name('api.recruitment.whatsapp.store');
Route::get('/recruitment/whatsapp/attachments/{id}', [RecruitmentWhatsAppController::class, 'attachment'])->whereNumber('id')->middleware('throttle:30,1,recruitment-whatsapp-attachments')->name('api.recruitment.whatsapp.attachment');
Route::post('/recruitment/pin', RecruitmentPinController::class)->middleware('throttle:30,1,recruitment-pin')->name('api.recruitment.pin');
Route::get('/recruitment/whatsapp/numbers', [RecruitmentWhatsAppNumberController::class, 'index'])->middleware('throttle:120,1,recruitment-wa-numbers')->name('api.recruitment.whatsapp.numbers.index');
Route::post('/recruitment/whatsapp/numbers', [RecruitmentWhatsAppNumberController::class, 'store'])->middleware('throttle:10,1,recruitment-wa-numbers-change')->name('api.recruitment.whatsapp.numbers.store');
Route::post('/recruitment/whatsapp/numbers/{session}/activate', [RecruitmentWhatsAppNumberController::class, 'activate'])->middleware('throttle:10,1,recruitment-wa-numbers-change')->where('session', '[A-Za-z0-9-]{1,64}')->name('api.recruitment.whatsapp.numbers.activate');
Route::delete('/recruitment/whatsapp/numbers/{session}', [RecruitmentWhatsAppNumberController::class, 'destroy'])->middleware('throttle:10,1,recruitment-wa-numbers-change')->where('session', '[A-Za-z0-9-]{1,64}')->name('api.recruitment.whatsapp.numbers.destroy');
Route::post('/webhooks/whatsapp', WhatsAppWebhookController::class)->middleware('throttle:600,1,whatsapp-webhook')->name('api.webhooks.whatsapp');

Route::prefix('mobile')->group(function () {
    Route::get('/branding', [SuperuserSystemController::class, 'mobileBranding'])->middleware('throttle:60,1,mobile-branding');
    Route::get('/branding/logo/{variant}', [SuperuserSystemController::class, 'mobileBrandingLogo'])->whereIn('variant', ['light', 'dark'])->middleware('throttle:120,1,mobile-branding-logo');
    Route::post('/login', [MobileAuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware(['mobile.token', 'throttle:120,1,mobile-api'])->group(function () {
        Route::post('/logout', [MobileAuthController::class, 'logout']);
        Route::get('/me', [MobileHrisController::class, 'me']);
        Route::post('/profile', [PersonalProfileController::class, 'mobile'])->middleware('throttle:20,1');
        Route::get('/profile/photo', [PersonalProfileController::class, 'mobilePhotoShow']);
        Route::post('/profile/photo', [PersonalProfileController::class, 'mobilePhotoUpdate'])->middleware('throttle:15,1');
        Route::post('/web-link', [MobileWebController::class, 'link'])->middleware('throttle:20,1,mobile-weblink');

        Route::get('/home', [MobileHrisController::class, 'home']);
        Route::get('/attendance', [MobileHrisController::class, 'attendance']);
        Route::get('/attendance/today', [MobileHrisController::class, 'attendanceToday']);
        Route::post('/attendance/check-in', [MobileHrisController::class, 'checkIn'])->middleware('throttle:10,1,mobile-attendance');
        Route::post('/attendance/check-out', [MobileHrisController::class, 'checkOut'])->middleware('throttle:10,1,mobile-attendance');
        Route::get('/corrections', [MobileHrisController::class, 'corrections']);
        Route::post('/corrections', [MobileHrisController::class, 'submitCorrection']);

        Route::get('/reference-lists', [MobileHrisController::class, 'referenceLists']);
        Route::get('/requests', [MobileHrisController::class, 'requests']);
        Route::post('/leave-requests', [MobileHrisController::class, 'submitRequest'])->defaults('type', 'leave');
        Route::post('/permit-requests', [MobileHrisController::class, 'submitRequest'])->defaults('type', 'permit');
        Route::get('/cash-advance/quote', [MobileHrisController::class, 'cashAdvanceQuote']);
        Route::post('/cash-advance-requests', [MobileHrisController::class, 'submitRequest'])->defaults('type', 'cash_advance');
        Route::get('/assets', [MobileHrisController::class, 'assets'])->middleware('module:asset');
        Route::post('/asset-requests', [MobileHrisController::class, 'submitRequest'])->defaults('type', 'asset')->middleware('module:asset');
        Route::post('/overtime-requests', [MobileHrisController::class, 'submitRequest'])->defaults('type', 'overtime');
        Route::delete('/requests/{type}/{id}', [MobileHrisController::class, 'cancelRequest'])->whereIn('type', ['leave', 'permit', 'cash_advance', 'overtime', 'asset'])->whereNumber('id');
        Route::get('/requests/{type}/{id}/attachment', [MobileTeamController::class, 'attachment'])->whereIn('type', ['leave', 'permit'])->whereNumber('id');

        Route::post('/payslips/unlock', [MobileHrisController::class, 'unlockPayslips'])->middleware('throttle:10,1,mobile-payslip');
        Route::get('/payslips', [MobileHrisController::class, 'payslips']);
        Route::get('/payslips/{item}', [MobileHrisController::class, 'payslip']);

        Route::post('/password', [MobileAccountController::class, 'password'])->middleware('throttle:6,1,password');
        Route::get('/notifications', [MobileAccountController::class, 'notifications']);
        Route::post('/notifications/read', [MobileAccountController::class, 'markRead']);
        Route::delete('/notifications', [MobileAccountController::class, 'clearNotifications']);
        Route::delete('/notifications/{id}', [MobileAccountController::class, 'destroyNotification'])->whereUuid('id');

        Route::get('/asset-overview', [MobileAssetController::class, 'overview'])->middleware('module:asset');
        Route::get('/asset-list', [MobileAssetController::class, 'index'])->middleware('module:asset');
        Route::get('/asset-list/{asset}', [MobileAssetController::class, 'show'])->whereNumber('asset')->middleware('module:asset');
        Route::get('/asset-requests', [MobileAssetController::class, 'requests'])->middleware('module:asset');

        Route::get('/team', [MobileTeamController::class, 'index']);
        Route::get('/approvals', [MobileTeamController::class, 'approvals']);
        Route::post('/approvals/{id}/action', [MobileTeamController::class, 'decide'])->whereNumber('id');
        Route::post('/corrections/{correction}/action', [MobileTeamController::class, 'decideCorrection']);

        Route::get('/chat-background', [ChatBackgroundController::class, 'show']);
        Route::get('/app-update', [SuperuserSystemController::class, 'mobileAppUpdate']);
        Route::get('/app-update/download', [SuperuserSystemController::class, 'downloadMobileApp']);

        Route::prefix('inventory')->middleware('module:inventory')->group(function () {
            Route::get('/reference', [MobileInventoryController::class, 'reference']);
            Route::get('/requests', [MobileInventoryController::class, 'requests']);
            Route::post('/requests', [MobileInventoryController::class, 'storeRequest'])->name('mobile.inventory.requests.store');
            Route::post('/requests/{inventoryRequest}/approve', [MobileInventoryController::class, 'decideRequest'])->whereNumber('inventoryRequest')->name('mobile.inventory.requests.approve');

            Route::get('/scanner/reference', [MobileInventoryController::class, 'scannerReference']);
            Route::get('/scanner/check', [MobileInventoryController::class, 'checkSerial']);
            Route::get('/scanner/reports', [MobileInventoryController::class, 'scanReports']);
            Route::post('/scanner/reports', [MobileInventoryController::class, 'storeScanReport'])->name('mobile.inventory.scanner.store');
            Route::post('/scanner/reports/{scanReport}/decide', [MobileInventoryController::class, 'decideScanReport'])->whereNumber('scanReport')->name('mobile.inventory.scanner.decide');
        });

        Route::prefix('chat')->name('mobile.chat.')->group(function () {
            require base_path('routes/chat.php');
        });
    });
});
