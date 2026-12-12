<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecruitmentCandidate;
use App\Models\User;
use App\Notifications\AppNotice;
use App\Services\Branding;
use App\Services\ImageCompressor;
use App\Services\ModuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * Receives applicants marked Diterima in the recruitment web app, with their pas foto, KTP and CV. The app sends
 * the key HR generated on the HRIS "Calon karyawan" page. Sending the same applicant again updates the waiting
 * record; with "refresh" the app only brings an applicant HRIS already has up to date, whatever its status.
 */
class RecruitmentCandidateController extends Controller
{
    public function store(Request $request, Branding $brand, ModuleRegistry $modules, ImageCompressor $images): JsonResponse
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
            'refresh' => ['nullable', 'boolean'],
            'files' => ['nullable', 'array:'.implode(',', array_keys(RecruitmentCandidate::DOCUMENTS))],
            'files.*' => ['nullable', 'array:name,mime,data'],
            'files.*.name' => ['nullable', 'string', 'max:200'],
            'files.*.mime' => ['nullable', 'string', Rule::in(array_keys(RecruitmentCandidate::DOCUMENT_TYPES))],
            'files.*.data' => ['required_with:files.*', 'string', 'max:'.(int) ceil(RecruitmentCandidate::MAX_DOCUMENT_BYTES * 4 / 3) + 4],
        ]);
        $files = $data['files'] ?? [];
        $refresh = (bool) ($data['refresh'] ?? false);
        unset($data['files'], $data['refresh']);

        $candidate = RecruitmentCandidate::firstOrNew(['application_id' => $data['application_id']]);
        if ($refresh && ! $candidate->exists) {
            return response()->json(['ok' => true, 'status' => 'missing', 'message' => 'Pelamar ini tidak ada di HRIS (mungkin sudah dihapus), jadi dilewati.']);
        }

        $isNew = false;
        if ($candidate->status === 'hired') {
            $message = 'Pelamar ini sudah didata sebagai karyawan.';
        } elseif ($refresh) {
            $candidate->fill($data);
            $message = 'Data calon karyawan diperbarui.';
        } else {
            $isNew = ! $candidate->exists || $candidate->status === 'dismissed';
            $candidate->fill($data + ['status' => 'new']);
            if ($isNew) {
                $candidate->received_at = now();
            }
            $message = $isNew ? 'Masuk ke daftar calon karyawan HRIS.' : 'Data calon karyawan diperbarui.';
        }
        $candidate->save();

        $kept = [];
        foreach ($files as $kind => $file) {
            $bytes = base64_decode((string) ($file['data'] ?? ''), true);
            if ($bytes !== false && $bytes !== '' && $candidate->storeDocument($kind, $bytes, (string) ($file['name'] ?? ''), $images)) {
                $kept[] = RecruitmentCandidate::DOCUMENTS[$kind];
            }
        }
        if ($kept) {
            $candidate->save();
            $message .= ' Berkas: '.implode(', ', $kept).'.';
        }

        if ($isNew) {
            Notification::send(
                User::permission('hris.employee.manage')->get(),
                new AppNotice('Calon karyawan baru', "{$candidate->full_name} diterima untuk {$candidate->vacancy}. Lengkapi datanya di HRIS.", 'team', route('hris.recruitment.show', $candidate)),
            );
        }

        return response()->json(['ok' => true, 'status' => $candidate->status, 'message' => $message, 'files' => count($kept)], $isNew ? 201 : 200);
    }
}
