<?php

namespace Database\Seeders;

use App\Models\WorkShift;
use App\Services\CashAdvancePolicy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HrisReferenceSeeder extends Seeder
{
    public function run(): void
    {
        app(CashAdvancePolicy::class)->settings();
        if (! WorkShift::exists()) {
            WorkShift::create([
                'code' => 'REG', 'name' => 'Reguler', 'start_time' => '08:00', 'end_time' => '16:00',
                'late_tolerance_minutes' => 10, 'work_days' => [1, 2, 3, 4, 5, 6], 'is_default' => true, 'is_active' => true,
            ]);
        }

        foreach ([
            ['code' => 'HR', 'name' => 'Human Resources'],
            ['code' => 'OPS', 'name' => 'Operasional'],
            ['code' => 'FIN', 'name' => 'Finance'],
            ['code' => 'PRJ', 'name' => 'Project'],
            ['code' => 'CRM', 'name' => 'Sales & CRM'],
        ] as $unit) {
            DB::table('organizational_units')->updateOrInsert(['code' => $unit['code']], $unit + [
                'unit_type' => 'department', 'is_active' => true, 'updated_at' => now(), 'created_at' => now(),
            ]);
        }

        foreach ([
            ['code' => 'ANNUAL', 'name' => 'Cuti Tahunan', 'annual_quota_days' => 12, 'requires_attachment' => false],
            ['code' => 'SICK', 'name' => 'Cuti Sakit', 'annual_quota_days' => null, 'requires_attachment' => true],
            ['code' => 'OTHER', 'name' => 'Cuti Lainnya', 'annual_quota_days' => null, 'requires_attachment' => false],
        ] as $leaveType) {
            $this->addType('leave_types', $leaveType + ['is_paid' => true]);
        }

        foreach ([
            ['SICK', 'Sakit', true, true, null],
            ['PERSONAL', 'Keperluan Pribadi', false, false, null],
            ['MEDICAL', 'Kontrol atau Berobat', true, true, null],
            ['OFFICIAL', 'Tugas Kantor', false, true, null],
            ['MARRIAGE', 'Menikah', false, true, 3],
            ['CHILD_MARRIAGE', 'Menikahkan Anak', false, true, 2],
            ['CHILD_RITE', 'Khitanan atau Baptis Anak', false, true, 2],
            ['BIRTH', 'Istri Melahirkan atau Keguguran', false, true, 2],
            ['FAMILY_DEATH', 'Keluarga Inti Meninggal', false, true, 2],
            ['HOUSEHOLD_DEATH', 'Anggota Serumah Meninggal', false, true, 1],
        ] as [$code, $name, $attachment, $paid, $days]) {
            $this->addType('permit_types', ['code' => $code, 'name' => $name, 'requires_attachment' => $attachment, 'is_paid' => $paid, 'max_paid_days' => $days, 'paid_period' => 'request']);
        }

        foreach ([
            ['code' => 'BASIC_SALARY', 'name' => 'Gaji Pokok', 'component_type' => 'earning', 'calculation_type' => 'fixed', 'taxable' => true, 'bpjs_basis' => true],
            ['code' => 'OVERTIME', 'name' => 'Upah Lembur', 'component_type' => 'earning', 'calculation_type' => 'formula', 'taxable' => true, 'bpjs_basis' => false],
            ['code' => 'CASH_ADVANCE', 'name' => 'Angsuran Kasbon', 'component_type' => 'deduction', 'calculation_type' => 'fixed', 'taxable' => false, 'bpjs_basis' => false],
        ] as $component) {
            DB::table('payroll_components')->updateOrInsert(['code' => $component['code']], $component + [
                'is_active' => true, 'updated_at' => now(), 'created_at' => now(),
            ]);
        }
    }

    /**
     * Existing types are left alone: HR edits them on the settings page.
     *
     * @param  array<string, mixed>  $type
     */
    private function addType(string $table, array $type): void
    {
        if (! DB::table($table)->where('code', $type['code'])->orWhere('name', $type['name'])->exists()) {
            DB::table($table)->insert($type + ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
