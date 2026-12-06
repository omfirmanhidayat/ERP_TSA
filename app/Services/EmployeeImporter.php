<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\Position;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;
use Throwable;

/**
 * Reads the employee list exported from the old HR system ("Daftar Karyawan") and creates or updates
 * one employee per NIP. Positions follow the "Posisi" column, superiors the "Atasan 1" column.
 * Running it again with a newer file updates the same people instead of adding them twice.
 */
class EmployeeImporter
{
    /** "Posisi" in the file => position code in this system. */
    public const POSITIONS = [
        'CHIEF EXECUTIVE OFFICER' => 'CEO', 'CEO' => 'CEO',
        'CHIEF FINANCE OFFICER' => 'CFO', 'CHIEF FINANCIAL OFFICER' => 'CFO', 'CFO' => 'CFO',
        'CHIEF TECHNOLOGY OFFICER' => 'CTO', 'CTO' => 'CTO',
        'CHIEF OPERATION OFFICER' => 'COO', 'CHIEF OPERATING OFFICER' => 'COO', 'COO' => 'COO',
        'PROJECT MANAGER FTTH' => 'PM-FTTH', 'PROJECT MANAGER XL' => 'PM-XL', 'PROJECT MANAGER NRO' => 'PM-NRO', 'SPECIAL PROJECT (NRO)' => 'PM-NRO',
        'ADMIN NRO' => 'ADM-NRO', 'ADMIN PROJECT' => 'ADM-NRO', 'ADMIN FTTH' => 'ADM-FTTH', 'ADMIN FO' => 'ADM-FTTH', 'ADMIN XL' => 'ADM-XL',
        'HR & GA' => 'HRGA', 'HRD' => 'HRGA', 'HRGA' => 'HRGA', 'ADMIN WAREHOUSE' => 'ADM-WH',
        'TEKNISI FTTH' => 'TEK-FTTH', 'TEKNISI FO' => 'TEK-FTTH', 'TEKNISI XL' => 'TEK-XL', 'OFFICE BOY' => 'OB',
    ];

    /** "Jabatan" (level) in the file => rank, for a position this system does not have yet. */
    private const LEVELS = ['CHIEF OFFICER' => 2, 'DIREKTUR' => 2, 'PROJECT MANAGER' => 3, 'MANAGER' => 3, 'SUPERVISOR' => 4, 'ADMIN' => 5, 'STAFF' => 6];

    /** Unit for a row whose "Unit" column is empty, by its "Jabatan" (level). */
    private const UNIT_BY_LEVEL = ['CHIEF OFFICER' => 'DIREKSI', 'PROJECT MANAGER' => 'MANAGEMENT', 'MANAGER' => 'MANAGEMENT'];

    private const COLUMNS = [
        'number' => 'nip', 'name' => 'nama lengkap', 'unit' => 'unit', 'level' => 'jabatan', 'position' => 'posisi', 'manager' => 'atasan 1',
        'email' => 'email', 'phone' => 'no. telepon', 'gender' => 'jenis kelamin', 'birth' => 'tanggal lahir', 'join' => 'join date', 'end' => 'end date',
        'address' => 'alamat', 'work_status' => 'status kerja', 'status' => 'status', 'account_name' => 'atas nama rekening', 'bank' => 'bank',
        'account' => 'no rekening', 'nik' => 'nomor induk kependudukan',
    ];

    /** @var list<string> */
    private array $notes = [];

    /**
     * @return array{created: int, updated: int, positions: list<string>, units: list<string>, notes: list<string>}
     */
    public function import(string $path): array
    {
        $rows = $this->rows($path);
        $this->notes = [];
        $result = ['created' => 0, 'updated' => 0, 'positions' => [], 'units' => [], 'notes' => []];

        DB::transaction(function () use ($rows, &$result) {
            $byName = [];
            foreach ($rows as $row) {
                $byName[Str::lower($row['name'])] = $row;
            }
            $saved = [];
            foreach ($this->ordered($rows, $byName) as $row) {
                $unit = $this->unit($row, $result['units']);
                $position = $this->position($row, $byName, $saved, $result['positions']);
                $employee = Employee::withTrashed()->firstOrNew(['employee_number' => $row['number']]);
                $result[$employee->exists ? 'updated' : 'created']++;
                $employee->fill($this->attributes($row, $employee) + [
                    'organizational_unit_id' => $unit->id, 'position_id' => $position->id, 'job_title' => $position->name,
                ]);
                $employee->deleted_at = null;
                $employee->save();
                $saved[Str::lower($row['name'])] = $employee;
            }
            foreach ($rows as $row) {
                $manager = $saved[Str::lower($row['manager'])] ?? null;
                if ($row['manager'] !== '' && $manager === null) {
                    $this->notes[] = "{$row['number']}: atasan \"{$row['manager']}\" tidak ada di file, atasan dikosongkan.";
                }
                $saved[Str::lower($row['name'])]->update(['manager_id' => $manager?->id]);
            }
        });
        $result['notes'] = $this->notes;

        return $result;
    }

    /**
     * Every filled row of the first sheet, keyed by column meaning.
     *
     * @return list<array<string, string>>
     */
    private function rows(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("File {$path} tidak ditemukan.");
        }
        $sheet = IOFactory::load($path)->getSheet(0)->toArray(null, true, true, false);
        $header = array_map(fn ($value) => Str::of((string) $value)->lower()->squish()->toString(), array_shift($sheet) ?? []);
        $indexes = [];
        foreach (self::COLUMNS as $key => $label) {
            $index = array_search(Str::squish($label), $header, true);
            if ($index === false && in_array($key, ['number', 'name', 'position'], true)) {
                throw new RuntimeException("Kolom \"{$label}\" tidak ada di file.");
            }
            $indexes[$key] = $index;
        }

