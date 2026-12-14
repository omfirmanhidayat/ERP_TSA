<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * The name, logo, colour and texts the app shows, set by the Super Admin in the superuser portal so the
 * same app can be handed to another company. Values live in the settings table and are cached until saved again;
 * anything never set falls back to DEFAULTS.
 */
class Branding
{
    private const CACHE_KEY = 'app-settings';

    /** Where uploaded logos are kept, on the local disk. */
    public const LOGO_DIRECTORY = 'branding';

    public const DEFAULT_ACCENT = '#3b6fe0';

    /** @var array<string, string|null> */
    public const DEFAULTS = [
        'app_name' => 'SI KOCAK',
        'app_tagline' => 'Sistem Integrasi Keuangan, Operasional, Cabang, Aset, dan Karyawan',
        'company_name' => 'PT. Tiga Sinergy Abadi',
        'company_short' => 'TSA',
        'company_address' => null,
        'company_phone' => null,
        'company_email' => null,
        'company_website' => null,
        'accent_color' => self::DEFAULT_ACCENT,
        'login_description' => null,
        'login_features' => "Absensi dengan GPS dan foto\nPersetujuan cuti, izin, kasbon, dan aset\nAset dan gudang di setiap cabang",
        'upcoming_modules' => "Project Network\nMaterial\nPOS\nCompany Balance",
        'announcement' => null,
        'announcement_tone' => 'info',
        'logo_light' => null,
        'logo_dark' => null,
        'chat_background' => 'default',
        'chat_background_mobile' => 'default',
        'login_background' => 'default',
        'modules_disabled' => null,
        'modules_standalone' => null,
        'module_links_off' => null,
        'recruitment_token_hash' => null,
        'recruitment_pin_hash' => null,
        'openwa_session' => null,
        'attendance_photo_days' => null,
        'attendance_photo_last_run' => null,
        'mobile_app_name' => null,
        'mobile_app_logo_light' => null,
        'mobile_app_logo_dark' => null,
        'mobile_app_path' => null,
        'mobile_app_version' => null,
        'mobile_app_notes' => null,
        'mobile_app_published_at' => null,
        'mobile_app_announced' => null,
        'attendance_correction_days' => null,
        'project_selection_employee' => null,
        'project_selection_asset_transaction' => null,
        'project_selection_accounting_document' => null,
        'project_selection_accounting_entry' => null,
        'project_selection_accounting_budget' => null,
        'backup_frequency' => null,
        'backup_time' => null,
        'backup_weekday' => null,
        'backup_month_day' => null,
        'backup_configured_at' => null,
        'backup_last_slot' => null,
    ];

    /** Chat wallpapers: one for wide screens, one tall for phones, the app, and the floating chat window. */
    public const CHAT_BACKGROUNDS = ['wide' => 'chat_background', 'mobile' => 'chat_background_mobile'];

    /** The pictures that come with the app, in public/. A missing tall one falls back to the wide one. */
    private const CHAT_DEFAULT_FILES = ['wide' => 'images/chat-bg.webp', 'mobile' => 'images/chat-bg-mobile.webp'];

    /** Colour under the wallpaper while it loads, close to the picture's own navy. */
    private const CHAT_UNDERLAY = '#0d1633';

    public const TONES = ['info' => 'Informasi', 'warn' => 'Peringatan', 'danger' => 'Penting'];

    /** @var array<string, string|null>|null */
    private ?array $stored = null;

    /** The saved value; a field saved empty stays empty, one never saved gives its default. */
    public function get(string $key): ?string
    {
        $stored = $this->stored();

        return array_key_exists($key, $stored) ? $stored[$key] : self::DEFAULTS[$key] ?? null;
    }

    /** @return array<string, string|null> every setting, with defaults filled in */
    public function all(): array
    {
        return array_combine(array_keys(self::DEFAULTS), array_map(fn (string $key) => $this->get($key), array_keys(self::DEFAULTS)));
    }

