<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class EmployeeRequestAccess
{
    public const TEAM_PERMISSIONS = ['hris.leave.view_team', 'hris.permit.view_team', 'hris.overtime.view_team', 'hris.cash_advance.view_team'];

    private const TEAM_RECORD_TYPES = ['leave', 'permit', 'overtime'];

    public static function canView(User $user, string $type): bool
    {
        return $user->canAny(["hris.{$type}.view", "hris.{$type}.view_team"]);
    }

    /** @return list<int>|null Null represents company-wide access. */
    public function visibleIds(User $user, string $type): ?array
    {
        if ($user->can("hris.{$type}.view")) {
            return null;
        }

        return $user->can("hris.{$type}.view_team") ? $this->teamAndSelf($user) : [];
    }

    public function canViewEmployee(User $user, string $type, int $employeeId): bool
    {
        $ids = $this->visibleIds($user, $type);

        return $ids === null || in_array($employeeId, $ids, true);
    }

    public function recordableEmployees(User $user, string $type): Builder
    {
        $ids = $this->recordableIds($user, $type);

        return Employee::where('employment_status', 'active')
            ->when($ids !== null, fn (Builder $query) => $query->whereKey($ids));
    }

    /** @return list<int>|null */
    public function recordableIds(User $user, string $type): ?array
    {
        $isTeamType = in_array($type, self::TEAM_RECORD_TYPES, true);
        if ($user->can('hris.attendance.manage') && $user->can("hris.{$type}.view")
            && (! $isTeamType || ! $user->hasRole('Atasan') || $user->can('superuser'))) {
            return null;
        }

        return $isTeamType && $user->can('hris.team.view') && self::canView($user, $type)
            ? $this->teamAndSelf($user) : [];
    }

    /** @return list<int> */
    private function teamAndSelf(User $user): array
    {
        $employee = $user->employee;

        return $employee ? [$employee->id, ...$employee->teamIds()] : [];
    }
}
