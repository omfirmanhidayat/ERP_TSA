<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\ChecksRecruitmentKey;
use App\Http\Controllers\Controller;
use App\Services\Branding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks the PIN of the recruitment HRD dashboard. HR sets the PIN in HRIS > Calon karyawan; the recruitment web app
 * asks here before it opens the dashboard. Wrong guesses are limited across all callers, since the web app reaches
 * this from Google's servers and not from the person's own address.
 */
class RecruitmentPinController extends Controller
{
    use ChecksRecruitmentKey;

    private const LIMITER = 'recruitment-pin-failures';

    private const MAX_FAILURES = 10;

    private const LOCK_SECONDS = 900;

    public function __invoke(Request $request, Branding $brand): JsonResponse
    {
        if ($refused = $this->refuse($request, $brand)) {
            return $refused;
        }
        $pin = (string) $request->validate(['pin' => ['required', 'string', 'max:20']])['pin'];

        $hash = $brand->get('recruitment_pin_hash');
        if (! $hash) {
            return response()->json(['ok' => false, 'message' => 'PIN dashboard belum dibuat. Buat PIN di HRIS > Calon karyawan.'], 409);
        }
        if (RateLimiter::tooManyAttempts(self::LIMITER, self::MAX_FAILURES)) {
            $minutes = (int) ceil(RateLimiter::availableIn(self::LIMITER) / 60);

            return response()->json(['ok' => false, 'message' => "Terlalu banyak PIN salah. Coba lagi dalam {$minutes} menit."], 429);
        }
        if (! Hash::check($pin, $hash)) {
            RateLimiter::hit(self::LIMITER, self::LOCK_SECONDS);

            return response()->json(['ok' => false, 'message' => 'PIN salah.'], 422);
        }

        return response()->json(['ok' => true]);
    }
}
