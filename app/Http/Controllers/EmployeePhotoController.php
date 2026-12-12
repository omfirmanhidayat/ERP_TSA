<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\ImageCompressor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profile photos: shown on avatars and the organization chart, set by the employee or by HR. */
class EmployeePhotoController extends Controller
{
    /** Profile photos are small: the longest side in pixels. */
    public const MAX_SIDE = 800;

    public const RULES = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    public function show(Request $request, Employee $employee): StreamedResponse
    {
        abort_unless($request->user()->can('view', $employee) || $request->user()->canAny(['report.organization.view', 'report.attendance.view']), 403);
        abort_unless($employee->photo_path && Storage::disk('local')->exists($employee->photo_path), 404);

        return Storage::disk('local')->response($employee->photo_path, headers: ['Cache-Control' => 'private, max-age=86400']);
    }

    /** The signed-in employee changes their own photo. */
    public function update(Request $request, ImageCompressor $images): RedirectResponse
    {
        $employee = $request->user()->employee ?? abort(404, 'Akun ini tidak terhubung ke data karyawan.');
        $request->validate(['photo' => ['required', ...array_slice(self::RULES, 1)]], ['photo.required' => 'Pilih foto terlebih dahulu.']);
        self::replace($employee, $request->file('photo'), $images);

        return back()->with('status', 'Foto profil diganti.');
    }

    /** Store the new photo, compressed, and remove the old one. */
    public static function replace(Employee $employee, UploadedFile $photo, ImageCompressor $images): void
    {
        $old = $employee->photo_path;
        $employee->update(['photo_path' => $images->store($photo, "employees/{$employee->employee_number}", maxSide: self::MAX_SIDE)]);
        if ($old && $old !== $employee->photo_path) {
            Storage::disk('local')->delete($old);
        }
    }

    /** Use a picture already on the server, such as the applicant's pas foto, as the profile photo. */
    public static function replaceWith(Employee $employee, string $bytes, ImageCompressor $images): bool
    {
        [$bytes, $extension] = $images->compress($bytes, maxSide: self::MAX_SIDE) ?? [null, null];
        if ($bytes === null) {
            return false;
        }
        $old = $employee->photo_path;
        $path = "employees/{$employee->employee_number}/".Str::random(40).'.'.$extension;
        Storage::disk('local')->put($path, $bytes);
        $employee->update(['photo_path' => $path]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return true;
    }
}
