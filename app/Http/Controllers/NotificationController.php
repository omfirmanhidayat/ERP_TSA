<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The bell in the header: open one notice, or mark them all as read. */
class NotificationController extends Controller
{
    public function open(Request $request, string $id): RedirectResponse
    {
        $notice = $request->user()->notifications()->findOrFail($id);
        $notice->markAsRead();

        return redirect($notice->data['url'] ?? url()->previous());
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
