<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * HR creates the login and resets the password. The role is set here only by people who manage
 * access (Super Admin or a role it appointed); anyone else keeps the current role, and a new
 * account starts as Karyawan, or Atasan when the person already leads a team.
 */
class HrisEmployeeAccountController extends Controller
{
    public function __invoke(Request $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('manageAccount', $employee);
        $account = $employee->user;
        $assignable = AccessController::assignableRoles($request->user());
        $setsRole = self::setsRole($request->user(), $account, $assignable);
        $data = $request->validate([
            'username' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users')->ignore($account)],
            'account_email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($account)],
            'role' => $setsRole ? ['required', Rule::in($assignable->all())] : ['prohibited'],
            'password' => ['nullable', 'string', Password::min(EmployeeAccounts::MIN_PASSWORD)->letters()->numbers()],
        ], [
            'username.regex' => 'Username hanya boleh berisi huruf kecil, angka, titik, garis bawah, dan strip.',
            'role.in' => 'Role ini hanya bisa diberikan oleh Super Admin.',
            'role.prohibited' => 'Role diatur Super Admin atau pimpinan yang ditunjuk.',
        ]);

        if ($setsRole && $account?->is($request->user()) && ! $account->hasRole($data['role'])) {
            throw ValidationException::withMessages(['role' => 'Anda tidak bisa mengubah role akun sendiri.']);
        }

        DB::transaction(function () use ($employee, $account, $data, $setsRole) {
            $user = $account ?? new User;
            $user->fill(['name' => $employee->full_name, 'username' => $data['username'], 'email' => $data['account_email']]);
            if (! $account && empty($data['password'])) {
                $data['password'] = $employee->employee_number;
            }
            if (! empty($data['password'])) {
                $user->password = $data['password'];
                if ($user->exists) {
                    DB::table('employee_api_tokens')->where('user_id', $user->id)->delete();
                }
            }
            $user->save();
            if ($setsRole) {
                $user->syncRoles([$data['role']]);
            } elseif (! $account) {
                $user->syncRoles([$employee->subordinates()->exists() ? 'Atasan' : 'Karyawan']);
            }
            $employee->update(['user_id' => $user->id]);
        });

        return redirect()->route('hris.employees.show', ['employee' => $employee, 'tab' => 'account'])
            ->with('status', $account ? 'Akun diperbarui.' : 'Akun login dibuat. Sampaikan username dan kata sandinya ke karyawan.');
    }

    /**
     * Whether this person may pick the role on the account form.
     *
     * @param  Collection<int, string>  $assignable
     */
    public static function setsRole(User $actor, ?User $account, Collection $assignable): bool
    {
        return $actor->can(AccessController::MANAGE) && (! $account || $account->getRoleNames()->diff($assignable)->isEmpty());
    }
}
