<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Services\Branding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The recruitment web app calls with the bearer key HR created in HRIS; its sha256 is kept in Branding.
 */
trait ChecksRecruitmentKey
{
    /** A 401 answer when the request does not carry the recruitment key, otherwise null. */
    private function refuse(Request $request, Branding $brand): ?JsonResponse
    {
        $hash = $brand->get('recruitment_token_hash');
        $token = (string) $request->bearerToken();

        return $hash && $token !== '' && hash_equals($hash, hash('sha256', $token))
            ? null
            : response()->json(['ok' => false, 'message' => 'Kunci integrasi rekrutmen salah atau belum dibuat di HRIS.'], 401);
    }
}
