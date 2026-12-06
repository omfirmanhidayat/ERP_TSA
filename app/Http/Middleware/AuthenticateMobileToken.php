<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMobileToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();

        if (! $plainToken) {
            return response()->json(['message' => 'Token autentikasi diperlukan.'], 401);
        }

        $token = DB::table('employee_api_tokens')
            ->where('token_hash', hash('sha256', $plainToken))
            ->first();

        if (! $token || ($token->expires_at && now()->greaterThan($token->expires_at))) {
            return response()->json(['message' => 'Token tidak valid atau sudah kedaluwarsa.'], 401);
        }

        $user = User::find($token->user_id);

        if (! $user || $user->isDeactivated()) {
            return response()->json(['message' => 'Akun tidak ditemukan atau sudah dinonaktifkan.'], 401);
        }

        DB::table('employee_api_tokens')->where('id', $token->id)->update(['last_used_at' => now()]);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
