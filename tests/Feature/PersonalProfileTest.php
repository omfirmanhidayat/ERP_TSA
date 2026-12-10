<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PersonalProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_and_android_can_update_only_the_signed_in_employees_personal_details(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create()->assignRole('Karyawan');
        $employee = Employee::create([
            'user_id' => $user->id, 'employee_number' => 'UJI-PROFIL', 'full_name' => 'Rani Uji', 'employment_status' => 'active',
            'employment_type' => 'permanent', 'join_date' => today()->subYear(), 'birth_date' => '1996-04-15', 'bank_account_number' => '123456789',
        ]);
        $other = Employee::create([
            'employee_number' => 'UJI-LAIN', 'full_name' => 'Karyawan Lain', 'employment_status' => 'active',
            'employment_type' => 'permanent', 'join_date' => today()->subYear(),
        ]);

        $this->actingAs($user)->get(route('hris.me.profile'))->assertOk()->assertSee('Nama panggilan')->assertDontSee('1996-04-15');
        $this->get(route('hris.employees.show', $employee))->assertOk()->assertDontSee('15 April 1996');
        $this->put(route('hris.me.profile.update'), ['birth_date' => '1999-01-01', 'bank_account_number' => '222222222'])->assertSessionHasErrors(['birth_date', 'bank_account_number']);
        $this->put(route('hris.me.profile.update'), [
            'preferred_name' => 'Rani', 'phone' => '+62 812-3456-7890', 'address' => 'Jl. Uji nomor 7', 'email' => 'Rani@Example.com', 'gender' => 'female',
            'employee_id' => $other->id, 'full_name' => 'Nama palsu',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'full_name' => 'Rani Uji', 'preferred_name' => 'Rani',
            'phone' => '081234567890', 'email' => 'rani@example.com', 'bank_account_number' => '123456789']);
        $this->assertNull($other->fresh()->phone);
        $this->assertNotSame($user->fresh()->email, $employee->fresh()->email);

        $token = $this->postJson('/api/mobile/login', ['username' => $user->username, 'password' => 'password'])->assertOk()->json('access_token');
        $this->withToken($token)->postJson('/api/mobile/profile', ['email' => 'keliru', 'birth_date' => '1999-01-01'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/mobile/profile', ['phone' => null, 'address' => 'Alamat Android Uji'])
            ->assertOk()->assertJsonPath('data.employee.address', 'Alamat Android Uji')->assertJsonPath('data.employee.phone', null);
        $this->assertSame('1996-04-15', $employee->fresh()->birth_date->toDateString());
    }
}
