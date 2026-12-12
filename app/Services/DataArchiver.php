<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Moves old records out of the database into a ZIP the superuser can download: one CSV per kind of data, plus the
 * attendance selfies, then deletes exactly the rows that went into the file. Only data that nothing else is built on
 * is offered; journals, stock movements, asset transactions and payroll stay, because balances are computed from them.
 */
class DataArchiver
{
    public const DIRECTORY = 'data-archives';

    public const NAME_PATTERN = 'arsip-[0-9]{8}-[0-9]{6}-[0-9]{1,3}bln\.zip';

    /** Quick choices in the portal; any other number of months up to [MAX_MONTHS] can be typed. */
    public const PERIODS = [1 => '1 bulan', 3 => '3 bulan', 6 => '6 bulan', 12 => '1 tahun'];

    public const MAX_MONTHS = 120;

    /** @var array<string, array{label: string, table: string, date: string, detail: string}> */
    public const DATASETS = [
        'attendance' => ['label' => 'Absensi', 'table' => 'attendance_records', 'date' => 'work_date', 'detail' => 'Catatan absen masuk dan pulang beserta foto selfie-nya.'],
        'activity' => ['label' => 'Log aktivitas', 'table' => 'activity_logs', 'date' => 'created_at', 'detail' => 'Riwayat siapa melakukan apa di web dan aplikasi Android.'],
        'notifications' => ['label' => 'Notifikasi', 'table' => 'notifications', 'date' => 'created_at', 'detail' => 'Isi lonceng notifikasi di web dan aplikasi Android.'],
    ];

    private const PHOTO_COLUMNS = ['check_in_photo_path', 'check_out_photo_path'];

    /** Records dated before this day are older than [months] months. */
    public function cutoff(int $months): CarbonImmutable
    {
        return CarbonImmutable::today()->subMonths($months);
    }

    /** @return array<string, int> how many rows of each kind are older than [months] months */
    public function preview(int $months): array
    {
        $cutoff = $this->cutoff($months);

        return array_map(fn (array $set): int => $this->older($set, $cutoff)->count(), self::DATASETS);
    }

