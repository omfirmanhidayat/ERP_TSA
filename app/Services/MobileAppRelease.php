<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AppNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The Android app (APK) offered for download from the portal. The file is sent in small pieces because the server
 * accepts at most a couple of megabytes per request; the pieces are joined on the server and the result replaces the
 * previous release. On a development machine the newest Gradle build can be published without uploading.
 */
class MobileAppRelease
{
    public const DIRECTORY = 'mobile-app';

    /** Bytes per piece sent by the browser, below the usual 2 MB upload limit. */
    public const CHUNK_BYTES = 1048576;

    public const MAX_BYTES = 209715200;

    /** Where Gradle leaves the APK, newest first. */
    private const BUILDS = ['android/app/build/outputs/apk/release/app-release.apk', 'android/app/build/outputs/apk/debug/app-debug.apk'];

    public function __construct(private Branding $brand) {}

    /** @return array{version: string, notes: ?string, bytes: int, published_at: CarbonImmutable, file_name: string}|null */
    public function current(): ?array
    {
        $path = $this->brand->get('mobile_app_path');
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $version = (string) $this->brand->get('mobile_app_version');

        return [
            'version' => $version,
            'notes' => $this->brand->get('mobile_app_notes'),
            'bytes' => Storage::disk('local')->size($path),
            'published_at' => CarbonImmutable::parse((string) $this->brand->get('mobile_app_published_at')),
            'file_name' => Str::slug($this->brand->mobileAppName()).'-'.Str::slug($version, '.').'.apk',
        ];
    }

    public function path(): ?string
    {
        return $this->current() ? Storage::disk('local')->path((string) $this->brand->get('mobile_app_path')) : null;
    }

    /** Append one piece of an upload; pieces must arrive in order. Returns the bytes received so far. */
    public function receive(string $upload, int $index, UploadedFile $piece): int
    {
        $part = $this->partPath($upload);
        $disk = Storage::disk('local');
        $received = $disk->exists($part) ? $disk->size($part) : 0;
        if ($index === 0) {
            $disk->put($part, '');
            $received = 0;
        } elseif ($received !== $index * self::CHUNK_BYTES) {
            throw ValidationException::withMessages(['file' => 'Potongan berkas tidak berurutan. Ulangi unggahan.']);
        }
        if ($received + $piece->getSize() > self::MAX_BYTES) {
            $disk->delete($part);
            throw ValidationException::withMessages(['file' => 'Berkas APK maksimal 200 MB.']);
        }
        $handle = fopen($disk->path($part), 'ab');
        fwrite($handle, (string) file_get_contents($piece->getRealPath()));
        fclose($handle);

        return $received + $piece->getSize();
    }

    /** Make a finished upload the release offered for download. */
    public function publishUpload(string $upload, string $version, ?string $notes): void
    {
        $part = $this->partPath($upload);
        if (! Storage::disk('local')->exists($part)) {
            throw ValidationException::withMessages(['file' => 'Pilih berkas APK terlebih dahulu.']);
        }
        $this->publish(Storage::disk('local')->path($part), $version, $notes, move: true);
    }

    /** Publish the newest Gradle build in this project folder. */
    public function publishBuild(?string $notes): void
    {
        $build = $this->localBuild();
        if (! $build) {
            throw ValidationException::withMessages(['source' => 'Belum ada hasil build Android di folder proyek.']);
        }
        $this->publish($build['path'], $build['version'], $notes, move: false);
    }

    /** @return array{path: string, version: string, built_at: CarbonImmutable, bytes: int}|null */
    public function localBuild(): ?array
    {
        foreach (self::BUILDS as $relative) {
            $path = base_path($relative);
            if (is_file($path)) {
                preg_match('/versionName\s*=\s*"([^"]+)"/', (string) @file_get_contents(base_path('android/app/build.gradle.kts')), $match);

                return ['path' => $path, 'version' => $match[1] ?? 'build', 'built_at' => CarbonImmutable::createFromTimestamp((int) filemtime($path))->setTimezone(config('app.timezone')), 'bytes' => (int) filesize($path)];
            }
        }

        return null;
    }

