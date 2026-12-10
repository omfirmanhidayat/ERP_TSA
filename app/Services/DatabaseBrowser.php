<?php

namespace App\Services;

use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Lets the Super Admin look through every table and remove what is no longer needed: single rows, a whole
 * table, or old records through a ready-made cleanup. Tables that keep sign-in and access working are only shown.
 */
class DatabaseBrowser
{
    /** Shown only: removing rows here would break signing in, access, or the app's own structure. */
    public const LOCKED = ['migrations', 'settings', 'roles', 'permissions', 'role_has_permissions', 'model_has_roles', 'model_has_permissions'];

    /** Rows can be removed one by one, but the table is never emptied in one go. */
    public const NEVER_EMPTY = ['users', 'employees', 'organizational_units', 'positions', 'work_shifts', 'payroll_rules', 'payroll_components', 'leave_types', 'permit_types', 'cash_advance_settings', 'approval_workflows', 'approval_workflow_steps'];

    /** Column values never shown or searched. */
    private const SECRET = '/pass|token|secret|remember|payload/i';

    /**
     * What each table holds, in the words of the app, grouped as the menus are.
     *
     * @var array<string, array<string, string>>
     */
    public const GROUPS = [
        'Karyawan & organisasi' => [
            'employees' => 'Karyawan', 'organizational_units' => 'Unit organisasi', 'positions' => 'Jabatan',
            'employee_work_sites' => 'Penempatan lokasi kerja', 'work_sites' => 'Lokasi kerja', 'work_shifts' => 'Jam kerja', 'holidays' => 'Hari libur',
        ],
        'Kehadiran' => ['attendance_records' => 'Catatan absensi', 'attendance_corrections' => 'Koreksi absensi'],
        'Pengajuan & persetujuan' => [
            'leave_requests' => 'Pengajuan cuti', 'leave_types' => 'Jenis cuti', 'permit_requests' => 'Pengajuan izin', 'permit_types' => 'Jenis izin',
            'overtime_records' => 'Lembur', 'cash_advance_requests' => 'Kasbon', 'cash_advance_repayments' => 'Cicilan kasbon', 'cash_advance_settings' => 'Aturan kasbon',
            'approval_requests' => 'Pengajuan yang disetujui', 'approval_request_steps' => 'Tahap persetujuan', 'approval_actions' => 'Keputusan persetujuan',
            'approval_workflows' => 'Alur persetujuan', 'approval_workflow_steps' => 'Tahap alur persetujuan',
        ],
        'Penggajian' => [
            'payroll_periods' => 'Periode gaji', 'payroll_items' => 'Gaji per karyawan', 'payroll_item_lines' => 'Rincian slip gaji',
            'payroll_components' => 'Komponen gaji', 'employee_payroll_components' => 'Komponen gaji karyawan', 'payroll_rules' => 'Aturan BPJS & PPh 21', 'tax_opening_balances' => 'Saldo awal pajak',
        ],
        'Aset' => [
            'assets' => 'Aset', 'asset_items' => 'Item aset', 'asset_categories' => 'Kategori item', 'asset_branches' => 'Aset cabang',
            'asset_transactions' => 'Transaksi aset', 'asset_transaction_lines' => 'Rincian transaksi aset', 'asset_requests' => 'Permintaan aset',
        ],
        'Chat & notifikasi' => [
            'chat_conversations' => 'Percakapan', 'chat_messages' => 'Pesan chat', 'chat_participants' => 'Peserta chat', 'chat_broadcast_recipients' => 'Penerima siaran',
            'notifications' => 'Notifikasi',
        ],
        'Akun & akses' => [
            'users' => 'Akun login', 'roles' => 'Role', 'permissions' => 'Hak akses', 'role_has_permissions' => 'Akses per role', 'model_has_roles' => 'Role per akun',
            'model_has_permissions' => 'Akses khusus per akun', 'employee_api_tokens' => 'Sesi aplikasi Android', 'password_reset_tokens' => 'Token atur ulang password', 'sessions' => 'Sesi web',
        ],
        'Sistem' => [
            'activity_logs' => 'Log aktivitas', 'settings' => 'Pengaturan portal', 'cache' => 'Cache', 'cache_locks' => 'Kunci cache', 'jobs' => 'Antrean tugas',
            'job_batches' => 'Kelompok tugas', 'failed_jobs' => 'Tugas gagal', 'migrations' => 'Riwayat struktur database',
        ],
    ];

