<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoAccountSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\HrisReferenceSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DemoAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_test_employee_per_role_can_sign_in_and_is_cleared_with_the_demo_data(): void
    {
        $this->seed([RoleSeeder::class, HrisReferenceSeeder::class]);
        $this->seed(DemoAccountSeeder::class);
        $this->seed(DemoAccountSeeder::class);

        $this->assertSame(8, Employee::where('employee_number', 'like', 'UJI-%')->count());
        foreach (DemoAccountSeeder::ACCOUNTS as $username => [$number, , $role]) {
            $user = User::where('username', $username)->firstOrFail();
            $this->assertSame([$role], $user->getRoleNames()->all());
            $this->assertSame($number, $user->employee->employee_number);
        }
        $this->assertTrue(User::where('username', 'admin.demo')->firstOrFail()->hasRole('Super Admin'));
        $this->assertSame('Uji Atasan', Employee::where('employee_number', 'UJI-08')->firstOrFail()->manager->full_name);

        Volt::test('pages.auth.login')->set('form.username', 'karyawan.demo')->set('form.password', DemoSeeder::PASSWORD)->call('login')->assertHasNoErrors();
        $this->assertTrue(auth()->user()->hasRole('Karyawan'));
        auth()->logout();

        $this->artisan('demo:clear')->assertSuccessful();
        $this->assertSame(0, Employee::withTrashed()->where('employee_number', 'like', 'UJI-%')->count());
    }
}
