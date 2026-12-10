<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes the people DemoSeeder made (accounts on the demo domain) and everything recorded for them:
 * attendance, requests, approvals, salaries, payslips and their files. Positions, locations, shifts,
 * holidays, payroll rules and the activity log stay. The demo Super Admin account stays unless asked,
 * so whoever is signed in with it is not locked out.
 */
class DemoDataCleaner
{
    private const REQUEST_TABLES = ['leave' => 'leave_requests', 'permit' => 'permit_requests', 'overtime' => 'overtime_records', 'cash_advance' => 'cash_advance_requests'];

    /** @return array{employees: int, accounts: int} */
    public function clear(bool $keepDemoAdmin = true, bool $protectLinkedData = false): array
    {
        [$employees, $users] = DB::transaction(function () use ($keepDemoAdmin, $protectLinkedData) {
            [$employees, $users] = $this->candidates($keepDemoAdmin, $protectLinkedData, lock: true);
            $ids = $employees->modelKeys();
            foreach (self::REQUEST_TABLES as $type => $table) {
                DB::table('approval_requests')->where('request_type', $type)->whereIn('request_id', DB::table($table)->whereIn('employee_id', $ids)->pluck('id'))->delete();
            }
            DB::table('approval_requests')->where('request_type', 'asset')->whereIn('request_id', DB::table('asset_requests')->whereIn('employee_id', $ids)->pluck('id'))->delete();
            $periods = DB::table('payroll_items')->whereIn('employee_id', $ids)->distinct()->pluck('payroll_period_id');
            DB::table('payroll_items')->whereIn('employee_id', $ids)->delete();
            DB::table('payroll_periods')->whereIn('id', $periods)->whereNotExists(fn ($query) => $query->from('payroll_items')->whereColumn('payroll_items.payroll_period_id', 'payroll_periods.id'))->delete();
            DB::table('employees')->whereIn('manager_id', $ids)->update(['manager_id' => null]);
            DB::table('employees')->whereIn('id', $ids)->delete();

            DB::table('approval_workflow_steps')->whereIn('actor', $users->map(fn (int $id) => "user:{$id}"))->delete();
            DB::table('notifications')->where('notifiable_type', (new User)->getMorphClass())->whereIn('notifiable_id', $users)->delete();
            DB::table('model_has_roles')->where('model_type', (new User)->getMorphClass())->whereIn('model_id', $users)->delete();
            DB::table('sessions')->whereIn('user_id', $users)->delete();
            DB::table('users')->whereIn('id', $users)->delete();

            return [$employees, $users];
        });

        $numbers = $employees->pluck('employee_number')->all();
        $disk = Storage::disk('local');
        foreach ($disk->allDirectories($protectLinkedData ? 'hris' : null) as $directory) {
            if (in_array(basename($directory), $numbers, true) && $disk->exists($directory)) {
                $disk->deleteDirectory($directory);
            }
        }

        return ['employees' => $employees->count(), 'accounts' => $users->count()];
    }

    public function preview(): array
    {
        [$allEmployees, $allUsers] = $this->candidates(false, false);
        [$safeEmployees, $safeUsers] = $this->candidates(true, true);

        return [$allEmployees->count() + $allUsers->count(), $safeEmployees->count() + $safeUsers->count()];
    }

    /** @return array{\Illuminate\Database\Eloquent\Collection, Collection} */
    private function candidates(bool $keepDemoAdmin, bool $protectLinkedData, bool $lock = false): array
    {
        $employees = Employee::withTrashed()
            ->where(fn ($query) => $query->where('email', 'like', '%'.DemoSeeder::DOMAIN)
                ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.DemoSeeder::DOMAIN)))
            ->when($lock, fn ($query) => $query->lockForUpdate())->get(['id', 'employee_number', 'user_id']);
        $users = User::where('email', 'like', '%'.DemoSeeder::DOMAIN)
            ->when($keepDemoAdmin, fn ($query) => $query->where('username', '!=', 'admin.demo'))
            ->when($lock, fn ($query) => $query->lockForUpdate())->pluck('id');
        if (! $protectLinkedData) {
            return [$employees, $users];
        }

        $protectedUsers = User::role('Super Admin')->pluck('id')->merge(
            $users->filter(fn (int $id) => DB::table('approval_workflow_steps')->where('actor', "user:{$id}")->exists()),
        )->merge(DB::table('accounting_journals')->where('is_simulation', false)->whereIn('posted_by', $users)->distinct()->pluck('posted_by'))
            ->merge(DB::table('asset_transactions')->where('is_demo', false)->whereIn('created_by', $users)->distinct()->pluck('created_by'));
        $references = [
            'asset_requests' => ['employee_id'],
            'assets' => ['assigned_employee_id'],
            'asset_branches' => ['pic_employee_id'],
            'asset_transactions' => ['employee_id'],
            'asset_transaction_lines' => ['employee_before_id', 'employee_after_id'],
            'project_bonus_entries' => ['employee_id'],
            'payroll_work_order_bonuses' => ['employee_id'],
            'payroll_work_order_team_members' => ['employee_id'],
            'payroll_work_order_entries' => ['employee_id'],
            'payroll_project_wo_entries' => ['employee_id'],
        ];
        $blocked = collect();
        foreach ($references as $table => $columns) {
            foreach ($columns as $column) {
                $blocked = $blocked->merge(DB::table($table)->whereIn($column, $employees->modelKeys())->distinct()->pluck($column));
            }
        }
        $blocked = $blocked->merge(DB::table('project_employee')->join('projects', 'projects.id', '=', 'project_employee.project_id')
            ->where('projects.is_demo', false)->whereIn('employee_id', $employees->modelKeys())->pluck('employee_id'));
        $employees = $employees->except($blocked->all())->reject(fn (Employee $employee) => $protectedUsers->contains($employee->user_id));
        do {
            $count = $employees->count();
            $managers = DB::table('employees')->whereIn('manager_id', $employees->modelKeys())
                ->whereNotIn('id', $employees->modelKeys())->pluck('manager_id');
            $employees = $employees->except($managers->all());
        } while ($count !== $employees->count());
        $remainingUsers = DB::table('employees')->whereIn('user_id', $users)->whereNotIn('id', $employees->modelKeys())->pluck('user_id');

        return [$employees, $users->diff($protectedUsers)->diff($remainingUsers)];
    }
}
