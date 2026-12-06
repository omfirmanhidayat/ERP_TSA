<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthenticationUsernameTest extends TestCase
{
    use RefreshDatabase;

    public function test_username_login_and_invalid_password(): void
    {
        $this->withoutVite();
        User::factory()->create(['username' => 'firman', 'password' => 'password']);

        Volt::test('pages.auth.login')->set('form.username', 'firman')->set('form.password', 'wrong')->call('login')->assertHasErrors('form.username');
        $this->assertGuest();
        Volt::test('pages.auth.login')->set('form.username', 'firman')->set('form.password', 'password')->call('login')->assertHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_roles_and_admin_seeding_are_repeatable(): void
    {
        config(['admin' => ['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@example.com', 'password' => 'Strong!Password123']]);
        $this->seed(RoleSeeder::class);
        $this->seed(AdminSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(AdminSeeder::class);

        $this->assertSame(1, User::where('username', 'admin')->count());
        $this->assertTrue(User::where('username', 'admin')->firstOrFail()->hasRole('Super Admin'));
        $this->assertCount(17, Role::findByName('HR Admin')->permissions);
    }

    public function test_registration_is_not_public(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
