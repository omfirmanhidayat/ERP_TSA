<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\EmployeeRequests;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HrisApprovalWorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::role('Super Admin')->orderBy('id')->first();
        if (! $admin) {
            $this->command?->warn('Alur persetujuan awal dilewati karena akun Super Admin belum tersedia.');

            return;
        }

        foreach (EmployeeRequests::TYPES as $type => $name) {
            if (DB::table('approval_workflows')->where('request_type', $type)->exists()) {
                continue;
            }
            $id = DB::table('approval_workflows')->insertGetId([
                'request_type' => $type, 'name' => $name, 'approval_mode' => $type === 'asset' ? 'sequential' : 'direct',
                'fallback_approver_id' => $admin->id, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($type === 'asset') {
                DB::table('approval_workflow_steps')->insert(['approval_workflow_id' => $id, 'step_order' => 1, 'actor' => 'role:Warehouse', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}
