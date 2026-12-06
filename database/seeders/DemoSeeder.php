<?php

namespace Database\Seeders;

use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\EmployeePayrollComponent;
use App\Models\Holiday;
use App\Models\OrganizationalUnit;
use App\Models\PayrollComponent;
use App\Models\PayrollPeriod;
use App\Models\PayrollRule;
use App\Models\Position;
use App\Models\TaxOpeningBalance;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkSite;
use App\Services\ApprovalFlow;
use App\Services\AttendanceRecorder;
use App\Services\CashAdvancePolicy;
use App\Services\EmployeeRequests;
use App\Services\PayrollCalculator;
use App\Services\PayrollProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fictional people, attendance, requests and salaries for trying the HRIS locally. Safe to
 * run again: it only touches employees whose email ends in the demo domain, and it refreshes
 * their activity so that "today" and last month's payroll are filled in.
 */
class DemoSeeder extends Seeder
{
    public const DOMAIN = '@demo.tsa.test';

    public const PASSWORD = 'LocalDemo!2026';

    /** Employee number => login name of the accounts listed on the login page. */
    private const LOGINS = ['TSA-0002' => 'hr.demo', 'TSA-0004' => 'finance.demo', 'TSA-0008' => 'atasan.demo', 'TSA-0012' => 'karyawan.demo', 'TSA-0022' => 'warehouse.demo'];

    /** Employees left without an account, to show how HR creates one. */
    private const WITHOUT_ACCOUNT = ['TSA-0033', 'TSA-0034'];

    /** number, name, gender, unit, position (by name), manager, type, joined, contract end (days from today), shift, site */
    private const PEOPLE = [
        ['TSA-0001', 'Bambang Suryanto', 'male', 'OPS', 'CEO', null, 'permanent', '2018-03-05', null, 'REG', 'HI'],
        ['TSA-0002', 'Sari Wulandari', 'female', 'HR', 'HR & GA', 'TSA-0001', 'permanent', '2019-07-15', null, 'REG', 'HI'],
        ['TSA-0003', 'Dimas Prasetyo', 'male', 'HR', 'Office Boy', 'TSA-0002', 'contract', '2025-02-03', 59, 'REG', 'HI'],
        ['TSA-0004', 'Lestari Handayani', 'female', 'FIN', 'CFO', 'TSA-0001', 'permanent', '2019-01-07', null, 'REG', 'HI'],
        ['TSA-0005', 'Nanda Kurniawati', 'female', 'OPS', 'Admin XL', 'TSA-0015', 'permanent', '2022-05-09', null, 'REG', 'TGR'],
        ['TSA-0006', 'Yoga Pratama', 'male', 'PRJ', 'Admin NRO', 'TSA-0026', 'contract', '2025-01-13', 18, 'REG', 'CRB'],
        ['TSA-0007', 'Hendra Gunawan', 'male', 'OPS', 'COO', 'TSA-0001', 'permanent', '2018-09-17', null, 'REG', 'HI'],
        ['TSA-0008', 'Rudi Hartono', 'male', 'OPS', 'Project Manager FTTH', 'TSA-0007', 'permanent', '2020-02-10', null, 'REG', 'PKY'],
        ['TSA-0009', 'Agus Setiawan', 'male', 'OPS', 'Teknisi FTTH', 'TSA-0008', 'contract', '2023-06-05', 182, 'REG', 'PKY'],
        ['TSA-0010', 'Fajar Nugroho', 'male', 'OPS', 'Teknisi FTTH', 'TSA-0008', 'contract', '2024-01-15', 41, 'REG', 'PKY'],
        ['TSA-0011', 'Rizky Ramadhan', 'male', 'OPS', 'Teknisi FTTH', 'TSA-0008', 'contract', '2024-08-12', 250, 'SIANG', 'BGR'],
        ['TSA-0012', 'Andi Saputra', 'male', 'OPS', 'Teknisi FTTH', 'TSA-0008', 'contract', '2024-03-04', 89, 'REG', 'PKY'],
        ['TSA-0013', 'Wahyu Hidayat', 'male', 'OPS', 'Teknisi FTTH', 'TSA-0008', 'contract', '2025-05-19', 165, 'REG', 'BGR'],
        ['TSA-0014', 'Ilham Maulana', 'male', 'OPS', 'Teknisi FTTH', 'TSA-0008', 'daily', '2026-07-06', null, 'SIANG', 'BGR'],
        ['TSA-0015', 'Joko Susilo', 'male', 'OPS', 'Project Manager XL', 'TSA-0007', 'permanent', '2019-11-04', null, 'REG', 'TGR'],
        ['TSA-0016', 'Teguh Wibowo', 'male', 'OPS', 'Teknisi XL', 'TSA-0015', 'permanent', '2021-04-12', null, 'REG', 'TGR'],
        ['TSA-0017', 'Deni Firmansyah', 'male', 'OPS', 'Teknisi XL', 'TSA-0015', 'contract', '2023-10-02', 301, 'REG', 'TGR'],
        ['TSA-0018', 'Arif Budiman', 'male', 'OPS', 'Teknisi XL', 'TSA-0015', 'contract', '2024-11-18', 347, 'SIANG', 'TGR'],
        ['TSA-0019', 'Surya Permana', 'male', 'OPS', 'Teknisi XL', 'TSA-0015', 'contract', '2025-03-10', 95, 'SIANG', 'BGR'],
        ['TSA-0020', 'Bayu Anggara', 'male', 'OPS', 'Teknisi XL', 'TSA-0015', 'contract', '2025-12-08', 2, 'REG', 'BGR'],
        ['TSA-0021', 'Maya Puspitasari', 'female', 'OPS', 'Admin FTTH', 'TSA-0008', 'permanent', '2021-08-23', null, 'REG', 'PKY'],
        ['TSA-0022', 'Rina Oktaviani', 'female', 'OPS', 'Admin Warehouse', 'TSA-0007', 'contract', '2024-06-03', 178, 'REG', 'HI'],
        ['TSA-0023', 'Galih Santoso', 'male', 'PRJ', 'CTO', 'TSA-0001', 'permanent', '2020-06-22', null, 'REG', 'HI'],
        ['TSA-0024', 'Putri Amalia', 'female', 'PRJ', 'Admin NRO', 'TSA-0023', 'permanent', '2022-09-19', null, 'REG', 'HI'],
        ['TSA-0025', 'Eko Purnomo', 'male', 'PRJ', 'Teknisi FTTH', 'TSA-0026', 'contract', '2023-03-13', 98, 'REG', 'CRB'],
        ['TSA-0026', 'Slamet Riyadi', 'male', 'PRJ', 'Project Manager NRO', 'TSA-0023', 'permanent', '2020-10-05', null, 'REG', 'CRB'],
        ['TSA-0027', 'Supriyadi', 'male', 'PRJ', 'Teknisi FTTH', 'TSA-0026', 'contract', '2023-08-07', 244, 'REG', 'CRB'],
        ['TSA-0028', 'Asep Kurnia', 'male', 'PRJ', 'Teknisi FTTH', 'TSA-0026', 'daily', '2026-04-13', null, 'REG', 'GRT'],
        ['TSA-0029', 'Dadang Hermawan', 'male', 'PRJ', 'Teknisi FTTH', 'TSA-0026', 'daily', '2026-04-13', null, 'REG', 'GRT'],
        ['TSA-0030', 'Citra Maharani', 'female', 'OPS', 'Admin Warehouse', 'TSA-0007', 'permanent', '2021-02-15', null, 'REG', 'GRT'],
        ['TSA-0031', 'Kevin Wijaya', 'male', 'OPS', 'Teknisi XL', 'TSA-0015', 'contract', '2025-09-01', 270, 'REG', 'TGR'],
        ['TSA-0032', 'Anisa Rahma', 'female', 'OPS', 'Admin XL', 'TSA-0015', 'permanent', '2023-01-09', null, 'REG', 'TGR'],
        ['TSA-0033', 'Naufal Hakim', 'male', 'PRJ', 'Admin NRO', 'TSA-0026', 'intern', '2026-10-05', 120, 'REG', 'CRB'],
        ['TSA-0034', 'Tiara Salsabila', 'female', 'HR', 'HR & GA', 'TSA-0002', 'intern', '2026-11-30', 178, null, null],
        ['TSA-0035', 'Reza Pahlevi', 'male', 'OPS', 'Teknisi FTTH', 'TSA-0008', 'contract', '2024-02-05', -21, 'REG', 'PKY'],
    ];