    /**
     * Write the chosen kinds of data older than [months] months into a new ZIP, then delete those rows and photos.
     *
     * @param  list<string>  $datasets  keys of [DATASETS]
     * @return array{file: string, rows: array<string, int>, photos: int, bytes: int}|null null when there was nothing to archive
     */
    public function archive(int $months, array $datasets): ?array
    {
        $cutoff = $this->cutoff($months);
        $chosen = array_intersect_key(self::DATASETS, array_flip($datasets));
        if (array_sum(array_map(fn (array $set): int => $this->older($set, $cutoff)->count(), $chosen)) === 0) {
            return null;
        }

        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIRECTORY);
        $name = 'arsip-'.now()->format('Ymd-His').'-'.$months.'bln.zip';
        $path = $disk->path(self::DIRECTORY.'/'.$name);
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('File arsip tidak bisa dibuat.');
        }

        $rows = [];
        $ids = [];
        $photos = [];
        $temporary = [];
        foreach ($chosen as $key => $set) {
            $csv = tempnam(sys_get_temp_dir(), 'arsip');
            $temporary[] = $csv;
            $handle = fopen($csv, 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            $header = null;
            $ids[$key] = [];
            $this->older($set, $cutoff)->chunkById(500, function ($chunk) use (&$header, &$ids, &$photos, $handle, $key, $disk): void {
                foreach ($chunk as $row) {
                    $values = (array) $row;
                    if ($header === null) {
                        $header = array_keys($values);
                        fputcsv($handle, $header);
                    }
                    fputcsv($handle, array_values($values));
                    $ids[$key][] = $values['id'];
                    if ($key === 'attendance') {
                        foreach (self::PHOTO_COLUMNS as $column) {
                            if ($values[$column] && $disk->exists($values[$column])) {
                                $photos[] = $values[$column];
                            }
                        }
                    }
                }
            });
            fclose($handle);
            $rows[$key] = count($ids[$key]);
            if ($rows[$key] > 0) {
                $zip->addFile($csv, $key.'.csv');
            }
        }
        foreach ($photos as $photo) {
            $zip->addFile($disk->path($photo), 'foto-absen/'.$photo);
        }
        $zip->addFromString('BACA-SAYA.txt', $this->readme($months, $cutoff, $chosen, $rows, count($photos)));
        $written = $zip->close();
        array_map('unlink', $temporary);
        if (! $written) {
            @unlink($path);
            throw new RuntimeException('File arsip gagal ditulis. Tidak ada data yang dihapus.');
        }

        DB::transaction(function () use ($chosen, $ids): void {
            foreach ($chosen as $key => $set) {
                foreach (array_chunk($ids[$key], 500) as $part) {
                    DB::table($set['table'])->whereIn('id', $part)->delete();
                }
            }
        });
        $bytes = 0;
        foreach ($photos as $photo) {
            $bytes += $disk->size($photo);
            $disk->delete($photo);
        }

        return ['file' => $name, 'rows' => $rows, 'photos' => count($photos), 'bytes' => $bytes];
    }

    /** @return list<array{name: string, bytes: int, at: CarbonImmutable, months: int}> newest first */
    public function archives(): array
    {
        $disk = Storage::disk('local');
        $files = array_filter($disk->files(self::DIRECTORY), fn (string $file): bool => (bool) preg_match('/^'.self::NAME_PATTERN.'$/D', basename($file)));
        $list = array_map(function (string $file) use ($disk): array {
            preg_match('/-(\d+)bln\.zip$/', $file, $match);

            return [
                'name' => basename($file),
                'bytes' => $disk->size($file),
                'at' => CarbonImmutable::createFromTimestamp($disk->lastModified($file))->setTimezone(config('app.timezone')),
                'months' => (int) $match[1],
            ];
        }, array_values($files));
        usort($list, fn (array $a, array $b): int => strcmp($b['name'], $a['name']));

        return $list;
    }

    /** Full path of an archive, or null when no such file exists. */
    public function path(string $name): ?string
    {
        $file = self::DIRECTORY.'/'.$name;

        return preg_match('/^'.self::NAME_PATTERN.'$/D', $name) && Storage::disk('local')->exists($file) ? Storage::disk('local')->path($file) : null;
    }

    public function delete(string $name): bool
    {
        return $this->path($name) !== null && Storage::disk('local')->delete(self::DIRECTORY.'/'.$name);
    }

    /** @param array{label: string, table: string, date: string, detail: string} $set */
    private function older(array $set, CarbonImmutable $cutoff): Builder
    {
        return DB::table($set['table'])->where($set['date'], '<', $set['date'] === 'work_date' ? $cutoff->toDateString() : $cutoff);
    }

    /**
     * @param  array<string, array{label: string, table: string, date: string, detail: string}>  $chosen
     * @param  array<string, int>  $rows
     */
    private function readme(int $months, CarbonImmutable $cutoff, array $chosen, array $rows, int $photos): string
    {
        $lines = [
            'Arsip data '.config('app.name'),
            'Dibuat: '.now()->translatedFormat('j F Y H.i'),
            'Isi: data sebelum '.$cutoff->translatedFormat('j F Y').' (lebih dari '.$months.' bulan).',
            '',
        ];
        foreach ($chosen as $key => $set) {
            $lines[] = '- '.$key.'.csv: '.$set['label'].', '.($rows[$key] ?? 0).' baris (tabel '.$set['table'].')';
        }
        if ($photos > 0) {
            $lines[] = '- foto-absen/: '.$photos.' foto selfie absen';
        }
        $lines[] = '';
        $lines[] = 'Data ini sudah dihapus dari database saat arsip dibuat. File CSV bisa dibuka di Excel.';

        return implode("\r\n", $lines)."\r\n";
    }
}
