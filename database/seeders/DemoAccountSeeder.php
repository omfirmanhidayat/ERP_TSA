<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkSite;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * One test employee per role, for trying the system next to real data. They are named "Uji …", numbered UJI-xx,
 * report to the real holders of the positions above them, and use the demo password and domain, so the login
 * page lists them on a developer's machine and `php artisan demo:clear` removes them again.
 */
class DemoAccountSeeder extends Seeder
{
    /**
     * username => [employee number, name, role, position code or null, superior position code or "UJI-xx", unit, field worker].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: ?string, 4: ?string, 5: string, 6: bool}>
     */
    public const ACCOUNTS = [
        'ceo.demo' => ['UJI-01', 'Uji CEO', 'CEO', 'CEO', null, 'DIREKSI', false],
        'cfo.demo' => ['UJI-02', 'Uji CFO', 'CFO', 'CFO', 'CEO', 'DIREKSI', false],
        'cto.demo' => ['UJI-03', 'Uji CTO', 'CTO', 'CTO', 'CEO', 'DIREKSI', false],
        'hr.demo' => ['UJI-04', 'Uji HR Admin', 'HR Admin', 'HRGA', 'CFO', 'MANAGEMENT', false],
        'finance.demo' => ['UJI-05', 'Uji Finance', 'Finance', null, 'CFO', 'MANAGEMENT', false],
        'warehouse.demo' => ['UJI-06', 'Uji Warehouse', 'Warehouse', 'ADM-WH', 'CFO', 'CREW', false],
        'atasan.demo' => ['UJI-07', 'Uji Atasan', 'Atasan', 'SUPERVISOR', 'PM-FTTH', 'CREW', true],
        'karyawan.demo' => ['UJI-08', 'Uji Karyawan', 'Karyawan', 'TEK-FTTH', 'UJI-07', 'CREW', true],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoAccountSeeder hanya untuk lingkungan lokal.');
        }
        $this->call(RoleSeeder::class);

        DB::transaction(function () {
            $password = Hash::make(DemoSeeder::PASSWORD);
            $admin = User::firstOrNew(['username' => 'admin.demo']);
            $admin->fill(['name' => 'Admin Sistem', 'email' => 'admin'.DemoSeeder::DOMAIN, 'password' => $password])->save();
            $admin->syncRoles(['Super Admin']);

            $shift = WorkShift::fallback();
            $office = WorkSite::where('is_active', true)->where('code', 'HI')->value('id') ?? WorkSite::where('is_active', true)->value('id');
            $sites = WorkSite::where('is_active', true)->pluck('id')->all();
            $created = [];
            foreach (self::ACCOUNTS as $username => [$number, $name, $role, $positionCode, $superior, $unitName, $field]) {
                $position = $positionCode ? Position::where('code', $positionCode)->first() : null;
                $user = User::firstOrNew(['username' => $username]);
                if ($user->exists && ! str_ends_with((string) $user->email, DemoSeeder::DOMAIN)) {
                    throw new RuntimeException("Username {$username} sudah dipakai akun asli. Akun uji tidak dibuat.");
                }
                $user->fill(['name' => $name, 'email' => $username.DemoSeeder::DOMAIN, 'password' => $password])->save();
                $user->syncRoles([$role]);

                Employee::where('user_id', $user->id)->where('employee_number', '!=', $number)->update(['user_id' => null]);
                $employee = Employee::withTrashed()->firstOrNew(['employee_number' => $number]);
                $employee->fill([
                    'user_id' => $user->id, 'full_name' => $name, 'email' => $user->email, 'position_id' => $position?->id,
                    'job_title' => $position?->name ?? 'Staf '.$role, 'organizational_unit_id' => $this->unit($unitName)->id,
                    'manager_id' => str_starts_with((string) $superior, 'UJI-') ? $created[$superior]->id ?? null : $this->holder($superior),
                    'work_shift_id' => $shift?->id, 'employment_type' => 'permanent', 'employment_status' => 'active', 'join_date' => '2026-01-05',
                ]);
                $employee->deleted_at = null;
                $employee->save();
                foreach ($field ? $sites : array_filter([$office]) as $siteId) {
                    DB::table('employee_work_sites')->updateOrInsert(
                        ['employee_id' => $employee->id, 'work_site_id' => $siteId, 'effective_from' => '2026-01-05'],
                        ['effective_until' => null, 'created_at' => now(), 'updated_at' => now()],
                    );
                }
                $created[$number] = $employee;
            }
        });
        $this->command?->info('Akun uji siap: '.implode(', ', array_keys(self::ACCOUNTS)).', admin.demo. Pilih akunnya di halaman login.');
    }

    /** The first real, active holder of the position, so test people sit under the actual superior. */
    private function holder(?string $positionCode): ?int
    {
        if ($positionCode === null) {
            return null;
        }

        return Employee::where('employment_status', 'active')->where('employee_number', 'not like', 'UJI-%')
            ->whereHas('position', fn ($query) => $query->where('code', $positionCode))->orderBy('id')->value('id');
    }

    private function unit(string $name): OrganizationalUnit
    {
        return OrganizationalUnit::firstOrCreate(['code' => $name], ['name' => ucfirst(strtolower($name)), 'unit_type' => 'department', 'is_active' => true]);
    }
}
