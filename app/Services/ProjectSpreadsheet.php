<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Reads the first sheet of an Excel or CSV file sent by an ISP into rows keyed by column meaning, so order,
 * customer, and reconciliation imports accept the ISP's own headings.
 */
class ProjectSpreadsheet
{
    public const MAX_ROWS = 5000;

    /**
     * @param  array<string, list<string>>  $columns  key => accepted headings (lower case)
     * @param  list<string>  $required  keys that must have a column
     * @return list<array<string, string>>
     */
    public function rows(UploadedFile $file, array $columns, array $required, string $field = 'file'): array
    {
        try {
            $sheet = IOFactory::load($file->getRealPath())->getSheet(0)->toArray(null, true, false, false);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'File tidak bisa dibaca. Gunakan Excel (.xlsx, .xls) atau CSV.']);
        }
        $header = array_map(fn ($value) => Str::of((string) $value)->lower()->replace(['_', '.'], ' ')->squish()->toString(), array_shift($sheet) ?? []);
        $indexes = [];
        foreach ($columns as $key => $labels) {
            $index = false;
            foreach ($labels as $label) {
                $index = array_search($label, $header, true);
                if ($index !== false) {
                    break;
                }
            }
            if ($index === false && in_array($key, $required, true)) {
                throw ValidationException::withMessages([$field => 'Kolom "'.$labels[0].'" tidak ada di baris judul file.']);
            }
            $indexes[$key] = $index;
        }
        if (count($sheet) > self::MAX_ROWS) {
            throw ValidationException::withMessages([$field => 'File paling banyak '.self::MAX_ROWS.' baris.']);
        }

        $rows = [];
        foreach ($sheet as $line) {
            $row = [];
            foreach ($indexes as $key => $index) {
                $value = $index === false ? '' : ($line[$index] ?? '');
                $row[$key] = Str::squish(is_float($value) && floor($value) === $value ? (string) (int) $value : (string) $value);
            }
            if (array_filter($row, fn (string $value) => $value !== '') !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
