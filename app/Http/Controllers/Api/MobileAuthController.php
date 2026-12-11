<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AssetAccess;
use App\Services\InventoryAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MobileAuthController extends Controller
{
    public function login(Request $request, ActivityLogger $activity): JsonResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $user = User::where('username', Str::lower(trim($credentials['username'])))->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $activity->account('login_failed', $user, $request, $credentials['username'], 'Password salah atau akun tidak ada');

            return response()->json(['message' => 'Username atau password salah.'], 422);
        }

        if (! $user->employee && ! $user->can('hris.attendance.view') && AssetAccess::landing($user) === null && ! InventoryAccess::can($user, 'inventory.scanner.use')) {
            return response()->json(['message' => 'Akun belum terhubung dengan data karyawan.'], 403);
        }

        if ($user->isDeactivated()) {
            return response()->json(['message' => 'Akun ini sudah dinonaktifkan. Hubungi HR.'], 403);
        }

        $activity->account('login', $user, $request);
        $plainToken = Str::random(64);
        DB::table('employee_api_tokens')->insert([
            'user_id' => $user->id,
            'name' => $credentials['device_name'] ?? 'Android',
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $plainToken,
            'expires_at' => now()->addDays(30)->toIso8601String(),
            'user' => MobileHrisController::profile($user),
        ]);
    }

    public function logout(Request $request, ActivityLogger $activity): JsonResponse
    {
        $activity->account('logout', $request->user(), $request);
        DB::table('employee_api_tokens')->where('token_hash', hash('sha256', $request->bearerToken()))->delete();

        return response()->json(['message' => 'Sesi perangkat sudah ditutup.']);
    }
}
