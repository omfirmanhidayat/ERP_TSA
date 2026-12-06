<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $data = config('admin');
        $provided = array_filter($data, fn ($value) => $value !== null && $value !== '');

        if ($provided === []) {
            $this->command?->warn('Admin tidak dibuat: ADMIN_NAME, ADMIN_USERNAME, ADMIN_EMAIL dan ADMIN_PASSWORD belum diatur.');

            return;
        }

        Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', Password::min(12)->mixedCase()->numbers()->symbols()],
        ])->validate();

        $existing = User::where('username', $data['username'])->orWhere('email', $data['email'])->first();
        if ($existing) {
            if ($existing->username !== $data['username'] || $existing->email !== $data['email'] || ! $existing->hasRole('Super Admin')) {
                throw new RuntimeException('Identitas admin sudah digunakan; seeder tidak akan mengubah akun yang ada.');
            }

            return;
        }

        $user = User::create($data);
        $user->assignRole('Super Admin');
    }
}
