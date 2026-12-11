<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\MobileHrisController;
use App\Http\Requests\PersonalProfileRequest;
use App\Services\ImageCompressor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PersonalProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $employee = $request->user()->employee ?? abort(403);

        return view('hris::employees.personal', compact('employee'));
    }

    public function update(PersonalProfileRequest $request): RedirectResponse
    {
        $request->saveProfile();

        return back()->with('status', 'Kontak dan data pribadi disimpan.');
    }

    public function mobile(PersonalProfileRequest $request): JsonResponse
    {
        $request->saveProfile();

        return response()->json([
            'message' => 'Kontak dan data pribadi disimpan.',
            'data' => MobileHrisController::profile($request->user()->fresh()),
        ]);
    }

    public function mobilePhotoShow(Request $request): StreamedResponse
    {
        $employee = $request->user()->employee ?? abort(404, 'Akun ini tidak terhubung ke data karyawan.');
        abort_unless($employee->photo_path && Storage::disk('local')->exists($employee->photo_path), 404);

        return Storage::disk('local')->response($employee->photo_path, headers: ['Cache-Control' => 'private, max-age=3600']);
    }

    public function mobilePhotoUpdate(Request $request, ImageCompressor $images): JsonResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee && $employee->employment_status === 'active', 403, 'Akun tidak aktif atau belum terhubung ke data karyawan.');

        $request->validate(
            ['photo' => ['required', ...array_slice(EmployeePhotoController::RULES, 1)]],
            ['photo.required' => 'Pilih foto terlebih dahulu.'],
        );

        EmployeePhotoController::replace($employee, $request->file('photo'), $images);
        $employee->touch();

        return response()->json([
            'message' => 'Foto profil diperbarui.',
            'data' => MobileHrisController::profile($request->user()->fresh()),
        ]);
    }
}
