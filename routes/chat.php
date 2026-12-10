<?php

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

/*
 * Chat endpoints, loaded twice: under /chat/data for the web page (session) and under /api/mobile/chat for the app.
 */
Route::middleware('throttle:180,1,chat-read')->group(function () {
    Route::get('/poll', [ChatController::class, 'poll'])->name('poll');
    Route::get('/conversations', [ChatController::class, 'conversations'])->name('conversations');
    Route::get('/contacts', [ChatController::class, 'contacts'])->name('contacts');
    Route::get('/conversations/{conversation}', [ChatController::class, 'show'])->name('show');
});

Route::post('/conversations/{conversation}/messages', [ChatController::class, 'send'])->name('send')->middleware('throttle:120,1,chat');

Route::middleware('throttle:60,1,chat-write')->group(function () {
    Route::post('/direct', [ChatController::class, 'direct'])->name('direct');
    Route::post('/groups', [ChatController::class, 'storeGroup'])->name('groups.store');
    Route::post('/broadcasts', [ChatController::class, 'storeBroadcast'])->name('broadcasts.store');
    Route::put('/conversations/{conversation}', [ChatController::class, 'update'])->name('update');
    Route::delete('/conversations/{conversation}', [ChatController::class, 'destroy'])->name('destroy');
    Route::post('/conversations/{conversation}/clear', [ChatController::class, 'clear'])->name('clear');
    Route::post('/conversations/{conversation}/read', [ChatController::class, 'read'])->name('read');
    Route::post('/conversations/{conversation}/members', [ChatController::class, 'addMembers'])->name('members.store');
    Route::delete('/conversations/{conversation}/members/{member}', [ChatController::class, 'removeMember'])->name('members.destroy');
    Route::put('/conversations/{conversation}/members/{member}', [ChatController::class, 'setAdmin'])->name('members.update');
});
