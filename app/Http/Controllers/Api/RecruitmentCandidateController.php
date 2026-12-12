<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecruitmentCandidate;
use App\Models\User;
use App\Notifications\AppNotice;
use App\Services\Branding;
use App\Services\ModuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/**
 * Receives applicants marked Diterima in the recruitment web app. The app sends the key HR generated on the
 * HRIS "Calon karyawan" page; sending the same applicant again updates the waiting record.
 */
class RecruitmentCandidateController extends Controller
{
    public function store(Request $request, Branding $brand, ModuleRegistry $modules): JsonResponse
    {
        $hash = $brand->get('recruitment_token_hash');
        $token = (string) $request->bearerToken();
        if (! $hash || $token === '' || ! hash_equals($hash, hash('sha256', $token))) {
            return response()->json(['ok' => false, 'message' => 'Kunci integrasi rekrutmen salah atau belum dibuat di HRIS.'], 401);
        }
        if (! $modules->isActive('hris')) {
            return response()->json(['ok' => false, 'message' => 'Modul HRIS sedang dinonaktifkan.'], 503);
        }

        $data = $request->validate([
            'application_id' => ['required', 'string', 'max:40'],
            'full_name' => ['required', 'string', 'max:255'],
            'identity_number' => ['nullable', 'string', 'max:40'],
            'birth_place' => ['nullable', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date_format:Y-m-d'],
            'gender' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'vacancy' => ['nullable', 'string', 'max:255'],
            'placement' => ['nullable', 'string', 'max:255'],
            'ready_to_join' => ['nullable', 'string', 'max:255'],
            'details' => ['nullable', 'array', 'max:60'],
            'details.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $candidate = RecruitmentCandidate::firstOrNew(['application_id' => $data['application_id']]);
        if ($candidate->status === 'hired') {
            return response()->json(['ok' => true, 'status' => 'hired', 'message' => 'Pelamar ini sudah didata sebagai karyawan.']);
        }
        $isNew = ! $candidate->exists || $candidate->status === 'dismissed';
        $candidate->fill($data + ['status' => 'new']);
        if ($isNew) {
            $candidate->received_at = now();
        }
        $candidate->save();

        if ($isNew) {
            Notification::send(
                User::permission('hris.employee.manage')->get(),
                new AppNotice('Calon karyawan baru', "{$candidate->full_name} diterima untuk {$candidate->vacancy}. Lengkapi datanya di HRIS.", 'team', route('hris.recruitment.index')),
            );
        }

        return response()->json(['ok' => true, 'status' => 'new', 'message' => $isNew ? 'Masuk ke daftar calon karyawan HRIS.' : 'Data calon karyawan diperbarui.'], $isNew ? 201 : 200);
    }
}
