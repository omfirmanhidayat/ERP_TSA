<?php

namespace App\Http\Controllers;

use App\Services\Branding;
use App\Services\DatabaseBrowser;
use App\Services\ImageCompressor;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The superuser portal: the company's name, logo, colour and texts, so the app can be handed to another
 * company without touching the code. Open to the Super Admin only.
 */
class SuperuserController extends Controller
{
    /** Uploaded logos are brought down to this longest side, in pixels. */
    public const LOGO_SIDE = 800;

    private const LOGO_RULES = ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'];

    public function __construct(private Branding $brand) {}

    public function index(DatabaseBrowser $database): View
    {
        $tables = $database->tables();

        return view('superuser.index', [
            'tables' => $tables->count(),
            'rows' => $tables->sum('rows'),
            'size' => $tables->sum('size'),
            'largest' => $tables->sortByDesc('rows')->take(5)->values(),
            'cleanable' => collect($database->cleanups())->sum('rows'),
            'system' => [
                'Versi PHP' => PHP_VERSION,
                'Versi Laravel' => app()->version(),
                'Database' => DB::connection()->getDriverName().' · '.DB::connection()->getDatabaseName(),
                'Lingkungan' => app()->environment(),
                'Zona waktu' => config('app.timezone'),
                'Alamat web' => config('app.url'),
            ],
        ]);
    }

    public function identity(): View
    {
        return view('superuser.identity', ['settings' => $this->brand->all()]);
    }

    public function updateIdentity(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:40'],
            'app_tagline' => ['nullable', 'string', 'max:120'],
            'company_name' => ['required', 'string', 'max:100'],
            'company_short' => ['nullable', 'string', 'max:8'],
            'company_address' => ['nullable', 'string', 'max:255'],
            'company_phone' => ['nullable', 'string', 'max:40'],
            'company_email' => ['nullable', 'email', 'max:120'],
            'company_website' => ['nullable', 'url', 'max:120'],
        ], [], [
            'app_name' => 'nama aplikasi', 'app_tagline' => 'kepanjangan', 'company_name' => 'nama perusahaan', 'company_short' => 'singkatan',
            'company_address' => 'alamat', 'company_phone' => 'telepon', 'company_email' => 'email', 'company_website' => 'situs web',
        ]);
        $this->brand->save($data);

        return back()->with('status', 'Identitas disimpan. Nama baru tampil di semua halaman web dan cetakan.');
    }

    public function appearance(): View
    {
        return view('superuser.appearance', ['settings' => $this->brand->all(), 'brand' => $this->brand]);
    }

    public function updateAppearance(Request $request, ImageCompressor $images): RedirectResponse
    {
        $data = $request->validate([
            'accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/', function (string $attribute, mixed $value, Closure $fail) {
                if (preg_match('/^#[0-9a-fA-F]{6}$/', (string) $value) && Branding::contrastWithWhite((string) $value) < 4.5) {
                    $fail('Warna ini terlalu terang: tulisan putih di tombol tidak terbaca. Pilih warna yang lebih gelap.');
                }
            }],
            'logo_light' => self::LOGO_RULES,
            'logo_dark' => self::LOGO_RULES,
        ], ['accent_color.regex' => 'Pilih warna dari palet.', 'logo_light.image' => 'Logo harus berupa gambar PNG, JPG, atau WebP.', 'logo_dark.image' => 'Logo harus berupa gambar PNG, JPG, atau WebP.'], [
            'accent_color' => 'warna utama', 'logo_light' => 'logo', 'logo_dark' => 'logo untuk latar gelap',
        ]);

        $values = ['accent_color' => strtolower($data['accent_color'])];
        foreach (['logo_light', 'logo_dark'] as $field) {
            if ($request->hasFile($field)) {
                $values[$field] = $images->store($request->file($field), Branding::LOGO_DIRECTORY, keepTransparency: true, maxSide: self::LOGO_SIDE);
                $this->removeFile($this->brand->get($field));
            }
        }
        $this->brand->save($values);

        return back()->with('status', 'Logo dan warna disimpan.');
    }

    public function destroyLogo(string $variant): RedirectResponse
    {
        $field = 'logo_'.$variant;
        $this->removeFile($this->brand->get($field));
        $this->brand->save([$field => null]);

        return back()->with('status', $variant === 'dark' ? 'Logo untuk latar gelap dihapus.' : 'Logo dihapus, kembali ke logo bawaan.');
    }

    public function texts(): View
    {
        return view('superuser.texts', ['settings' => $this->brand->all(), 'stored' => DB::table('settings')->pluck('value', 'key')]);
    }

    public function updateTexts(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login_description' => ['nullable', 'string', 'max:400'],
            'login_features' => ['nullable', 'string', 'max:500'],
            'upcoming_modules' => ['nullable', 'string', 'max:300'],
            'announcement' => ['nullable', 'string', 'max:300'],
            'announcement_tone' => ['required', Rule::in(array_keys(Branding::TONES))],
        ], [], [
            'login_description' => 'keterangan halaman masuk', 'login_features' => 'keunggulan', 'upcoming_modules' => 'modul yang akan datang',
            'announcement' => 'pengumuman', 'announcement_tone' => 'jenis pengumuman',
        ]);
        $this->brand->save($data);

        return back()->with('status', filled($data['announcement'] ?? null) ? 'Teks disimpan dan pengumuman tampil untuk semua pengguna.' : 'Teks disimpan.');
    }

    /** The uploaded logo, open to everyone because the sign-in page shows it. */
    public function logo(string $variant): StreamedResponse
    {
        $path = $this->brand->get('logo_'.$variant);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    private function removeFile(?string $path): void
    {
        if ($path && str_starts_with($path, Branding::LOGO_DIRECTORY.'/')) {
            Storage::disk('local')->delete($path);
        }
    }
}
