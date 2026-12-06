<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'username', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /** HR has ended or suspended this person's employment. Super Admins are never locked out this way. */
    public function isDeactivated(): bool
    {
        $employee = $this->employee()->withTrashed()->first();

        return $employee !== null
            && ($employee->trashed() || $employee->employment_status !== 'active')
            && ! $this->hasRole('Super Admin');
    }

    /** The role to show beside the name: a job role such as Finance wins over the generic Atasan and Karyawan. */
    public function primaryRoleName(): ?string
    {
        return $this->roles->pluck('name')->sortBy(fn (string $name): int => in_array($name, ['Atasan', 'Karyawan'], true) ? 1 : 0)->first();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
