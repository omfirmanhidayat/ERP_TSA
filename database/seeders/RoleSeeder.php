<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Starting roles and their access. After the first run the Super Admin owns the settings
 * (Role & akses page), so running this again only adds what is new and never takes back
 * what was changed there. Super Admin always has everything.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $hr = [
            'hris.employee.view', 'hris.attendance.view', 'hris.leave.view', 'hris.permit.view',
            'hris.overtime.view', 'hris.payroll.view', 'hris.master_data.view', 'hris.scheduling.view',
            'hris.employee.manage', 'hris.attendance.manage', 'hris.settings.manage', 'hris.work_sites.manage',
        ];
        $lead = ['hris.team.view'];
        $cashAdvance = ['hris.cash_advance.view'];
        $asset = ['asset.view', 'asset.manage', 'asset.settings', 'asset.depreciation'];
        $report = ['report.organization.view', 'report.attendance.view', 'report.requests.view', 'report.payroll.view'];
        $all = [...$hr, ...$lead, ...$cashAdvance, ...$asset, ...$report, 'hris.employee.delete', 'approval.override', 'access.manage', 'chat.broadcast'];

        $added = [];
        foreach ($all as $name) {
            if (Permission::findOrCreate($name, 'web')->wasRecentlyCreated) {
                $added[] = $name;
            }
        }

        $viewAll = ['hris.employee.view', 'hris.attendance.view', 'hris.leave.view', 'hris.permit.view', 'hris.overtime.view', 'hris.payroll.view', 'hris.master_data.view', 'hris.scheduling.view', ...$lead, ...$cashAdvance, 'asset.view'];
        $defaults = [
            'HR Admin' => [...$hr, ...$cashAdvance, 'report.organization.view', 'report.attendance.view', 'report.requests.view', 'report.payroll.view', 'chat.broadcast'],
            'Finance' => ['hris.payroll.view', ...$cashAdvance, 'asset.view', 'asset.depreciation', 'report.payroll.view'],
            'Warehouse' => ['asset.view', 'asset.manage', 'asset.settings'],
            'Atasan' => $lead,
            'Karyawan' => [],
            'CEO' => [...$viewAll, 'approval.override', 'report.organization.view', 'report.attendance.view', 'report.requests.view', 'report.payroll.view', 'chat.broadcast'],
            'CFO' => ['hris.employee.view', 'hris.payroll.view', ...$cashAdvance, 'asset.view', 'asset.depreciation', 'approval.override', 'report.organization.view', 'report.requests.view', 'report.payroll.view', 'chat.broadcast'],
            'CTO' => ['hris.employee.view', 'hris.attendance.view', 'asset.view', 'approval.override', 'report.organization.view', 'report.attendance.view', 'chat.broadcast'],
        ];

        Role::findOrCreate('Super Admin', 'web')->syncPermissions($all);
        foreach ($defaults as $name => $permissions) {
            $role = Role::findOrCreate($name, 'web');
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            } elseif ($new = array_values(array_intersect($added, $permissions))) {
                $role->givePermissionTo($new);
            }
        }
    }
}
