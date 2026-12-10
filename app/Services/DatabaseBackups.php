<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class DatabaseBackups
{
    public const FREQUENCIES = ['off' => 'Nonaktif', 'daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'];

    public const WEEKDAYS = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    public const DIRECTORY = 'database-backups';

    public const NAME_PATTERN = 'erp-\d{8}-\d{6}-[a-f0-9]{12}\.(?:sql|sqlite)';

    private const LOCK = 'erp-database-backup';

    public function __construct(private readonly Branding $brand) {}

    public function options(): array
    {
        return [
            'frequency' => $this->brand->get('backup_frequency') ?? 'off',
            'time' => $this->brand->get('backup_time') ?? '02:00',
            'weekday' => (int) ($this->brand->get('backup_weekday') ?? 1),
            'month_day' => (int) ($this->brand->get('backup_month_day') ?? 1),
        ];
    }

    public function save(array $options): void
    {
        if ($this->options() === $options) {
            return;
        }

        $this->brand->save([
            'backup_frequency' => $options['frequency'],
            'backup_time' => $options['time'],
            'backup_weekday' => (string) $options['weekday'],
            'backup_month_day' => (string) $options['month_day'],
            'backup_configured_at' => $this->now()->toIso8601String(),
        ]);
    }

    public function files(): array
    {
        $disk = Storage::disk('local');
        $files = [];
        foreach ($disk->files(self::DIRECTORY) as $path) {
            $name = basename($path);
            if (preg_match('/^'.self::NAME_PATTERN.'$/D', $name)) {
                $files[$name] = ['size' => $disk->size($path), 'date' => CarbonImmutable::createFromTimestamp($disk->lastModified($path), config('database-backup.timezone'))];
            }
        }
        krsort($files);

        return $files;
    }

    public function scheduledSlot(?CarbonImmutable $at = null): ?CarbonImmutable
    {
        $at = $at?->setTimezone(config('database-backup.timezone')) ?? $this->now();
        $options = $this->options();
        [$hour, $minute] = explode(':', $options['time']);
        $slot = match ($options['frequency']) {
            'daily' => $at->startOfDay(),
            'weekly' => $at->startOfWeek(CarbonInterface::MONDAY)->addDays($options['weekday'] - 1),
            'monthly' => $at->startOfMonth()->addDays($options['month_day'] - 1),
            default => null,
        };
        if (! $slot) {
            return null;
        }
        $slot = $slot->setTime((int) $hour, (int) $minute);
        if ($slot->greaterThan($at)) {
            $slot = match ($options['frequency']) {
                'daily' => $slot->subDay(),
                'weekly' => $slot->subWeek(),
                'monthly' => $slot->subMonthNoOverflow(),
            };
        }

        $configured = $this->brand->get('backup_configured_at');
        $last = $this->brand->get('backup_last_slot');
        if (($configured && $slot->lessThan(CarbonImmutable::parse($configured)->startOfMinute()))
            || ($last && $slot->lessThanOrEqualTo(CarbonImmutable::parse($last)))) {
            return null;
        }

        return $slot;
    }

    public function automate(): ?string
    {
        Cache::put('erp-backup-scheduler-heartbeat', $this->now()->toIso8601String(), now()->addMinutes(3));

        return Cache::lock(self::LOCK, 600)->get(function () {
            if (! $slot = $this->scheduledSlot()) {
                return null;
            }

            $file = $this->createFile(DB::connection());
            $this->brand->save(['backup_last_slot' => $slot->toIso8601String()]);

            return $file;
        }) ?: null;
    }

    public function create(): string
    {
        return Cache::lock(self::LOCK, 600)->get(fn () => $this->createFile(DB::connection()))
            ?: throw new RuntimeException('Backup lain sedang berjalan.');
    }

    private function createFile(Connection $connection): string
    {
        $driver = $connection->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException('Driver database ini belum didukung untuk backup.');
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIRECTORY);
        $suffix = bin2hex(random_bytes(6));
        $name = 'erp-'.$this->now()->format('Ymd-His').'-'.$suffix.($driver === 'sqlite' ? '.sqlite' : '.sql');
        $partial = self::DIRECTORY.'/.'.$suffix.'.part';
        $absolute = $disk->path($partial);
        try {
            if ($driver === 'sqlite') {
                $connection->statement('VACUUM INTO ?', [$absolute]);
            } else {
                $this->dumpMysql($connection, $absolute, $suffix);
            }

            if (! $disk->exists($partial) || $disk->size($partial) === 0 || ! $disk->move($partial, self::DIRECTORY.'/'.$name)) {
                throw new RuntimeException('Berkas backup gagal disimpan.');
            }
        } catch (QueryException) {
            throw new RuntimeException('Database gagal membuat salinan backup.');
        } finally {
            $disk->delete($partial);
        }

        return $name;
    }

    private function dumpMysql(Connection $connection, string $output, string $suffix): void
    {
        $disk = Storage::disk('local');
        $credentials = self::DIRECTORY.'/.'.$suffix.'.cnf';
        $config = $connection->getConfig();
        $settings = [
            'user' => $config['username'] ?? '', 'password' => $config['password'] ?? '',
            'host' => $config['host'] ?? '127.0.0.1', 'port' => $config['port'] ?? 3306,
        ];
        if (! empty($config['unix_socket'])) {
            $settings['socket'] = $config['unix_socket'];
        }

        $options = "[client]\n";
        foreach ($settings as $key => $value) {
            $quoted = strtr((string) $value, ['\\' => '\\\\', '"' => '\\"', "\n" => '\n', "\r" => '\r', "\t" => '\t']);
            $options .= $key.'="'.$quoted."\"\n";
        }
        try {
            if (! $disk->put($credentials, $options, 'private')) {
                throw new RuntimeException('Berkas konfigurasi backup tidak dapat dibuat.');
            }

            $binary = $this->dumpBinary($connection->getDriverName());
            $arguments = [$binary, '--defaults-file='.$disk->path($credentials), '--single-transaction', '--quick',
                '--skip-lock-tables', '--no-tablespaces', '--hex-blob', '--default-character-set=utf8mb4', '--result-file='.$output];
            if ($connection->getDriverName() === 'mysql') {
                $arguments[] = '--set-gtid-purged=OFF';
            }
            $arguments[] = '--';
            $arguments[] = $connection->getDatabaseName();
            $process = new Process($arguments, env: $this->processEnvironment(), timeout: 300);
            try {
                $result = $process->run();
            } catch (\Symfony\Component\Process\Exception\RuntimeException $exception) {
                Log::warning('Proses backup MySQL gagal dijalankan.', [
                    'driver' => $connection->getDriverName(),
                    'message' => $exception->getMessage(),
                ]);

                throw new RuntimeException('Proses backup MySQL gagal dijalankan.');
            }
            if ($result !== 0) {
                Log::warning('MySQL database backup gagal.', [
                    'driver' => $connection->getDriverName(),
                    'exit_code' => $result,
                    'error' => trim($process->getErrorOutput()),
                ]);

                throw new RuntimeException('MySQL gagal membuat backup. Periksa akses database dan utilitas dump.');
            }
        } finally {
            $disk->delete($credentials);
        }
    }

    private function dumpBinary(string $driver): string
    {
        $program = $driver === 'mariadb' ? 'mariadb-dump' : 'mysqldump';
        $binary = config('database-backup.binary') ?: (new ExecutableFinder)->find($program);
        if (! $binary && PHP_OS_FAMILY === 'Windows') {
            $folder = (getenv('SystemDrive') ?: 'C:').'/laragon/bin/mysql';
            $matches = glob($folder.'/*/bin/'.$program.'.exe') ?: [];
            natsort($matches);
            $binary = end($matches);
        }

        return $binary ?: throw new RuntimeException('Utilitas '.$program.' belum ditemukan di server.');
    }

    /** @return array<string, string> */
    private function processEnvironment(): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [];
        }

        // Preserve core Windows environment variables because non-CLI SAPIs and php artisan serve can strip them from $_SERVER.
        $env = [];
        foreach (['SystemRoot', 'SystemDrive', 'WINDIR', 'PATH', 'PATHEXT', 'ComSpec', 'TEMP', 'TMP'] as $name) {
            $value = getenv($name);
            if (is_string($value) && $value !== '') {
                $env[$name] = $value;
            }
        }
        $env['SystemRoot'] ??= (getenv('SystemDrive') ?: 'C:').'\\Windows';

        return $env;
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('database-backup.timezone'));
    }
}