    /**
     * Tell every account that can still sign in that this release is ready: a notification in the bell on the web and
     * in the Android app, which downloads and installs it over the installed app when tapped.
     *
     * @return int how many accounts were told
     */
    public function announce(?string $message = null): int
    {
        $current = $this->current();
        if (! $current) {
            throw ValidationException::withMessages(['announce' => 'Terbitkan aplikasi terlebih dahulu.']);
        }
        $notice = new AppNotice(
            'Aplikasi '.$this->brand->mobileAppName().' versi '.$current['version'].' tersedia',
            trim((string) $message) !== '' ? trim((string) $message) : 'Ketuk untuk mengunduh dan memasang pembaruan di atas aplikasi yang sudah ada.',
            'app_update',
            route('mobile-app.download'),
        );
        $count = 0;
        User::query()
            ->where(fn (Builder $query) => $query->whereDoesntHave('employee')->orWhereHas('employee', fn (Builder $employee) => $employee->where('employment_status', 'active')))
            ->chunkById(200, function ($users) use ($notice, &$count): void {
                Notification::send($users, $notice);
                $count += $users->count();
            });
        $this->brand->save(['mobile_app_announced' => json_encode(['version' => $current['version'], 'at' => now()->toIso8601String(), 'count' => $count])]);

        return $count;
    }

    /** @return array{version: string, at: string, count: int}|null the last announcement, when it was for the current release */
    public function announced(): ?array
    {
        $announced = json_decode((string) $this->brand->get('mobile_app_announced'), true);

        return is_array($announced) && ($announced['version'] ?? null) === ($this->current()['version'] ?? false) ? $announced : null;
    }

    /** @return array{version: ?string, notes: ?string, bytes: ?int, published_at: ?string} what the Android app compares with its own version */
    public function forMobile(): array
    {
        $current = $this->current();

        return [
            'version' => $current['version'] ?? null,
            'notes' => $current['notes'] ?? null,
            'bytes' => $current['bytes'] ?? null,
            'published_at' => $current ? $current['published_at']->toIso8601String() : null,
        ];
    }

    public function remove(): void
    {
        $this->deleteFile($this->brand->get('mobile_app_path'));
        $this->brand->save(['mobile_app_path' => null, 'mobile_app_version' => null, 'mobile_app_notes' => null, 'mobile_app_published_at' => null]);
    }

    private function publish(string $source, string $version, ?string $notes, bool $move): void
    {
        $handle = fopen($source, 'rb');
        $signature = $handle ? fread($handle, 2) : '';
        if ($handle) {
            fclose($handle);
        }
        if ($signature !== 'PK') {
            if ($move) {
                @unlink($source);
            }
            throw ValidationException::withMessages(['file' => 'Berkas ini bukan APK Android.']);
        }
        $target = self::DIRECTORY.'/'.Str::slug($version, '.').'-'.Str::lower(Str::random(6)).'.apk';
        Storage::disk('local')->makeDirectory(self::DIRECTORY);
        $move ? rename($source, Storage::disk('local')->path($target)) : copy($source, Storage::disk('local')->path($target));

        $this->deleteFile($this->brand->get('mobile_app_path'));
        $this->brand->save(['mobile_app_path' => $target, 'mobile_app_version' => $version, 'mobile_app_notes' => $notes, 'mobile_app_published_at' => now()->toIso8601String()]);
    }

    private function partPath(string $upload): string
    {
        if (! preg_match('/^[a-zA-Z0-9-]{8,64}$/', $upload)) {
            throw ValidationException::withMessages(['file' => 'Unggahan tidak dikenali. Ulangi unggahan.']);
        }

        return self::DIRECTORY.'/uploads/'.$upload.'.part';
    }

    private function deleteFile(?string $path): void
    {
        if ($path && str_starts_with($path, self::DIRECTORY.'/')) {
            Storage::disk('local')->delete($path);
        }
    }
}
