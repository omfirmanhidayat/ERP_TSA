<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EmployeeAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/** Password and notifications of the signed-in account. */
class MobileAccountController extends Controller
{
    /** Change the password. This phone stays signed in, every other device has to sign in again. */
    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(EmployeeAccounts::MIN_PASSWORD)->letters()->numbers()],
        ], ['password.different' => 'Password baru harus berbeda dari password saat ini.']);
        $user = $request->user();
        if (! password_verify($data['current_password'], $user->password)) {
            return response()->json(['message' => 'Password saat ini salah.', 'errors' => ['current_password' => ['Password saat ini salah.']]], 422);
        }
        $user->forceFill(['password' => $data['password']])->save();
        DB::table('employee_api_tokens')->where('user_id', $user->id)->where('token_hash', '!=', hash('sha256', (string) $request->bearerToken()))->delete();

        return response()->json(['message' => 'Password diganti.']);
    }

    /** The latest notifications, newest first. */
    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread' => $user->unreadNotifications()->count(),
            'data' => $user->notifications()->limit(40)->get()->map(fn (DatabaseNotification $notice) => [
                'id' => $notice->id, 'title' => $notice->data['title'] ?? '', 'body' => $notice->data['body'] ?? '', 'target' => $notice->data['target'] ?? 'home',
                'read' => $notice->read_at !== null, 'created_at' => $notice->created_at->toIso8601String(), 'when' => $notice->created_at->diffForHumans(),
            ]),
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['nullable', 'array'], 'ids.*' => ['string']])['ids'] ?? null;
        $request->user()->unreadNotifications()->when($ids, fn ($query) => $query->whereIn('id', $ids))->update(['read_at' => now()]);

        return response()->json(['unread' => $request->user()->unreadNotifications()->count()]);
    }

    /** Remove one of the user's own notifications, swiped away in the app. */
    public function destroyNotification(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->delete();

        return response()->json(['message' => 'Notifikasi dihapus.', 'unread' => $request->user()->unreadNotifications()->count()]);
    }

    /** Remove all of the user's notifications. */
    public function clearNotifications(Request $request): JsonResponse
    {
        $request->user()->notifications()->delete();

        return response()->json(['message' => 'Semua notifikasi dihapus.', 'unread' => 0]);
    }
}
