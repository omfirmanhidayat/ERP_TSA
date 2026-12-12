<?php

namespace Database\Seeders;

use App\Services\AccountingAccess;
use App\Services\AmountVisibility;
use App\Services\AssetAccess;
use App\Services\EmployeeRequestAccess;
use App\Services\InventoryAccess;
use App\Services\ProjectAccess;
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
        $asset = array_keys(AssetAccess::PERMISSIONS);
        $inventory = array_keys(InventoryAccess::PERMISSIONS);
        $report = ['report.organization.view', 'report.attendance.view', 'report.requests.view', 'report.payroll.view'];
        $accounting = ['accounting.view', ...array_keys(AccountingAccess::PERMISSIONS)];
        $accountingViewOnly = ['accounting.view', ...AccountingAccess::VIEW_PERMISSIONS];
        $projects = array_keys(ProjectAccess::permissions());
        $amounts = array_map(fn (string $module) => AmountVisibility::permission($module), array_keys(AmountVisibility::MODULES));
        $all = [...$accounting, 'accounting.manage', ...$projects, ...$hr, ...$lead, ...$cashAdvance, ...EmployeeRequestAccess::TEAM_PERMISSIONS, ...$asset, ...$inventory, ...$report, ...$amounts, 'hris.employee.delete', 'approval.override', 'access.manage', 'chat.broadcast'];

        $added = [];
        foreach ($all as $name) {
            if (Permission::findOrCreate($name, 'web')->wasRecentlyCreated) {
                $added[] = $name;
            }
        }

        $viewAll = ['hris.employee.view', 'hris.attendance.view', 'hris.leave.view', 'hris.permit.view', 'hris.overtime.view', 'hris.payroll.view', 'hris.master_data.view', 'hris.scheduling.view', ...$lead, ...$cashAdvance, 'asset.view'];
        $defaults = [
            'HR Admin' => [...$hr, ...$cashAdvance, 'report.organization.view', 'report.attendance.view', 'report.requests.view', 'report.payroll.view', 'chat.broadcast'],
            'Finance' => [...$accounting, 'hris.payroll.view', ...$cashAdvance, 'asset.view', 'asset.depreciation', 'report.payroll.view'],
            'Warehouse' => ['asset.view', 'asset.manage', 'asset.settings'],
            'Atasan' => [...$lead, ...array_slice(EmployeeRequestAccess::TEAM_PERMISSIONS, 0, 3)],
            'Karyawan' => [],
            'CEO' => [...$viewAll, 'approval.override', 'report.organization.view', 'report.attendance.view', 'report.requests.view', 'report.payroll.view', 'chat.broadcast'],
            'CFO' => [...$accountingViewOnly, 'hris.employee.view', 'hris.payroll.view', ...$cashAdvance, 'asset.view', 'asset.depreciation', 'approval.override', 'report.organization.view', 'report.requests.view', 'report.payroll.view', 'chat.broadcast'],
            'CTO' => ['hris.employee.view', 'hris.attendance.view', 'asset.view', 'approval.override', 'report.organization.view', 'report.attendance.view', 'chat.broadcast'],
            'Scanner Gudang' => [],
            ...ProjectAccess::ROLES,
        ];

        Role::findOrCreate('Super Admin', 'web')->syncPermissions($all);
        foreach ($defaults as $name => $permissions) {
            $permissions = collect($permissions)->flatMap(fn (string $permission) => AssetAccess::LEGACY[$permission] ?? [$permission])
                ->merge(array_keys(AssetAccess::OWN))->all();
            if (in_array($name, ['Atasan', 'Warehouse'], true) || in_array('approval.override', $permissions, true)) {
                $permissions[] = 'asset.requests.approve';
            }
            if ($name === 'Atasan') {
                $permissions[] = 'asset.requests.view_team';
            }
            if (in_array($name, ['HR Admin', 'Finance', 'Warehouse', 'CEO', 'CFO', 'CTO'], true)) {
                $permissions[] = 'project.view';
            }
            if (in_array($name, ['CEO', 'CTO'], true)) {
                array_push($permissions, ...$projects);
            }
            if (in_array($name, ['CEO', 'CTO', 'CFO', 'Finance'], true)) {
                $permissions[] = 'project.documents.view';
                array_push($permissions, ...$amounts);
            }
            if ($name === 'Warehouse') {
                array_push($permissions, 'inventory.amounts.view', 'asset.amounts.view');
            }
            $inventoryPerms = match ($name) {
                'Warehouse' => ['inventory.view', 'inventory.master.view', 'inventory.master.manage', 'inventory.transactions.view', 'inventory.transactions.manage', 'inventory.requests.view', 'inventory.requests.create', 'inventory.requests.approve', 'inventory.reports.view', 'inventory.settings.manage', 'inventory.scanner.use', 'inventory.scanner.approve'],
                'Finance', 'CEO', 'CFO', 'CTO' => ['inventory.view', 'inventory.master.view', 'inventory.transactions.view', 'inventory.requests.view', 'inventory.requests.approve', 'inventory.reports.view', 'inventory.scanner.approve'],
                'Atasan' => ['inventory.view', 'inventory.master.view', 'inventory.requests.view', 'inventory.requests.create', 'inventory.requests.approve', 'inventory.reports.view'],
                'HR Admin' => ['inventory.view', 'inventory.requests.view', 'inventory.requests.create'],
                'Karyawan' => ['inventory.view', 'inventory.requests.view', 'inventory.requests.create'],
                'Scanner Gudang' => ['inventory.view', 'inventory.scanner.use'],
                default => [],
            };
            $permissions = array_values(array_unique([...$permissions, ...$inventoryPerms]));
            foreach (isset(ProjectAccess::ROLES[$name]) ? [] : ProjectAccess::GRANTED_WITH as $permission => $holders) {
                if (array_intersect($holders, $permissions) !== [] && ! in_array($permission, $permissions, true)) {
                    $permissions[] = $permission;
                }
            }
            $role = Role::findOrCreate($name, 'web');
            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions);
            } elseif ($new = array_values(array_intersect($added, $permissions))) {
                $role->givePermissionTo($new);
            }
        }
    }
}
