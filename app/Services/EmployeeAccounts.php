<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Logins named after the NIP: username is the NIP in lowercase (login accepts any case) and the first password is the
 * NIP exactly as written, so HR only has to tell people their NIP.
 */
class EmployeeAccounts
{
    /** Shortest password anyone may set; a six-character NIP such as TSA105 fits. */
    public const MIN_PASSWORD = 6;

    /** Accounts kept for trying out roles (UJI-…, TSA-TEST-…) keep their own usernames. */
    public static function isTestAccount(Employee $employee): bool
    {
        return str_starts_with($employee->employee_number, 'UJI-') || str_starts_with($employee->employee_number, 'TSA-TEST');
    }

    public static function usernameFor(string $employeeNumber): string
    {
        return Str::of($employeeNumber)->lower()->replace('/', '-')->replaceMatches('/[^a-z0-9._-]/', '')->toString();
    }

    /**
     * Creates the login for an employee without one. Returns null when the employee already has a login or the username
     * is taken by someone else.
     */
    public function create(Employee $employee): ?User
    {
        $username = self::usernameFor($employee->employee_number);
        if ($employee->user_id || $username === '' || User::where('username', $username)->exists()) {
            return null;
        }

        return DB::transaction(function () use ($employee, $username) {
            $user = User::create([
                'name' => $employee->full_name,
                'username' => $username,
                'email' => $this->emailFor($employee, $username),
                'password' => $employee->employee_number,
            ]);
            $user->syncRoles([$employee->subordinates()->exists() ? 'Atasan' : 'Karyawan']);
            $employee->update(['user_id' => $user->id]);

            return $user;
        });
    }

    /** Sets an existing login back to the NIP: username and password. Returns false when the username is taken. */
    public function reset(Employee $employee): bool
    {
        $user = $employee->user;
        $username = self::usernameFor($employee->employee_number);
        if (! $user || $username === '' || User::where('username', $username)->whereKeyNot($user->id)->exists()) {
            return false;
        }
        $user->forceFill(['username' => $username, 'password' => $employee->employee_number])->save();

        return true;
    }

    /** After the NIP changes, a username that followed the old NIP follows the new one. The password stays. */
    public function followNumber(Employee $employee, string $oldNumber): void
    {
        $user = $employee->user;
        $username = self::usernameFor($employee->employee_number);
        if ($user && $oldNumber !== $employee->employee_number && $user->username === self::usernameFor($oldNumber)
            && ! User::where('username', $username)->whereKeyNot($user->id)->exists()) {
            $user->update(['username' => $username]);
        }
    }

    /**
     * Gives every employee still working a login named after the NIP. Existing logins are set to the NIP only with
     * $resetExisting, so running it again never undoes passwords people chose.
     *
     * @return array{created: int, reset: int, skipped: list<string>}
     */
    public function syncAll(bool $resetExisting = false): array
    {
        $result = ['created' => 0, 'reset' => 0, 'skipped' => []];
        Employee::with('user')->where('employment_status', '!=', 'resigned')->orderBy('employee_number')->get()
            ->reject(fn (Employee $employee) => self::isTestAccount($employee))
            ->each(function (Employee $employee) use (&$result, $resetExisting) {
                if (! $employee->user) {
                    $this->create($employee) ? $result['created']++ : $result['skipped'][] = $employee->employee_number;
                } elseif ($resetExisting) {
                    $this->reset($employee) ? $result['reset']++ : $result['skipped'][] = $employee->employee_number;
                }
            });

        return $result;
    }

    /**
     * Deletes the login of an employee who is removed: role, app sign-ins, browser sessions and notifications go with it.
     * Approvals the person already decided stay in the history without a name. A Super Admin login is only unlinked,
     * so removing a person never locks everyone out.
     */
    public function remove(Employee $employee): bool
    {
        $user = $employee->user;
        if (! $user) {
            return false;
        }
        $employee->update(['user_id' => null]);
        if ($user->hasRole('Super Admin')) {
            return false;
        }
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->notifications()->delete();
        $user->roles()->detach();
        $user->permissions()->detach();
        $user->delete();

        return true;
    }

    /** The employee's own email when it is free, otherwise a placeholder that never receives mail. */
    private function emailFor(Employee $employee, string $username): string
    {
        $email = Str::lower((string) $employee->email);
        if ($email !== '' && ! User::where('email', $email)->exists()) {
            return $email;
        }

        return $username.'@karyawan.invalid';
    }
}