    /** Work sites: code, name, address, latitude, longitude, radius in metres. Coordinates are rough; HR moves them to the real spot. */
    private const SITES = [
        ['HI', 'Kantor Harapan Indah', 'Harapan Indah, Bekasi', -6.1834000, 106.9787000, 150],
        ['PKY', 'Pekayon', 'Pekayon Jaya, Bekasi Selatan', -6.2563000, 106.9886000, 200],
        ['TGR', 'Tangerang', 'Kota Tangerang', -6.1783000, 106.6319000, 200],
        ['BGR', 'Bogor', 'Kota Bogor', -6.5971000, 106.8060000, 200],
        ['CRB', 'Cirebon', 'Kota Cirebon', -6.7320000, 108.5523000, 200],
        ['GRT', 'Garut', 'Garut Kota', -7.2279000, 107.9087000, 200],
    ];

    /** Earlier demo sites, removed when the seeder runs again. */
    private const OLD_SITES = ['KP', 'BT', 'BB'];

    /** position => basic salary, position allowance, meal and transport per attended day, other monthly allowance. Others get DEFAULT_PAY. */
    private const PAY = [
        'CEO' => [35_000_000, 10_000_000, 0, 3_000_000], 'CFO' => [24_000_000, 7_000_000, 0, 2_500_000],
        'COO' => [24_000_000, 7_000_000, 0, 2_500_000], 'CTO' => [24_000_000, 7_000_000, 0, 2_500_000],
        'Project Manager FTTH' => [13_000_000, 3_500_000, 50_000, 1_000_000], 'Project Manager NRO' => [13_000_000, 3_500_000, 50_000, 1_000_000],
        'Project Manager XL' => [13_000_000, 3_500_000, 50_000, 1_000_000], 'HR & GA' => [9_000_000, 1_500_000, 45_000, 500_000],
        'Admin FTTH' => [6_500_000, 250_000, 40_000, 0], 'Admin NRO' => [6_500_000, 250_000, 40_000, 0],
        'Admin XL' => [6_500_000, 250_000, 40_000, 0], 'Admin Warehouse' => [6_500_000, 250_000, 40_000, 0],
    ];

    private const DEFAULT_PAY = [5_900_000, 0, 40_000, 0];

    private ApprovalFlow $flow;

