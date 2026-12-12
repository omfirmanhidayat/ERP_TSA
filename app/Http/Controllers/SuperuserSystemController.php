<?php

namespace App\Http\Controllers;

use App\Services\AttendancePhotoCleaner;
use App\Services\Branding;
use App\Services\DatabaseBrowser;
use App\Services\ImageCompressor;
use App\Services\MobileAppRelease;
use App\Services\ModuleConnections;
use App\Services\ModuleRegistry;
use App\Services\ProjectRequirements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Portal superuser: modules that can be switched on, attendance photo retention, and the Android app download. */
class SuperuserSystemController extends Controller
{
    public function modules(ModuleRegistry $modules, ModuleConnections $connections): View
    {
        return view('superuser.modules', ['modules' => $modules->all(), 'connections' => $connections]);
    }

    public function updateModuleLinks(Request $request, ModuleConnections $connections): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['array:'.implode(',', $connections->connectable())],
            'mode.*' => ['string', Rule::in(['linked', 'standalone'])],
            'links' => ['array'],
            'links.*' => ['string', Rule::in(array_keys(ModuleConnections::LINKS))],
        ]);
        $connections->save(array_keys($data['mode'] ?? [], 'standalone', true), $data['links'] ?? []);

        return back()->with('status', 'Hubungan antar modul disimpan.');
    }

    public function projectOptions(ProjectRequirements $settings): View
    {
        return view('superuser.project-options', compact('settings'));
    }

    public function updateProjectOptions(Request $request, ProjectRequirements $settings): RedirectResponse
    {
        $flows = array_keys(ProjectRequirements::FORMS);
        $rules = ['modes' => ['required', 'array:'.implode(',', $flows)]];
        foreach ($flows as $flow) {
            $rules['modes.'.$flow] = ['required', Rule::in(['required', 'optional'])];
        }
        $settings->save($request->validate($rules)['modes']);

        return back()->with('status', 'Pengaturan pilihan project disimpan.');
    }

    public function updateModules(Request $request, ModuleRegistry $modules): RedirectResponse
    {
        $aliases = array_column($modules->all(), 'alias');
        $data = $request->validate(['modules' => ['array'], 'modules.*' => ['string', Rule::in($aliases)]]);
        $changed = $modules->save($data['modules'] ?? []);

        $parts = array_filter([
            $changed['on'] ? 'Diaktifkan: '.implode(', ', $changed['on']).'.' : null,
            $changed['off'] ? 'Dinonaktifkan: '.implode(', ', $changed['off']).'.' : null,
        ]);

        return back()->with('status', $parts ? implode(' ', $parts) : 'Tidak ada perubahan modul.');
    }

    public function photos(AttendancePhotoCleaner $cleaner): View
    {
        $previews = [];
        foreach (array_keys(AttendancePhotoCleaner::CHOICES) as $days) {
            $previews[$days] = $cleaner->preview($days);
        }

        return view('superuser.attendance-photos', [
            'days' => $cleaner->days(),
            'previews' => $previews,
            'lastRun' => $cleaner->lastRun(),
        ]);
    }

    public function updatePhotos(Request $request, Branding $brand): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', Rule::in(['off', ...array_map('strval', array_keys(AttendancePhotoCleaner::CHOICES))])]]);
        $brand->save(['attendance_photo_days' => $data['days'] === 'off' ? null : $data['days']]);

        return back()->with('status', $data['days'] === 'off'
            ? 'Foto absen disimpan selamanya. Penghapusan otomatis dimatikan.'
            : 'Foto absen yang lebih dari '.AttendancePhotoCleaner::CHOICES[(int) $data['days']].' akan dihapus otomatis setiap hari pukul 01.30.');
    }

    public function prunePhotos(Request $request, AttendancePhotoCleaner $cleaner): RedirectResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', Rule::in(array_keys(AttendancePhotoCleaner::CHOICES))]]);
        $result = $cleaner->prune((int) $data['days']);

        return back()->with('status', $result['photos'] > 0
            ? "{$result['photos']} foto absen dari {$result['records']} catatan kehadiran dihapus, ".DatabaseBrowser::size($result['bytes']).' ruang kembali tersedia. Jam dan lokasi absen tetap tersimpan.'
            : 'Tidak ada foto absen yang lebih dari '.AttendancePhotoCleaner::CHOICES[(int) $data['days']].'.');
    }

    public function mobileApp(MobileAppRelease $release, Branding $brand): View
    {
        return view('superuser.mobile-app', ['current' => $release->current(), 'build' => $release->localBuild(), 'announced' => $release->announced(), 'brand' => $brand]);
    }

    public function updateMobileAppBranding(Request $request, Branding $brand, ImageCompressor $images): RedirectResponse
    {
        $logoRule = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'];
        $data = $request->validate([
            'mobile_app_name' => ['nullable', 'string', 'max:40'],
            'mobile_app_logo_light' => $logoRule,
            'mobile_app_logo_dark' => $logoRule,
        ], [
            'mobile_app_logo_light.image' => 'Logo aplikasi Android harus berupa gambar PNG, JPG, atau WebP.',
            'mobile_app_logo_dark.image' => 'Logo aplikasi Android untuk latar gelap harus berupa gambar PNG, JPG, atau WebP.',
        ], [
            'mobile_app_name' => 'nama aplikasi Android',
            'mobile_app_logo_light' => 'logo aplikasi Android',
            'mobile_app_logo_dark' => 'logo aplikasi Android latar gelap',
        ]);

        $name = trim((string) ($data['mobile_app_name'] ?? ''));
        $values = ['mobile_app_name' => $name !== '' ? $name : null];

        foreach (['mobile_app_logo_light', 'mobile_app_logo_dark'] as $field) {
            if ($request->hasFile($field)) {
                $previous = $brand->get($field);
                $values[$field] = $images->store($request->file($field), Branding::LOGO_DIRECTORY, keepTransparency: true, maxSide: SuperuserController::LOGO_SIDE);
                if ($previous && str_starts_with($previous, Branding::LOGO_DIRECTORY.'/')) {
                    Storage::disk('local')->delete($previous);
                }
            }
        }

        $brand->save($values);

        return back()->with('status', 'Nama dan logo aplikasi Android disimpan. Perubahan otomatis tampil saat aplikasi dibuka.');
    }

    public function destroyMobileAppLogo(string $variant, Branding $brand): RedirectResponse
    {
        $field = 'mobile_app_logo_'.$variant;
        $previous = $brand->get($field);
        if ($previous && str_starts_with($previous, Branding::LOGO_DIRECTORY.'/')) {
            Storage::disk('local')->delete($previous);
        }
        $brand->save([$field => null]);

        return back()->with('status', $variant === 'dark'
            ? 'Logo aplikasi Android untuk latar gelap dihapus.'
            : 'Logo aplikasi Android dihapus, kembali mengikuti logo portal.');
    }

    public function mobileLogo(string $variant, Branding $brand): StreamedResponse
    {
        $path = $brand->get('mobile_app_logo_'.$variant);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    public function mobileBranding(Branding $brand): JsonResponse
    {
        return response()->json(['data' => $brand->mobileBranding()]);
    }

    public function mobileBrandingLogo(string $variant, Branding $brand): BinaryFileResponse
    {
        $path = $brand->mobileAppLogoPath($variant === 'dark');
        abort_unless($path && is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=300']);
    }

    public function uploadMobileAppChunk(Request $request, MobileAppRelease $release): JsonResponse
    {
        $data = $request->validate([
            'upload' => ['required', 'string', 'max:64'],
            'index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:'.(int) (MobileAppRelease::CHUNK_BYTES / 1024 + 1)],
        ]);

        return response()->json(['received' => $release->receive($data['upload'], (int) $data['index'], $request->file('chunk'))]);
    }

    public function publishMobileApp(Request $request, MobileAppRelease $release): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['required', Rule::in(['upload', 'build'])],
            'upload' => ['required_if:source,upload', 'nullable', 'string', 'max:64'],
            'version' => ['required_if:source,upload', 'nullable', 'string', 'max:30', 'regex:/^[0-9A-Za-z.\- ]+$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['upload.required_if' => 'Pilih berkas APK terlebih dahulu.', 'version.required_if' => 'Isi nomor versi aplikasi.'], ['version' => 'versi']);

        $data['source'] === 'build'
            ? $release->publishBuild($data['notes'] ?? null)
            : $release->publishUpload($data['upload'], trim($data['version']), $data['notes'] ?? null);

        return back()->with('status', 'Aplikasi Android versi '.$release->current()['version'].' siap diunduh.');
    }

    public function announceMobileApp(Request $request, MobileAppRelease $release): RedirectResponse
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:300']]);
        $count = $release->announce($data['message'] ?? null);

        return back()->with('status', "Notifikasi pembaruan versi {$release->current()['version']} dikirim ke {$count} akun, di web dan aplikasi Android.");
    }

    /** What the Android app needs to compare with its own version. */
    public function mobileAppUpdate(MobileAppRelease $release): JsonResponse
    {
        return response()->json(['data' => $release->forMobile()]);
    }

    public function destroyMobileApp(MobileAppRelease $release): RedirectResponse
    {
        $release->remove();

        return back()->with('status', 'Berkas aplikasi Android dihapus dari portal.');
    }

    /** The newest APK, for anyone signed in: employees open this link on their phone to install the app. */
    public function downloadMobileApp(MobileAppRelease $release): BinaryFileResponse
    {
        $current = $release->current();
        abort_unless($current, 404, 'Aplikasi Android belum diunggah oleh superuser.');

        return response()->download((string) $release->path(), $current['file_name'], ['Content-Type' => 'application/vnd.android.package-archive']);
    }
}