        $rows = [];
        foreach ($sheet as $line) {
            $row = [];
            foreach ($indexes as $key => $index) {
                $value = $index === false ? '' : $line[$index] ?? '';
                $row[$key] = is_float($value) || is_int($value) ? $value : Str::squish((string) $value);
            }
            $row['manager'] = $row['manager'] === '-' ? '' : $row['manager'];
            if ($row['number'] !== '' && $row['name'] !== '') {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Superiors first, so a new position can take its parent from the superior's position.
     *
     * @param  list<array<string, string>>  $rows
     * @param  array<string, array<string, string>>  $byName
     * @return list<array<string, string>>
     */
    private function ordered(array $rows, array $byName): array
    {
        $depth = function (array $row) use ($byName): int {
            $seen = [];
            for ($level = 0; $row['manager'] !== '' && isset($byName[Str::lower($row['manager'])]) && ! isset($seen[$row['number']]); $level++) {
                $seen[$row['number']] = true;
                $row = $byName[Str::lower($row['manager'])];
            }

            return $level;
        };
        usort($rows, fn (array $a, array $b) => $depth($a) <=> $depth($b));

        return $rows;
    }

    /** @param list<string> $created */
    private function unit(array $row, array &$created): OrganizationalUnit
    {
        $name = Str::upper($row['unit']) ?: (self::UNIT_BY_LEVEL[Str::upper($row['level'])] ?? 'CREW');
        $code = Str::upper(Str::substr(Str::slug($name, ''), 0, 20));
        $unit = OrganizationalUnit::where('code', $code)->orWhere('name', Str::title($name))->first();
        if (! $unit) {
            $unit = OrganizationalUnit::create(['code' => $code, 'name' => Str::title($name), 'unit_type' => 'department', 'is_active' => true]);
            $created[] = $unit->name;
        }

        return $unit;
    }

    /**
     * @param  array<string, array<string, string>>  $byName
     * @param  array<string, Employee>  $saved
     * @param  list<string>  $created
     */
    private function position(array $row, array $byName, array $saved, array &$created): Position
    {
        $label = Str::upper($row['position']);
        $code = self::POSITIONS[$label] ?? null;
        $position = $code ? Position::where('code', $code)->first() : Position::whereRaw('UPPER(name) = ?', [$label])->first();
        if ($position) {
            return $position;
        }

        $name = Str::title(Str::lower($row['position'] ?: $row['level'] ?: 'Staf'));
        $parent = $saved[Str::lower($row['manager'])]->position_id ?? null;
        $position = Position::create([
            'code' => Str::upper(Str::substr(Str::slug($name), 0, 24)), 'name' => $name, 'rank' => self::LEVELS[Str::upper($row['level'])] ?? 6,
            'sort_order' => 0, 'parent_id' => $parent, 'is_active' => true,
        ]);
        $created[] = $name;

        return $position;
    }

    /** @return array<string, mixed> */
    private function attributes(array $row, Employee $employee): array
    {
        $join = $this->date($row['join']);
        $end = $this->date($row['end']);
        if ($join === null) {
            $this->notes[] = "{$row['number']}: tanggal bergabung kosong, sementara diisi tanggal impor.";
        }
        $status = match (true) {
            Str::lower($row['work_status']) === 'resigned' => 'resigned',
            Str::lower($row['status']) === 'nonaktif' => 'inactive',
            default => 'active',
        };
        $nik = $this->filled($row['nik']);
        if ($nik !== null && (! preg_match('/^\d{16}$/', $nik) || Employee::withTrashed()->where('identity_number', $nik)->whereKeyNot($employee->id)->exists())) {
            $this->notes[] = "{$row['number']}: NIK tidak 16 angka atau sudah dipakai, tidak diisi.";
            $nik = null;
        }

        return [
            'full_name' => $row['name'],
            'email' => filter_var($row['email'], FILTER_VALIDATE_EMAIL) ?: null,
            'phone' => $this->filled($row['phone']),
            'gender' => ['L' => 'male', 'P' => 'female'][Str::upper($row['gender'])] ?? null,
            'birth_date' => $this->date($row['birth']),
            'join_date' => $join ?? ($employee->join_date ?? CarbonImmutable::today()),
            'end_date' => $end,
            'employment_type' => $end ? 'contract' : 'permanent',
            'employment_status' => $status,
            'address' => $this->filled($row['address']),
            'identity_number' => $nik,
            'bank_name' => $this->filled($row['bank']),
            'bank_account_number' => $this->filled($row['account']),
            'bank_account_name' => $this->filled($row['account_name']),
        ];
    }

    /** Null for empty cells and the zero-only placeholders the old system kept. */
    private function filled(string|int|float $value): ?string
    {
        $value = is_float($value) ? number_format($value, 0, '', '') : trim((string) $value);

        return $value === '' || $value === '-' || preg_match('/^0+$/', $value) ? null : $value;
    }

    private function date(string|int|float $value): ?CarbonImmutable
    {
        if ($value === '' || $value === null) {
            return null;
        }
        try {
            return is_numeric($value)
                ? CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay()
                : CarbonImmutable::parse($value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}