    public function run(AttendanceRecorder $recorder, EmployeeRequests $desk, ApprovalFlow $flow, PayrollProcessor $payroll, PayrollCalculator $calculator): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('DemoSeeder hanya untuk lingkungan lokal.');
        }
        $this->call([RoleSeeder::class, HrisReferenceSeeder::class]);

        $this->flow = $flow;
        mt_srand(20261205);
        DB::transaction(function () use ($recorder, $desk, $payroll, $calculator) {
            $this->references();
            $employees = $this->employees();
            $this->accounts($employees);
            $this->clearActivity($employees);
            $this->approvalFlows($employees);
            $this->requests($employees, $desk);
            $this->attendance($employees, $recorder);
            $this->corrections($employees, $recorder);
            $this->salaries($employees);
            $this->payrollRules();
            $this->payroll($employees, $payroll, $calculator);
        });
        $this->call(AssetDemoSeeder::class);
        $this->command?->info('Data demo siap: '.count(self::PEOPLE).' karyawan. Kata sandi semua akun demo: '.self::PASSWORD);
    }

    private function references(): void
    {
        OrganizationalUnit::firstOrCreate(['code' => 'CIV'], ['name' => 'Civil Work', 'unit_type' => 'department', 'is_active' => true]);
        WorkShift::firstOrCreate(['code' => 'SIANG'], [
            'name' => 'Teknisi siang', 'start_time' => '13:00', 'end_time' => '21:00',
            'late_tolerance_minutes' => 10, 'work_days' => [1, 2, 3, 4, 5, 6], 'is_active' => true,
        ]);
        WorkSite::whereIn('code', self::OLD_SITES)->where('address', 'Alamat contoh, ganti dengan lokasi sebenarnya')->delete();
        foreach (self::SITES as [$code, $name, $address, $latitude, $longitude, $radius]) {
            WorkSite::firstOrCreate(['code' => $code], [
                'name' => $name, 'address' => $address, 'latitude' => $latitude,
                'longitude' => $longitude, 'geofence_radius_meters' => $radius, 'is_active' => true,
            ]);
        }
        foreach (['2026-12-25' => 'Hari Raya Natal', '2027-01-01' => 'Tahun Baru Masehi'] as $date => $name) {
            if (! Holiday::whereDate('holiday_date', $date)->exists()) {
                Holiday::create(['holiday_date' => $date, 'name' => $name]);
            }
        }
    }

    /** @return array<string, Employee> */
    private function employees(): array
    {
        $units = OrganizationalUnit::pluck('id', 'code');
        $shifts = WorkShift::pluck('id', 'code');
        $sites = WorkSite::pluck('id', 'code');
        $positions = Position::all()->keyBy('name');
        $employees = [];

        foreach (self::PEOPLE as $index => [$number, $name, $gender, $unit, $title, $manager, $type, $joined, $endsIn, $shift, $site]) {
            $existing = Employee::withTrashed()->where('employee_number', $number)->first();
            if ($existing && ! str_ends_with((string) $existing->email, self::DOMAIN)) {
                throw new RuntimeException("Nomor {$number} sudah dipakai karyawan asli. Data demo tidak dibuat.");
            }
            $serial = $index + 1;
            $married = $gender === 'male' ? $serial % 2 === 0 : $serial % 3 === 0;
            $position = $positions->get($title);
            $employee = $existing ?? new Employee(['employee_number' => $number]);
            $employee->fill([
                'full_name' => $name, 'email' => Str::slug($name, '.').self::DOMAIN, 'phone' => sprintf('0812-0000-%04d', 1000 + $serial * 37),
                'identity_number' => sprintf('99%014d', 1000000 + $serial * 7919), 'gender' => $gender,
                'birth_date' => sprintf('%d-%02d-%02d', 1978 + ($serial * 7) % 24, 1 + ($serial * 5) % 12, 1 + ($serial * 11) % 28),
                'marital_tax_status' => ($married ? 'K/' : 'TK/').($married ? $serial % 4 : 0),
                'tax_number' => sprintf('99.000.%03d.%d-000.000', $serial * 13 % 1000, $serial % 10),
                'bpjs_health_number' => sprintf('0009%09d', $serial * 104729), 'bpjs_employment_number' => sprintf('99%09d', $serial * 15485),
                'organizational_unit_id' => $units[$unit], 'manager_id' => $manager ? ($employees[$manager]->id ?? $existing?->manager_id) : null,
                'position_id' => $position?->id, 'job_title' => $position?->name ?? $title,
                'work_shift_id' => $shift ? $shifts[$shift] : null, 'employment_type' => $type, 'join_date' => $joined,
                'end_date' => $endsIn === null ? null : today()->addDays($endsIn),
                'employment_status' => $endsIn !== null && $endsIn < 0 ? 'resigned' : 'active',
                'bank_name' => ['BCA', 'BRI', 'Mandiri', 'BNI'][$serial % 4], 'bank_account_number' => sprintf('000%07d', $serial * 99991),
                'bank_account_name' => $name, 'address' => 'Jl. Contoh No. '.($serial * 3).', RT 00/RW 00',
            ]);
            $employee->deleted_at = null;
            $employee->save();

            DB::table('employee_work_sites')->where('employee_id', $employee->id)->where('work_site_id', '!=', $site ? $sites[$site] : 0)->delete();
            if ($site && ! DB::table('employee_work_sites')->where('employee_id', $employee->id)->exists()) {
                DB::table('employee_work_sites')->insert([
                    'employee_id' => $employee->id, 'work_site_id' => $sites[$site], 'effective_from' => $joined, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $employees[$number] = $employee;
        }
        foreach (self::PEOPLE as [$number, , , , , $manager]) {
            $employees[$number]->update(['manager_id' => $manager ? $employees[$manager]->id : null]);
            $employees[$number]->load('shift');
        }

        return $employees;
    }

    /** @param array<string, Employee> $employees */
    private function accounts(array $employees): void
    {
        $password = Hash::make(self::PASSWORD);
        $admin = User::firstOrNew(['username' => 'admin.demo']);
        $admin->fill(['name' => 'Admin Sistem', 'email' => 'admin'.self::DOMAIN, 'password' => $password])->save();
        $admin->syncRoles(['Super Admin']);

        $leads = array_unique(array_filter(array_column(self::PEOPLE, 5)));
        foreach ($employees as $number => $employee) {
            if (in_array($number, self::WITHOUT_ACCOUNT, true)) {
                continue;
            }
            $user = User::firstOrNew(['username' => self::LOGINS[$number] ?? Str::slug($employee->full_name, '.')]);
            if ($user->exists && ! str_ends_with($user->email, self::DOMAIN)) {
                throw new RuntimeException("Username {$user->username} sudah dipakai akun asli. Data demo tidak dibuat.");
            }
            $user->fill(['name' => $employee->full_name, 'email' => $employee->email, 'password' => $password])->save();
            $user->syncRoles(array_values(array_filter([
                match ($number) {
                    'TSA-0002' => 'HR Admin', 'TSA-0004' => 'Finance', 'TSA-0022' => 'Warehouse', default => null,
                },
                $number !== 'TSA-0002' && in_array($number, $leads, true) ? 'Atasan' : null,
            ])) ?: ['Karyawan']);
            $employee->update(['user_id' => $user->id]);
        }
    }

    /** @param array<string, Employee> $employees */
    private function clearActivity(array $employees): void
    {
        $ids = array_map(fn (Employee $employee) => $employee->id, array_values($employees));
        foreach ($this->demoMonths() as $month) {
            $period = PayrollPeriod::where('period_code', $month->format('Y-m'))->first();
            if ($period && ! $period->items()->whereNotIn('employee_id', $ids)->exists()) {
                $period->delete();
            }
        }
        foreach (['leave' => 'leave_requests', 'permit' => 'permit_requests', 'overtime' => 'overtime_records', 'cash_advance' => 'cash_advance_requests'] as $type => $table) {
            DB::table('approval_requests')->where('request_type', $type)->whereIn('request_id', DB::table($table)->whereIn('employee_id', $ids)->pluck('id'))->delete();
            DB::table($table)->whereIn('employee_id', $ids)->delete();
        }
        DB::table('attendance_corrections')->whereIn('employee_id', $ids)->delete();
        foreach ($employees as $employee) {
            Storage::disk('local')->deleteDirectory("hris/cash_advance/{$employee->employee_number}");
        }
        DB::table('attendance_records')->whereIn('employee_id', $ids)->delete();
    }

    /** @param array<string, Employee> $employees */
    private function requests(array $employees, EmployeeRequests $desk): void
    {
        $leaveTypes = DB::table('leave_types')->pluck('id', 'code');
        $permitTypes = DB::table('permit_types')->pluck('id', 'code');

        foreach ([
            ['TSA-0005', 'ANNUAL', -1, 2, 'Acara keluarga di luar kota', 'approved'],
            ['TSA-0017', 'SICK', -3, 1, 'Demam, surat dokter terlampir', 'approved'],
            ['TSA-0024', 'ANNUAL', -24, -21, 'Liburan keluarga', 'approved'],
            ['TSA-0009', 'ANNUAL', -40, -38, 'Mudik', 'approved'],
            ['TSA-0012', 'ANNUAL', -31, -30, 'Mengurus sekolah anak', 'approved'],
            ['TSA-0012', 'ANNUAL', 24, 27, 'Pulang kampung akhir tahun', 'pending'],
            ['TSA-0032', 'ANNUAL', 16, 19, 'Libur akhir tahun', 'pending'],
            ['TSA-0013', 'ANNUAL', 9, 10, 'Pernikahan adik', 'forwarded'],
        ] as [$number, $type, $from, $to, $reason, $status]) {
            $id = DB::table('leave_requests')->insertGetId([
                'employee_id' => $employees[$number]->id, 'leave_type_id' => $leaveTypes[$type], 'start_date' => today()->addDays($from)->toDateString(),
                'end_date' => today()->addDays($to)->toDateString(), 'requested_days' => max(1, $desk->workingDays($employees[$number], CarbonImmutable::today()->addDays($from), CarbonImmutable::today()->addDays($to))), 'reason' => $reason, 'status' => 'pending',
                'submitted_by' => $employees[$number]->user_id, 'created_at' => now()->subDays(max(1, 4 - $from)), 'updated_at' => now(),
            ]);
            $this->decide('leave', $id, $employees[$number], $desk, $status);
        }
        foreach ([
            ['TSA-0025', 'OFFICIAL', 0, 0, 'Pengurusan izin rute ke dinas setempat', 'approved'],
            ['TSA-0021', 'PERSONAL', -8, -8, 'Mengurus dokumen kependudukan', 'approved'],
            ['TSA-0018', 'SICK', -6, -5, 'Demam tinggi, istirahat atas saran dokter', 'approved'],
            ['TSA-0026', 'BIRTH', -33, -30, 'Istri melahirkan anak kedua', 'approved'],
            ['TSA-0012', 'PERSONAL', -17, -15, 'Mengurus surat tanah di kampung', 'rejected'],
            ['TSA-0031', 'PERSONAL', 3, 5, 'Mengantar orang tua berobat ke luar kota', 'pending'],
            ['TSA-0010', 'MARRIAGE', 12, 16, 'Pernikahan saya', 'pending'],
        ] as [$number, $type, $day, $until, $reason, $status]) {
            $id = DB::table('permit_requests')->insertGetId([
                'employee_id' => $employees[$number]->id, 'permit_type_id' => $permitTypes[$type], 'starts_at' => today()->addDays($day)->setTime(8, 0),
                'ends_at' => today()->addDays($until)->setTime(16, 0), 'reason' => $reason, 'status' => 'pending',
                'submitted_by' => $employees[$number]->user_id, 'created_at' => now()->subDays(max(1, 1 - $day)), 'updated_at' => now(),
            ]);
            $this->decide('permit', $id, $employees[$number], $desk, $status, $status === 'rejected' ? 'Jadwal pemasangan penuh hari itu.' : null);
        }
        foreach ([
            ['TSA-0012', 12, 2, 'Pemasangan pelanggan korporat'], ['TSA-0012', 20, 3, 'Migrasi jaringan malam'], ['TSA-0009', 13, 2.5, 'Pemasangan pelanggan korporat'],
            ['TSA-0017', 18, 4, 'Kabel putus di jalur utama'], ['TSA-0016', 18, 4, 'Kabel putus di jalur utama'], ['TSA-0027', 24, 3, 'Pengeboran di bawah jalan raya'],
        ] as [$number, $day, $hours, $reason]) {
            $date = $this->demoMonths()[0]->setDay($day);
            $date = $date->isSunday() ? $date->addDay() : $date;
            $id = DB::table('overtime_records')->insertGetId([
                'employee_id' => $employees[$number]->id, 'work_date' => $date->toDateString(), 'hours' => $hours, 'day_type' => 'weekday', 'reason' => $reason,
                'status' => 'pending', 'created_at' => $date->addDay(), 'updated_at' => $date->addDay(),
            ]);
            $this->decide('overtime', $id, $employees[$number], $desk, 'approved');
        }
        [$last, $current] = $this->demoMonths();
        foreach ([
            ['TSA-0012', 1_500_000, 'Biaya sekolah anak', 'approved', $last->setDay(12)], ['TSA-0009', 1_000_000, 'Perbaikan motor', 'approved', $last->setDay(14)],
            ['TSA-0026', 2_000_000, 'Renovasi rumah', 'approved', $last->setDay(18)], ['TSA-0031', 4_000_000, 'Uang muka kendaraan', 'rejected', $last->setDay(20)],
            ['TSA-0012', 500_000, 'Biaya berobat anak', 'approved', $current->setDay(min(2, today()->day))], ['TSA-0010', 600_000, 'Servis motor', 'approved', $current->setDay(min(3, today()->day))],
            ['TSA-0027', 750_000, 'Biaya berobat orang tua', 'pending', now()->subDay()],
        ] as $index => [$number, $amount, $reason, $status, $asked]) {
            $asked = CarbonImmutable::parse($asked)->setTime(9, 15 + $index);
            [$fee, $net] = [$amount * 0.1, $amount * 0.9];
            $requestNumber = sprintf('KSB-%s-DEMO%02d', $asked->format('ymd'), $index + 1);
            $id = DB::table('cash_advance_requests')->insertGetId([
                'employee_id' => $employees[$number]->id, 'request_number' => $requestNumber, 'amount' => $amount,
                'admin_fee_percent' => 10, 'admin_fee' => $fee, 'disbursed_amount' => $net, 'repayment_installments' => 1, 'repayment_method' => 'payroll_deduction',
                'limit_basis' => 'prorated', 'limit_amount' => $status === 'rejected' ? 2_400_000 : ceil($amount * 1.6 / 100_000) * 100_000, 'reason' => $reason,
                'terms_snapshot' => CashAdvancePolicy::DEFAULT_TERMS, 'terms_accepted_at' => $asked, 'signature_path' => $this->signature($employees[$number], $requestNumber),
                'status' => 'pending', 'disbursed_at' => $status === 'approved' ? $asked->addDay()->toDateString() : null,
                'submitted_by' => $employees[$number]->user_id, 'created_at' => $asked, 'updated_at' => now(),
            ]);
            $this->decide('cash_advance', $id, $employees[$number], $desk, $status, $status === 'rejected' ? 'Melebihi plafon prorata bulan ini.' : null);
        }
        $id = DB::table('overtime_records')->insertGetId([
            'employee_id' => $employees['TSA-0016']->id, 'work_date' => today()->subDays(2)->toDateString(), 'hours' => 3, 'day_type' => 'weekday',
            'reason' => 'Penyambungan kabel putus di jalur distribusi', 'status' => 'pending', 'created_at' => now()->subDay(), 'updated_at' => now(),
        ]);
        $this->decide('overtime', $id, $employees['TSA-0016'], $desk, 'pending');
    }

    /**
     * One flow of each kind, unless someone has already set the flow up.
     *
     * @param  array<string, Employee>  $employees
     */
    private function approvalFlows(array $employees): void
    {
        DB::table('permit_types')->where('code', 'PERSONAL')->whereColumn('created_at', 'updated_at')->update(['is_paid' => false]);
        $director = 'user:'.$employees['TSA-0001']->user_id;
        foreach ([
            'leave' => ['sequential', ['manager', 'role:HR Admin'], null], 'permit' => ['automatic', [], 1],
            'overtime' => ['direct', [], null], 'cash_advance' => ['sequential', ['manager', 'role:HR Admin', $director], null],
            'asset' => ['sequential', ['role:Warehouse'], null],
        ] as $type => [$mode, $layers, $limit]) {
            $workflow = DB::table('approval_workflows')->where('request_type', $type)->first();
            if ($workflow && $workflow->updated_at !== $workflow->created_at) {
                continue;
            }
            DB::table('approval_workflows')->updateOrInsert(['request_type' => $type], [
                'name' => EmployeeRequests::TYPES[$type], 'approval_mode' => $mode, 'fallback_approver_id' => $employees['TSA-0002']->user_id,
                'auto_limit' => $limit, 'is_active' => true, 'created_at' => $workflow?->created_at ?? now(), 'updated_at' => $workflow?->updated_at ?? now(),
            ]);
            $id = DB::table('approval_workflows')->where('request_type', $type)->value('id');
            DB::table('approval_workflow_steps')->where('approval_workflow_id', $id)->delete();
            foreach ($layers as $index => $actor) {
                DB::table('approval_workflow_steps')->insert(['approval_workflow_id' => $id, 'step_order' => $index + 1, 'actor' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** Send a request through the flow: approved, rejected, left pending, or forwarded after one approval. */
    private function decide(string $type, int $requestId, Employee $employee, EmployeeRequests $desk, string $outcome, ?string $comments = null): void
    {
        $table = EmployeeRequests::TABLES[$type];
        $record = DB::table($table)->find($requestId);
        [$size, $startsOn] = $desk->size($type, $record, $employee);
        $state = $this->flow->start($type, $requestId, $employee, $employee->user_id, $size, $startsOn);
        if ($state === 'approved') {
            $desk->finish($type, $requestId, $state);
        }
        $action = $outcome === 'forwarded' ? 'approved' : $outcome;
        while ($state === 'pending' && $outcome !== 'pending') {
            $approval = DB::table('approval_requests')->where('request_type', $type)->where('request_id', $requestId)->first();
            $actor = DB::table('approval_request_steps')->where('approval_request_id', $approval->id)->where('step_order', $approval->current_step)->value('actor');
            $approver = User::findOrFail($this->flow->people($actor, $employee, DB::table('approval_workflows')->where('id', $approval->approval_workflow_id)->value('fallback_approver_id'))->first());
            $state = $desk->decide($approval->id, $approver, $action, $comments);
            if ($outcome === 'forwarded') {
                break;
            }
        }
        $asked = CarbonImmutable::parse($record->created_at);
        $asked = $asked->hour < 7 ? $asked->setTime(8, 40) : $asked;
        $approvalId = DB::table('approval_requests')->where('request_type', $type)->where('request_id', $requestId)->value('id');
        DB::table('approval_requests')->where('id', $approvalId)->update(['created_at' => $asked]);
        foreach (DB::table('approval_actions')->where('approval_request_id', $approvalId)->orderBy('step_order')->pluck('step_order', 'id') as $id => $step) {
            DB::table('approval_actions')->where('id', $id)->update(['acted_at' => min(now()->toImmutable(), $asked->addMinutes($step * 95))]);
        }
    }

    /**
     * Two months of check-ins up to today. Today's check-ins are written for the whole
     * day whatever the clock says, except for people who are still to clock in.
     *
     * @param  array<string, Employee>  $employees
     */
    private function attendance(array $employees, AttendanceRecorder $recorder): void
    {
        $sites = WorkSite::all()->keyBy('id');
        $defaultShift = WorkShift::where('is_default', true)->firstOrFail();
        $siteOf = DB::table('employee_work_sites')->whereNull('effective_until')->pluck('work_site_id', 'employee_id');
        $holidays = Holiday::get()->map(fn (Holiday $holiday) => $holiday->holiday_date->toDateString())->flip();
        $today = CarbonImmutable::today();
        $notYetToday = ['TSA-0008', 'TSA-0012', 'TSA-0014', 'TSA-0028', 'TSA-0034'];
        $lateToday = ['TSA-0010' => 34, 'TSA-0019' => 21, 'TSA-0031' => 17];
        $chronicallyLate = ['TSA-0010', 'TSA-0019', 'TSA-0031'];
        $rows = [];

        foreach ($employees as $number => $employee) {
            $away = $this->awayDates($employee);
            $shift = $employee->shift ?? $defaultShift;
            $site = $sites->get($siteOf[$employee->id] ?? null);
            $last = $employee->employment_status === 'resigned' ? CarbonImmutable::parse($employee->end_date) : $today;
            $date = $today->subMonthsNoOverflow(2)->startOfMonth()->max(CarbonImmutable::parse($employee->join_date));

            for (; $date->lte($last); $date = $date->addDay()) {
                $key = $date->toDateString();
                if (! $shift->worksOn($date) || isset($holidays[$key]) || isset($away[$key])) {
                    continue;
                }
                $isToday = $date->isSameDay($today);
                if ($isToday ? in_array($number, $notYetToday, true) : mt_rand(1, 1000) <= 14) {
                    continue;
                }
                $offset = match (true) {
                    $isToday && isset($lateToday[$number]) => $lateToday[$number],
                    $isToday => mt_rand(-22, 6),
                    mt_rand(1, 100) <= (in_array($number, $chronicallyLate, true) ? 28 : 4) => mt_rand(12, 55),
                    default => mt_rand(-25, 8),
                };
                $in = $shift->startsAt($date)->addMinutes($offset)->addSeconds(mt_rand(0, 59));
                $out = $isToday || mt_rand(1, 1000) <= 12 ? null : $shift->endsAt($date)->addMinutes(mt_rand(0, 38))->addSeconds(mt_rand(0, 59));
                $rows[] = [
                    'employee_id' => $employee->id, 'work_site_id' => $site?->id, 'work_date' => $key, 'check_in_at' => $in, 'check_out_at' => $out,
                    'check_in_latitude' => $site ? $site->latitude + mt_rand(-60, 60) / 100000 : null, 'check_in_longitude' => $site ? $site->longitude + mt_rand(-60, 60) / 100000 : null,
                    'check_out_latitude' => $site && $out ? $site->latitude + mt_rand(-60, 60) / 100000 : null, 'check_out_longitude' => $site && $out ? $site->longitude + mt_rand(-60, 60) / 100000 : null,
                    'check_in_accuracy_meters' => mt_rand(4, 28), 'check_out_accuracy_meters' => $out ? mt_rand(4, 28) : null,
                    'source' => 'android', 'created_at' => $in, 'updated_at' => $out ?? $in, ...$recorder->punctuality($employee, $in),
                ];
            }
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('attendance_records')->insert($chunk);
        }
    }

    /** @param array<string, Employee> $employees */
    private function corrections(array $employees, AttendanceRecorder $recorder): void
    {
        $reviewer = User::findOrFail($employees['TSA-0008']->user_id);
        foreach ([
            ['TSA-0009', 2, '07:52', '16:08', 'Baterai HP habis, tidak sempat absen pulang. Pekerjaan selesai bersama tim.', 'pending', null],
            ['TSA-0013', 3, '07:58', '16:30', 'Langsung ke lokasi pelanggan, GPS di luar radius basecamp.', 'pending', null],
            ['TSA-0018', 2, '12:55', '21:15', 'Aplikasi gagal mengirim foto saat sinyal lemah.', 'pending', null],
            ['TSA-0012', 5, '07:49', '16:12', 'Lupa absen pulang karena masih menangani pelanggan.', 'approved', 'Sesuai laporan kerja harian.'],
            ['TSA-0010', 6, '08:00', '16:05', 'Macet di jalan.', 'rejected', 'Keterlambatan tidak bisa dikoreksi.'],
        ] as [$number, $daysAgo, $in, $out, $reason, $status, $note]) {
            $date = CarbonImmutable::today()->subDays($daysAgo);
            if ($date->isSunday()) {
                $date = $date->subDay();
            }
            AttendanceCorrection::create([
                'employee_id' => $employees[$number]->id, 'work_date' => $date, 'check_in_time' => $in, 'check_out_time' => $out, 'reason' => $reason, 'status' => 'pending',
                'reviewed_by' => $status === 'pending' ? null : $reviewer->id, 'reviewed_at' => $status === 'pending' ? null : now()->subDays(max(0, $daysAgo - 1)), 'review_note' => $note,
            ]);
            if ($status === 'approved') {
                $recorder->setTimes($employees[$number], $date, $in, $out, $reviewer, 'correction', $reason);
            } elseif ($number !== 'TSA-0010') {
                $employees[$number]->attendance()->whereDate('work_date', $date->toDateString())->update([
                    'check_out_at' => null, 'check_out_latitude' => null, 'check_out_longitude' => null, 'check_out_accuracy_meters' => null,
                ]);
            }
        }
    }

    /** @param array<string, Employee> $employees */
    private function salaries(array $employees): void
    {
        $components = collect([
            'BASIC_SALARY' => ['Gaji Pokok', 'earning', 'fixed', true, true],
            'POSITION_ALLOWANCE' => ['Tunjangan Jabatan', 'earning', 'fixed', true, true],
            'COMMUNICATION_ALLOWANCE' => ['Tunjangan Komunikasi', 'earning', 'fixed', true, false],
            'MEAL_TRANSPORT' => ['Uang Makan dan Transport', 'earning', 'daily', true, false],
            'DAILY_WAGE' => ['Upah Harian', 'earning', 'daily', true, true],
            'INTERN_ALLOWANCE' => ['Uang Saku Magang', 'earning', 'fixed', true, true],
            'COOPERATIVE' => ['Iuran Koperasi', 'deduction', 'fixed', false, false],
        ])->map(fn (array $row, string $code) => PayrollComponent::firstOrCreate(['code' => $code], [
            'name' => $row[0], 'component_type' => $row[1], 'calculation_type' => $row[2], 'taxable' => $row[3], 'bpjs_basis' => $row[4], 'is_active' => true,
        ])->id);

        EmployeePayrollComponent::whereIn('employee_id', array_map(fn (Employee $employee) => $employee->id, array_values($employees)))->delete();
        foreach (array_values($employees) as $index => $employee) {
            $starts = $employee->join_date->max(CarbonImmutable::today()->startOfYear())->toDateString();
            $amounts = match ($employee->employment_type) {
                'daily' => ['DAILY_WAGE' => 235_000, 'MEAL_TRANSPORT' => 30_000],
                'intern' => ['INTERN_ALLOWANCE' => 2_500_000],
                default => array_combine(['BASIC_SALARY', 'POSITION_ALLOWANCE', 'MEAL_TRANSPORT', 'COMMUNICATION_ALLOWANCE'], self::PAY[$employee->job_title] ?? self::DEFAULT_PAY),
            };
            if ($employee->employment_type === 'permanent' && $index % 2 === 1) {
                $amounts['COOPERATIVE'] = 100_000;
            }
            foreach (array_filter($amounts) as $code => $amount) {
                EmployeePayrollComponent::create(['employee_id' => $employee->id, 'payroll_component_id' => $components[$code], 'amount' => $amount, 'effective_from' => $starts]);
            }
        }
    }

    /** Statutory rates of 2026. The risk group and the minimum wage (DKI Jakarta) are examples; rates someone has saved already are left alone. */
    private function payrollRules(): void
    {
        $bpjs = ['jkk_employer' => 0.89, 'health_floor' => 5_729_876] + config('payroll.bpjs');
        foreach ([
            ['bpjs', '2026-01-01', ['jp_cap' => 10_547_400] + $bpjs], ['bpjs', '2026-03-01', $bpjs], ['pph21', '2026-01-01', config('payroll.pph21')],
        ] as [$type, $from, $parameters]) {
            if (! PayrollRule::where('rule_type', $type)->whereDate('effective_from', $from)->exists()) {
                PayrollRule::create([
                    'code' => Str::upper($type).'-'.$from, 'name' => PayrollRule::TYPES[$type].' mulai '.CarbonImmutable::parse($from)->translatedFormat('j F Y'),
                    'rule_type' => $type, 'parameters' => $parameters, 'effective_from' => $from, 'source_reference' => config("payroll.{$type}_source"), 'is_active' => true,
                ]);
            }
        }
    }

    /**
     * Last month fully paid, this month as a draft, and the tax of the months before that as opening balances.
     *
     * @param  array<string, Employee>  $employees
     */
    private function payroll(array $employees, PayrollProcessor $payroll, PayrollCalculator $calculator): void
    {
        [$last, $current] = $this->demoMonths();
        if (PayrollPeriod::whereIn('period_code', [$last->format('Y-m'), $current->format('Y-m')])->exists()) {
            return;
        }
        $this->openingBalances($employees, $last, $calculator);
        $hr = User::findOrFail($employees['TSA-0002']->user_id);
        [$paid] = array_map(fn (CarbonImmutable $month) => PayrollPeriod::create([
            'period_code' => $month->format('Y-m'), 'starts_on' => $month, 'ends_on' => $month->endOfMonth()->startOfDay(),
            'payment_date' => $month->endOfMonth()->startOfDay(), 'status' => 'draft',
        ]), [$last, $current]);

        $payroll->calculate($paid, $hr);
        $payroll->approve($paid, $hr);
        $payroll->markPaid($paid, $paid->ends_on, $hr);
    }

    /** @param array<string, Employee> $employees */
    private function openingBalances(array $employees, CarbonImmutable $firstMonth, PayrollCalculator $calculator): void
    {
        TaxOpeningBalance::whereIn('employee_id', array_map(fn (Employee $employee) => $employee->id, array_values($employees)))->delete();
        $through = $firstMonth->month - 1;
        $rule = PayrollRule::inForce('bpjs', $firstMonth)?->parameters;
        $amounts = EmployeePayrollComponent::inForce(array_map(fn (Employee $employee) => $employee->id, array_values($employees)), $firstMonth->endOfMonth());

        foreach ($employees as $employee) {
            $from = $employee->join_date->year === $firstMonth->year ? $employee->join_date->month : 1;
            if ($through < $from || ! $rule || ! in_array($employee->employment_type, ['permanent', 'contract'], true)) {
                continue;
            }
            $month = $calculator->calculate([
                'components' => $amounts[$employee->id]->map(fn (EmployeePayrollComponent $row) => [
                    'code' => $row->component->code, 'label' => $row->component->name, 'type' => $row->component->component_type, 'calculation' => $row->component->calculation_type,
                    'amount' => $row->amount, 'taxable' => $row->component->taxable, 'fixed_wage' => $row->component->bpjs_basis,
                ])->all(),
                'paid_days' => 25, 'attended_days' => 24, 'full_days' => 25, 'bpjs' => $rule, 'pph21' => config('payroll.pph21'),
                'employment_type' => $employee->employment_type, 'tax_status' => $employee->marital_tax_status, 'age' => (int) $employee->birth_date->diffInYears($firstMonth),
            ]);
            $months = $through - $from + 1;
            TaxOpeningBalance::create([
                'employee_id' => $employee->id, 'year' => $firstMonth->year, 'through_month' => $through, 'taxable_gross' => $month['taxable_gross'] * $months,
                'pension_contribution' => $month['pension_contribution'] * $months, 'tax_withheld' => $month['income_tax'] * $months,
            ]);
        }
    }

    /** @return array{0:CarbonImmutable, 1:CarbonImmutable} last month and this month */
    private function demoMonths(): array
    {
        $current = CarbonImmutable::today()->startOfMonth();

        return [$current->subMonth(), $current];
    }

    /** A scribble that stands in for a signature on the demo print-outs. */
    private function signature(Employee $employee, string $requestNumber): string
    {
        $image = imagecreatetruecolor(360, 120);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagesetthickness($image, 3);
        $ink = imagecolorallocate($image, 20, 27, 58);
        $seed = crc32($employee->employee_number);
        [$x, $y] = [24, 70];
        for ($step = 0; $step < 26; $step++) {
            $nextX = $x + 9 + ($seed >> $step) % 6;
            $nextY = 40 + (int) (34 * sin(($step + $seed % 7) * 1.3)) + ($step % 3) * 6;
            imageline($image, $x, $y, $nextX, $nextY, $ink);
            [$x, $y] = [$nextX, $nextY];
        }
        imageline($image, 30, 96, min(330, $x + 10), 92, $ink);
        ob_start();
        imagepng($image);
        $path = "hris/cash_advance/{$employee->employee_number}/{$requestNumber}-ttd.png";
        Storage::disk('local')->put($path, (string) ob_get_clean());

        return $path;
    }

    /** @return array<string, true> dates covered by approved leave or a permit */
    private function awayDates(Employee $employee): array
    {
        $ranges = DB::table('leave_requests')->where('employee_id', $employee->id)->where('status', 'approved')->get(['start_date as starts', 'end_date as ends'])
            ->concat(DB::table('permit_requests')->where('employee_id', $employee->id)->where('status', 'approved')->get(['starts_at as starts', 'ends_at as ends']));
        $dates = [];
        foreach ($ranges as $range) {
            for ($date = CarbonImmutable::parse($range->starts)->startOfDay(); $date->toDateString() <= substr($range->ends, 0, 10); $date = $date->addDay()) {
                $dates[$date->toDateString()] = true;
            }
        }

        return $dates;
    }
}
