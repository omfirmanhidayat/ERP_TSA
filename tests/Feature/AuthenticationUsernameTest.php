<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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

    public function test_login_page_offers_sign_in_and_change_password(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['username' => 'firman', 'password' => 'password1']);

        $this->get('/login')->assertOk()->assertSee('Ganti password')->assertSee('login-tagline', false)->assertSee(route('branding.login-background', [], false), false);
        $this->get('/login?tab=password')->assertOk()->assertSee('Password saat ini');
        $this->get(route('branding.login-background'))->assertOk();

        $change = fn (string $old) => Volt::withQueryParams(['tab' => 'password'])->test('pages.auth.login')
            ->set('account', 'firman')->set('oldPassword', $old)->set('newPassword', 'BaruSekali9')->set('newPassword_confirmation', 'BaruSekali9')->call('changePassword');
        $change('salah123')->assertHasErrors('oldPassword');
        $change('password1')->assertHasNoErrors()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertTrue(Hash::check('BaruSekali9', $user->fresh()->password));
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
        $this->assertCount(21, Role::findByName('HR Admin')->permissions);
    }

    public function test_registration_is_not_public(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_authenticated_user_visiting_root_or_login_redirects_to_hris_without_loop(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $user = User::factory()->create(['username' => 'firman']);
        $this->actingAs($user);

        $this->get('/')->assertRedirect(route('hris.index'));
        $this->get('/login')->assertRedirect(route('hris.index'));
    }
}
