<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('hris.employee.view') || $user->can('hris.team.view');
    }

    public function view(User $user, Employee $employee): bool
    {
        return $user->can('hris.employee.view') || $this->isSelf($user, $employee) || $this->leads($user, $employee);
    }

    /** NIK, tax, BPJS, bank account and home address: HR and the employee only. */
    public function viewPrivate(User $user, Employee $employee): bool
    {
        return $user->can('hris.employee.view') || $this->isSelf($user, $employee);
    }

    public function create(User $user): bool
    {
        return $user->can('hris.employee.manage');
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->can('hris.employee.manage');
    }

    /** Holders of hris.employee.delete (the Super Admin by default). Nobody deletes their own record, and only a Super Admin deletes a Super Admin's. */
    public function delete(User $user, Employee $employee): bool
    {
        return $user->can('hris.employee.delete') && ! $this->isSelf($user, $employee)
            && (! $employee->user?->hasRole('Super Admin') || $user->hasRole('Super Admin'));
    }

    public function viewAttendance(User $user, Employee $employee): bool
    {
        return $user->can('hris.attendance.view') || $this->isSelf($user, $employee) || $this->leads($user, $employee);
    }

    /** Accounts of Super Admins can only be changed by another Super Admin. */
    public function manageAccount(User $user, Employee $employee): bool
    {
        return $user->can('hris.employee.manage')
            && (! $employee->user?->hasRole('Super Admin') || $user->hasRole('Super Admin'));
    }

    private function isSelf(User $user, Employee $employee): bool
    {
        return $employee->user_id !== null && (int) $employee->user_id === (int) $user->id;
    }

    private function leads(User $user, Employee $employee): bool
    {
        return $user->can('hris.team.view') && $user->employee
            && in_array($employee->id, $user->employee->teamIds(), true);
    }
}
