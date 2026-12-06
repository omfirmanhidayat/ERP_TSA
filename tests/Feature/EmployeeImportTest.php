<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class EmployeeImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = ['NIP', 'Nama Lengkap', 'Username', 'Company', 'Unit', 'Jabatan', 'Posisi', 'Atasan 1', 'Atasan 2', 'Email', 'No. Telepon', 'Jenis Kelamin',
        'Tanggal Lahir', 'Join Date', 'End Date', 'Alamat', 'Status Kerja', 'Status', 'Atas Nama Rekening', 'Bank', 'No  Rekening', 'Nomor Induk Kependudukan'];

    private const ROWS = [
        ['X-001', 'Bima Utama', 'X-001', 'TSA', 'DIREKSI', 'CHIEF OFFICER', 'CHIEF EXECUTIVE OFFICER', '-', '-', '', '', 'L', '', '2020-01-02', '', '', 'active', 'Aktif', '', '', '', ''],
        ['X-002', 'Citra Operasi', 'X-002', 'TSA', 'DIREKSI', 'CHIEF OFFICER', 'CHIEF OPERATION OFFICER', 'BIMA UTAMA', '-', '', '', 'P', '', '', '', '', 'active', 'Aktif', '', '', '', ''],
        ['X-003', 'Dodi Proyek', 'X-003', 'TSA', 'MANAGEMENT', 'PROJECT MANAGER', 'PROJECT MANAGER FTTH', 'Citra Operasi', 'Bima Utama', '', '', '', '', '', '', '', 'active', 'Aktif', '', '', '', ''],
        ['X-004', 'Eko Lapangan', 'X-004', 'TSA', '', 'STAFF', 'TEKNISI FO', 'Dodi Proyek', 'Citra Operasi', 'eko@contoh.test', '081200000001', 'L', '1999-03-04', '2026-11-19', '2027-11-17', '', 'active', 'Aktif', 'EKO', 'BCA', '1234567890', '3275091903830005'],
        ['X-005', 'Fajar Mandor', 'X-005', 'TSA', 'CREW', 'SUPERVISOR', 'SUPERVISOR', 'Dodi Proyek', 'Citra Operasi', '', '', '', '', '', '', '', 'active', 'Nonaktif', '000000000', 'BCA', '0000000000', '00000000000000000'],
        ['X-006', 'Gilang Keluar', 'X-006', 'TSA', '', 'STAFF', 'TEKNISI FO', 'Orang Lain', '', '', '', 'L', '', '2026-11-12', '2027-11-11', '', 'resigned', 'Nonaktif', '', '', '', ''],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_the_demo_people_are_cleared_and_the_employee_list_is_imported(): void
    {
        $this->artisan('demo:clear')->assertSuccessful();
        $this->assertSame(0, Employee::withTrashed()->count());
        $this->assertSame(['admin.demo'], User::where('email', 'like', '%'.DemoSeeder::DOMAIN)->pluck('username')->all());
        $this->assertSame(0, DB::table('attendance_records')->count() + DB::table('leave_requests')->count() + DB::table('payroll_items')->count());
        $this->assertSame(15, Position::count());

        $file = $this->spreadsheet();
        $this->artisan('hris:import-employees', ['file' => $file])->expectsOutputToContain('6 karyawan ditambahkan')->assertSuccessful();
        $this->artisan('hris:import-employees', ['file' => $file])->expectsOutputToContain('6 diperbarui')->assertSuccessful();
        $this->assertSame(6, Employee::count());

        $get = fn (string $number) => Employee::with(['position', 'manager', 'unit'])->where('employee_number', $number)->firstOrFail();
        $this->assertSame(['CEO', null, 'Direksi'], [$get('X-001')->position->code, $get('X-001')->manager, $get('X-001')->unit->name]);
        $this->assertSame(['PM-FTTH', 'Citra Operasi'], [$get('X-003')->position->code, $get('X-003')->manager->full_name]);

        $technician = $get('X-004');
        $this->assertSame(['TEK-FTTH', 'Teknisi FTTH', 'Dodi Proyek', 'Crew', 'contract', 'active', 'male'], [$technician->position->code, $technician->job_title,
            $technician->manager->full_name, $technician->unit->name, $technician->employment_type, $technician->employment_status, $technician->gender]);
        $this->assertSame(['081200000001', '3275091903830005', '1234567890', '2026-11-19'], [$technician->phone, $technician->identity_number, $technician->bank_account_number, $technician->join_date->toDateString()]);

        $supervisor = $get('X-005');
        $this->assertSame(['Supervisor', 4, 'PM-FTTH', 'inactive'], [$supervisor->position->name, $supervisor->position->rank, $supervisor->position->parent->code, $supervisor->employment_status]);
        $this->assertNull($supervisor->identity_number);
        $this->assertNull($supervisor->bank_account_number);
        $this->assertSame(['resigned', null], [$get('X-006')->employment_status, $get('X-006')->manager_id]);
        $this->assertSame(today()->toDateString(), $get('X-002')->join_date->toDateString());
        unlink($file);
    }

    private function spreadsheet(): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([self::HEADER, ...self::ROWS], null, 'A1', true);
        foreach (['K', 'U', 'V'] as $column) {
            foreach (range(2, count(self::ROWS) + 1) as $line) {
                $cell = $book->getActiveSheet()->getCell($column.$line);
                $cell->setValueExplicit((string) $cell->getValue(), 's');
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'karyawan').'.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }
}
