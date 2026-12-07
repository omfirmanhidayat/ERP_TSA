<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Removes check-in and check-out selfies older than the number of days chosen in the superuser portal. The attendance
 * record itself (times, place, status) stays; only the photo file and its path go.
 */
class AttendancePhotoCleaner
{
    /** Choices offered in the portal: photos older than this many days are removed. */
    public const CHOICES = [30 => '30 hari', 60 => '60 hari', 90 => '90 hari', 180 => '6 bulan', 365 => '1 tahun'];

    public function __construct(private Branding $brand) {}

    /** The chosen number of days, or null when photos are kept for good. */
    public function days(): ?int
    {
        $days = (int) $this->brand->get('attendance_photo_days');

        return array_key_exists($days, self::CHOICES) ? $days : null;
    }

    /** @return array{records: int, photos: int, bytes: int} what a clean-up with this many days would remove */
    public function preview(int $days): array
    {
        $photos = 0;
        $bytes = 0;
        $records = 0;
        $disk = Storage::disk('local');
        $this->older($days)->select(['id', 'check_in_photo_path', 'check_out_photo_path'])->chunkById(500, function ($chunk) use (&$photos, &$bytes, &$records, $disk): void {
            foreach ($chunk as $record) {
                $records++;
                foreach ([$record->check_in_photo_path, $record->check_out_photo_path] as $path) {
                    if ($path) {
                        $photos++;
                        $bytes += $disk->exists($path) ? $disk->size($path) : 0;
                    }
                }
            }
        });

        return ['records' => $records, 'photos' => $photos, 'bytes' => $bytes];
    }

    /** @return array{records: int, photos: int, bytes: int} what was removed */
    public function prune(int $days): array
    {
        $result = ['records' => 0, 'photos' => 0, 'bytes' => 0];
        $disk = Storage::disk('local');
        $this->older($days)->chunkById(200, function ($chunk) use (&$result, $disk): void {
            foreach ($chunk as $record) {
                foreach (['check_in_photo_path', 'check_out_photo_path'] as $column) {
                    $path = $record->{$column};
                    if ($path) {
                        $result['photos']++;
                        if ($disk->exists($path)) {
                            $result['bytes'] += $disk->size($path);
                            $disk->delete($path);
                        }
                    }
                }
                $record->forceFill(['check_in_photo_path' => null, 'check_out_photo_path' => null])->saveQuietly();
                $result['records']++;
            }
        });
        $this->brand->save(['attendance_photo_last_run' => json_encode(['at' => now()->toIso8601String(), 'days' => $days, ...$result])]);

        return $result;
    }

    /** @return array{at: string, days: int, records: int, photos: int, bytes: int}|null */
    public function lastRun(): ?array
    {
        $run = json_decode((string) $this->brand->get('attendance_photo_last_run'), true);

        return is_array($run) && isset($run['at']) ? $run : null;
    }

    /** @return Builder<AttendanceRecord> */
    private function older(int $days): Builder
    {
        return AttendanceRecord::query()
            ->where('work_date', '<', today()->subDays($days)->toDateString())
            ->where(fn (Builder $query) => $query->whereNotNull('check_in_photo_path')->orWhereNotNull('check_out_photo_path'));
    }
}
