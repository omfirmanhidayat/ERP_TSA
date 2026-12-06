<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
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
    public function clear(bool $keepDemoAdmin = true): array
    {
        $employees = Employee::withTrashed()->where(fn ($query) => $query->where('email', 'like', '%'.DemoSeeder::DOMAIN)
            ->orWhereHas('user', fn ($user) => $user->where('email', 'like', '%'.DemoSeeder::DOMAIN)))->get(['id', 'employee_number', 'user_id']);
        $users = User::where('email', 'like', '%'.DemoSeeder::DOMAIN)->when($keepDemoAdmin, fn ($query) => $query->where('username', '!=', 'admin.demo'))->pluck('id');
        $ids = $employees->modelKeys();

        DB::transaction(function () use ($ids, $users) {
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
        });

        $numbers = $employees->pluck('employee_number')->all();
        $disk = Storage::disk('local');
        foreach ($disk->allDirectories() as $directory) {
            if (in_array(basename($directory), $numbers, true) && $disk->exists($directory)) {
                $disk->deleteDirectory($directory);
            }
        }

        return ['employees' => count($ids), 'accounts' => $users->count()];
    }
}