    /** @param array<string, string|null> $values */
    public function save(array $values): void
    {
        $now = now();
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value === '' ? null : $value, 'updated_at' => $now, 'created_at' => $now]);
        }
        $this->forget();
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->stored = null;
    }

    public function appName(): string
    {
        return (string) $this->get('app_name');
    }

    public function tagline(): string
    {
        return (string) $this->get('app_tagline');
    }

    public function company(): string
    {
        return (string) $this->get('company_name');
    }

    public function companyShort(): string
    {
        return (string) $this->get('company_short');
    }

    public function loginDescription(): string
    {
        return $this->get('login_description')
            ?? 'Absensi karyawan lapangan, pengajuan dengan persetujuan berlapis, penggajian dan kasbon, serta aset di setiap cabang '.$this->company().' dalam satu tempat.';
    }

    /** @return list<string> */
    public function lines(string $key): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->get($key)))));
    }

    /** Address, phone, email and website on one line, for printed documents. */
    public function contactLine(): string
    {
        return implode(' · ', array_filter([$this->get('company_address'), $this->get('company_phone'), $this->get('company_email'), $this->get('company_website')]));
    }

    /** The tagline with the first letter of each capitalised word in the accent colour, as the acronym reads. */
    public function taglineHtml(): HtmlString
    {
        return new HtmlString(preg_replace('/(?<![\p{L}\p{N}])(\p{Lu})/u', '<span class="text-fiber">$1</span>', e($this->tagline())));
    }

    public function hasLogo(bool $dark = false): bool
    {
        $path = $this->get($dark ? 'logo_dark' : 'logo_light');

        return $path !== null && Storage::disk('local')->exists($path);
    }

    /** Logo for light surfaces, or for dark ones (the header); a dark logo falls back to the light one. */
    public function logoUrl(bool $dark = false): string
    {
        if ($dark && ! $this->hasLogo(true) && $this->hasLogo()) {
            return $this->logoUrl();
        }
        $variant = $dark ? 'dark' : 'light';
        if ($this->hasLogo($dark)) {
            return route('branding.logo', ['variant' => $variant, 'v' => substr(md5((string) $this->get('logo_'.$variant)), 0, 8)]);
        }

        return asset($dark ? 'images/logo-tsa-dark.png' : 'images/logo-tsa.png');
    }

    public function mobileAppName(): string
    {
        return trim((string) $this->get('mobile_app_name')) ?: $this->appName();
    }

    public function hasMobileAppLogo(bool $dark = false): bool
    {
        $path = $this->get($dark ? 'mobile_app_logo_dark' : 'mobile_app_logo_light');

        return $path !== null && Storage::disk('local')->exists($path);
    }

    public function mobileAppLogoPath(bool $dark = false): ?string
    {
        $keys = $dark
            ? ['mobile_app_logo_dark', 'mobile_app_logo_light', 'logo_dark', 'logo_light']
            : ['mobile_app_logo_light', 'logo_light'];

        foreach ($keys as $key) {
            $path = $this->get($key);
            if ($path !== null && Storage::disk('local')->exists($path)) {
                return Storage::disk('local')->path($path);
            }
        }

        return null;
    }

    public function mobileAppLogoUrl(bool $dark = false): string
    {
        if ($dark && ! $this->hasMobileAppLogo(true) && $this->hasMobileAppLogo()) {
            return $this->mobileAppLogoUrl();
        }
        $variant = $dark ? 'dark' : 'light';
        if ($this->hasMobileAppLogo($dark)) {
            return route('branding.mobile-logo', ['variant' => $variant, 'v' => substr(md5((string) $this->get('mobile_app_logo_'.$variant)), 0, 8)]);
        }

        return $this->logoUrl($dark);
    }

    public function needsMobilePlateOnDark(): bool
    {
        return ($this->hasMobileAppLogo(false) && ! $this->hasMobileAppLogo(true))
            || (! $this->hasMobileAppLogo(true) && ! $this->hasMobileAppLogo(false) && $this->needsPlateOnDark());
    }

    public function mobileAppLogoVersion(bool $dark = false): ?string
    {
        $path = $this->mobileAppLogoPath($dark);

        return $path ? substr(md5($path.'|'.@filemtime($path)), 0, 8) : null;
    }

    /** @return array{app_name: string, company_name: string, logo_light_version: ?string, logo_dark_version: ?string} */
    public function mobileBranding(): array
    {
        return [
            'app_name' => $this->mobileAppName(),
            'company_name' => $this->company(),
            'logo_light_version' => $this->mobileAppLogoVersion(false),
            'logo_dark_version' => $this->mobileAppLogoVersion(true),
        ];
    }

    /** default (the picture that comes with the app), custom (uploaded in the portal) or none (the plain pattern). */
    public function chatBackgroundMode(string $variant): string
    {
        $value = (string) $this->get(self::CHAT_BACKGROUNDS[$variant]);
        if ($value === 'none') {
            return 'none';
        }

        return str_starts_with($value, self::LOGO_DIRECTORY.'/') && Storage::disk('local')->exists($value) ? 'custom' : 'default';
    }

    /** The wallpaper file on disk, or null when the plain pattern is chosen. */
    public function chatBackgroundPath(string $variant): ?string
    {
        return match ($this->chatBackgroundMode($variant)) {
            'none' => null,
            'custom' => Storage::disk('local')->path((string) $this->get(self::CHAT_BACKGROUNDS[$variant])),
            default => is_file(public_path(self::CHAT_DEFAULT_FILES[$variant])) ? public_path(self::CHAT_DEFAULT_FILES[$variant]) : public_path(self::CHAT_DEFAULT_FILES['wide']),
        };
    }

    public function chatBackgroundUrl(string $variant): ?string
    {
        $path = $this->chatBackgroundPath($variant);

        return $path ? route('branding.chat-background', ['variant' => $variant, 'v' => substr(md5($path.'|'.@filemtime($path)), 0, 8)]) : null;
    }

    /** default (the mountain picture that comes with the app), custom (uploaded in the portal) or none (a plain dark panel). */
    public function loginBackgroundMode(): string
    {
        $value = (string) $this->get('login_background');
        if ($value === 'none') {
            return 'none';
        }

        return str_starts_with($value, self::LOGO_DIRECTORY.'/') && Storage::disk('local')->exists($value) ? 'custom' : 'default';
    }

    /** The picture beside the sign-in form, or null when the plain panel is chosen. */
    public function loginBackgroundPath(): ?string
    {
        return match ($this->loginBackgroundMode()) {
            'none' => null,
            'custom' => Storage::disk('local')->path((string) $this->get('login_background')),
            default => public_path('images/login-bg.svg'),
        };
    }

    public function loginBackgroundUrl(): ?string
    {
        $path = $this->loginBackgroundPath();

        return $path ? route('branding.login-background', ['v' => substr(md5($path.'|'.@filemtime($path)), 0, 8)]) : null;
    }

    /**
     * The wallpaper behind chat messages: the wide picture on large screens, the tall one on phones and in the floating
     * chat window, which is taller than it is wide. A variant set to none keeps the plain pattern there; nothing when both do.
     */
    public function chatBackgroundCss(): ?HtmlString
    {
        $wide = $this->chatBackgroundUrl('wide');
        $mobile = $this->chatBackgroundUrl('mobile');
        if (! $wide && ! $mobile) {
            return null;
        }
        $picture = fn (string $url) => 'background:'.self::CHAT_UNDERLAY." url('{$url}') center/cover no-repeat";
        $css = $wide ? '@media (width >= 48rem){.chat-messages:not(.cw .chat-messages){'.$picture($wide).'}}' : '';
        if ($mobile) {
            $css .= '@media (width < 48rem){.chat-messages{'.$picture($mobile).'}}.cw .chat-messages{'.$picture($mobile).'}';
        }

        return new HtmlString($css);
    }

    /** True when the header needs a light plate behind the logo: an uploaded logo without a version for dark surfaces. */
    public function needsPlateOnDark(): bool
    {
        return $this->hasLogo() && ! $this->hasLogo(true);
    }

    /** CSS that swaps the accent colour, or nothing when the default is kept. */
    public function accentCss(): ?HtmlString
    {
        $accent = strtolower((string) $this->get('accent_color'));
        if ($accent === self::DEFAULT_ACCENT || ! preg_match('/^#[0-9a-f]{6}$/', $accent)) {
            return null;
        }

        return new HtmlString(":root{--color-fiber:{$accent};--color-fiber-dark:{$accent};--color-fiber-ink:{$accent};--color-fiber-soft:color-mix(in srgb,{$accent} 10%,#fff);--color-focus:{$accent};--color-st-present:{$accent};--color-as-available:{$accent}}"
            .":root[data-theme='dark']{--color-fiber:{$accent};--color-fiber-dark:{$accent};--color-fiber-ink:color-mix(in srgb,{$accent} 65%,#fff);--color-fiber-soft:color-mix(in srgb,{$accent} 24%,#000);--color-focus:color-mix(in srgb,{$accent} 65%,#fff)}");
    }

    /** Contrast of white text on the colour, from 1 to 21. Buttons need at least 4.5 to stay readable. */
    public static function contrastWithWhite(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return round(1.05 / ($luminance + 0.05), 2);
    }

    /** @return array<string, string|null> */
    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }
        try {
            return $this->stored = Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('settings')->pluck('value', 'key')->all());
        } catch (QueryException) {
            // Before the settings table is migrated the defaults are used.
            return $this->stored = [];
        }
    }
}