    /**
     * Ready-made cleanups: what they remove, from which table, and the rows they would remove now.
     *
     * @return array<string, array{title: string, detail: string, table: string, rows: int}>
     */
    public function cleanups(): array
    {
        $cleanups = [
            'activity' => ['Log aktivitas lebih dari 90 hari', 'Catatan siapa melakukan apa yang sudah lewat 3 bulan.', 'activity_logs'],
            'notifications' => ['Notifikasi yang sudah dibaca', 'Notifikasi yang sudah dibuka dan lebih dari 30 hari.', 'notifications'],
            'sessions' => ['Sesi web kedaluwarsa', 'Sesi masuk di browser yang sudah tidak aktif.', 'sessions'],
            'tokens' => ['Sesi aplikasi Android lama', 'Sesi aplikasi yang sudah berakhir atau tidak dipakai lebih dari 90 hari.', 'employee_api_tokens'],
            'cache' => ['Cache kedaluwarsa', 'Data sementara yang masa berlakunya sudah habis.', 'cache'],
            'failed_jobs' => ['Tugas latar yang gagal', 'Catatan tugas latar belakang yang gagal dijalankan.', 'failed_jobs'],
            'accounting_examples' => ['Data contoh Accounting', 'Jurnal, dokumen, dan anggaran dengan penanda contoh.', 'accounting_journals'],
        ];
        $result = [];
        foreach ($cleanups as $key => [$title, $detail, $table]) {
            if (Schema::hasTable($table)) {
                $result[$key] = ['title' => $title, 'detail' => $detail, 'table' => $table, 'rows' => $key === 'accounting_examples'
                    ? DB::table($table)->where('is_simulation', true)->count()
                    : ($this->cleanupQuery($key)?->count() ?? 0)];
            }
        }

        return $result;
    }

    /** Run one ready-made cleanup and return the rows removed. */
    public function runCleanup(string $key): int
    {
        if ($key === 'accounting_examples') {
            return AccountingSimulation::clear();
        }

        $query = $this->cleanupQuery($key);
        abort_if($query === null, 404);

        return $query->delete();
    }

    /** @return Collection<int, object{name: string, label: string, group: string, known: bool, rows: int, size: int|null, locked: bool, emptyable: bool}> */
    public function tables(): Collection
    {
        $labels = array_merge(...array_values(array_map(fn (array $tables, string $group) => array_map(fn (string $label) => [$label, $group], $tables), self::GROUPS, array_keys(self::GROUPS))));

        return collect(Schema::getTables())->map(fn (array $table) => (object) [
            'name' => $table['name'],
            'label' => $labels[$table['name']][0] ?? Str::headline($table['name']),
            'group' => $labels[$table['name']][1] ?? $this->guessGroup($table['name'], $labels),
            'known' => isset($labels[$table['name']]),
            'rows' => DB::table($table['name'])->count(),
            'size' => $table['size'] ?? null,
            'locked' => $this->isLocked($table['name']),
            'emptyable' => $this->canEmpty($table['name']),
        ])->sortBy(fn (object $table) => [array_search($table->group, [...array_keys(self::GROUPS), 'Lainnya'], true), $table->label])->values();
    }

    /**
     * Every table with its columns and keys, and the foreign keys between them, for the diagram.
     *
     * @return array{tables: list<array{name: string, label: string, group: string, rows: int, known: bool, columns: list<array{name: string, type: string, pk: bool, fk: bool, nullable: bool}>}>, relations: list<array{from: string, fromColumn: string, to: string, toColumn: string}>}
     */
    public function diagram(): array
    {
        $tables = [];
        $relations = [];
        foreach ($this->tables() as $table) {
            $primary = collect(Schema::getIndexes($table->name))->firstWhere('primary', true)['columns'] ?? [];
            $foreign = [];
            foreach (Schema::getForeignKeys($table->name) as $key) {
                foreach ($key['columns'] as $index => $column) {
                    $foreign[$column] = true;
                    $relations[] = ['from' => $table->name, 'fromColumn' => $column, 'to' => $key['foreign_table'], 'toColumn' => $key['foreign_columns'][$index] ?? 'id'];
                }
            }
            $tables[] = [
                'name' => $table->name, 'label' => $table->label, 'group' => $table->group, 'rows' => $table->rows, 'known' => $table->known,
                'columns' => array_map(fn (array $column) => [
                    'name' => $column['name'], 'type' => $column['type'], 'pk' => in_array($column['name'], $primary, true),
                    'fk' => isset($foreign[$column['name']]), 'nullable' => (bool) $column['nullable'],
                ], Schema::getColumns($table->name)),
            ];
        }
        $names = array_column($tables, 'name');

        return ['tables' => $tables, 'relations' => array_values(array_filter($relations, fn (array $relation) => in_array($relation['to'], $names, true)))];
    }

    /**
     * A table added later, by a new module or migration, joins the group of the known tables that share the start
     * of its name (asset_photos goes with Aset), or Lainnya when none do. It shows up without editing this list.
     *
     * @param  array<string, array{0: string, 1: string}>  $labels
     */
    private function guessGroup(string $table, array $labels): string
    {
        $prefix = Str::before($table, '_');
        foreach ($labels as $name => [, $group]) {
            if ($prefix !== '' && (Str::before($name, '_') === $prefix || Str::singular($name) === $prefix)) {
                return $group;
            }
        }

        return 'Lainnya';
    }

    public function label(string $table): string
    {
        foreach (self::GROUPS as $tables) {
            if (isset($tables[$table])) {
                return $tables[$table];
            }
        }

        return Str::headline($table);
    }

    public function exists(string $table): bool
    {
        return in_array($table, array_column(Schema::getTables(), 'name'), true);
    }

    public function isLocked(string $table): bool
    {
        return str_starts_with($table, 'accounting_') || in_array($table, self::LOCKED, true) || $this->primaryKey($table) === null;
    }

    public function canEmpty(string $table): bool
    {
        return ! $this->isLocked($table) && ! in_array($table, self::NEVER_EMPTY, true);
    }

    /** @return list<array{name: string, type: string, secret: bool}> */
    public function columns(string $table): array
    {
        return array_map(fn (array $column) => [
            'name' => $column['name'], 'type' => $column['type_name'], 'secret' => (bool) preg_match(self::SECRET, $column['name']),
        ], Schema::getColumns($table));
    }

    /** The single column that identifies a row, or null when there is none and rows cannot be picked out. */
    public function primaryKey(string $table): ?string
    {
        $primary = collect(Schema::getIndexes($table))->firstWhere('primary', true);

        return $primary && count($primary['columns']) === 1 ? $primary['columns'][0] : null;
    }

    /** One page of rows, searched over the text and number columns and sorted by any column. */
    public function rows(string $table, string $search = '', ?string $sort = null, string $direction = 'desc', int $perPage = 25): LengthAwarePaginator
    {
        $columns = $this->columns($table);
        $names = array_column($columns, 'name');
        $sort = in_array($sort, $names, true) ? $sort : ($this->primaryKey($table) ?? $names[0]);
        $searchable = array_column(array_filter($columns, fn (array $column) => ! $column['secret'] && ! in_array($column['type'], ['blob', 'longblob', 'binary', 'varbinary'], true)), 'name');

        return DB::table($table)
            ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($searchable, $search) {
                foreach ($searchable as $column) {
                    $inner->orWhere($column, 'like', '%'.addcslashes($search, '%_\\').'%');
                }
            }))
            ->orderBy($sort, $direction === 'asc' ? 'asc' : 'desc')
            ->paginate($perPage)->withQueryString();
    }

    /**
     * Remove the chosen rows. Rows still used elsewhere stay, and the database's own message is turned into a plain one.
     *
     * @param  list<string|int>  $ids
     */
    public function deleteRows(string $table, array $ids): int
    {
        abort_if($this->isLocked($table), 403, 'Tabel ini hanya bisa dilihat.');

        return $this->guard(fn () => DB::table($table)->whereIn($this->primaryKey($table), $ids)->delete());
    }

    /** Remove every row of the table. */
    public function empty(string $table): int
    {
        abort_unless($this->canEmpty($table), 403, 'Tabel ini tidak boleh dikosongkan.');

        return $this->guard(fn () => DB::table($table)->delete());
    }

    /** Human size, as the database reports it. */
    public static function size(?int $bytes): string
    {
        if ($bytes === null) {
            return '–';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;

        return number_format($bytes / 1024 ** $power, $power > 1 ? 1 : 0, ',', '.').' '.$units[$power];
    }

    /** @param  callable(): int  $delete */
    private function guard(callable $delete): int
    {
        try {
            return DB::transaction($delete);
        } catch (QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'foreign key') || in_array($exception->errorInfo[1] ?? null, [1451, 787, 19], true)) {
                throw new DomainException('Sebagian data masih dipakai data lain, jadi tidak dihapus. Hapus dulu data yang memakainya.', previous: $exception);
            }
            throw $exception;
        }
    }

    private function cleanupQuery(string $key): ?Builder
    {
        return match ($key) {
            'activity' => DB::table('activity_logs')->where('created_at', '<', now()->subDays(90)),
            'notifications' => DB::table('notifications')->whereNotNull('read_at')->where('created_at', '<', now()->subDays(30)),
            'sessions' => DB::table('sessions')->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime'))->getTimestamp()),
            'tokens' => DB::table('employee_api_tokens')->where(fn ($query) => $query->where('expires_at', '<', now())->orWhere('last_used_at', '<', now()->subDays(90))
                ->orWhere(fn ($never) => $never->whereNull('last_used_at')->where('created_at', '<', now()->subDays(90)))),
            'cache' => DB::table('cache')->where('expiration', '<', now()->getTimestamp()),
            'failed_jobs' => DB::table('failed_jobs'),
            default => null,
        };
    }
}
