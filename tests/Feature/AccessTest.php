<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-05 10:00:00');
        $this->seed(DemoSeeder::class);
    }

    public function test_only_the_super_admin_and_appointed_leaders_open_the_access_page(): void
    {
        $this->actingAs($this->user('admin.demo'))->get(route('access.index', ['module' => 'access']))->assertOk()->assertSee('Atur role &amp; akses', false)->assertSee('CEO');
        $this->actingAs($this->user('admin.demo'))->get(route('access.index', ['tab' => 'accounts']))->assertOk()
            ->assertSee('warehouse.demo')->assertSee('Portal superuser');
        $this->get(route('hris.index'))->assertOk()->assertDontSee(route('access.index'), false);
        $this->get('/settings/access?tab=accounts')->assertRedirect(route('access.index', ['tab' => 'accounts']));
        foreach (['hr.demo', 'finance.demo', 'karyawan.demo'] as $username) {
            $this->actingAs($this->user($username))->get(route('access.index'))->assertForbidden();
        }

        $cfo = $this->user('finance.demo');
        $this->actingAs($this->user('admin.demo'))->put(route('access.accounts.update', $cfo), ['roles' => ['CFO']])->assertSessionHasNoErrors();
        $this->assertSame(['CFO'], $cfo->fresh()->getRoleNames()->all());
        $this->actingAs($cfo->fresh())->get(route('access.index'))->assertForbidden();

        $grid = $this->grid();
        $grid[Role::findByName('CFO')->id][] = 'access.manage';
        $this->actingAs($this->user('admin.demo'))->put(route('access.permissions'), ['permissions' => $grid])->assertSessionHasNoErrors();
        $this->actingAs($cfo->fresh())->get(route('access.index'))->assertOk()->assertSee('Portal superuser');
        $this->get(route('superuser.database.index'))->assertForbidden();
    }

    public function test_an_appointed_leader_cannot_hand_out_the_power_to_appoint(): void
    {
        $cfo = $this->user('finance.demo');
        $cfo->syncRoles(['CFO']);
        Role::findByName('CFO')->givePermissionTo('access.manage');
        $warehouse = Role::findByName('Warehouse');
        $karyawan = $this->user('karyawan.demo');

        $grid = $this->grid();
        $grid[$warehouse->id] = ['asset.view', 'access.manage'];
        $grid[Role::findByName('CFO')->id] = [];
        $this->actingAs($cfo)->put(route('access.permissions'), ['permissions' => $grid])->assertSessionHasNoErrors();
        $this->assertSame(['asset.view'], $warehouse->fresh()->permissions->pluck('name')->all());
        $this->assertTrue(Role::findByName('CFO')->hasPermissionTo('access.manage'));

        $this->actingAs($cfo)->put(route('access.accounts.update', $karyawan), ['roles' => ['Super Admin']])->assertSessionHasErrors('roles');
        $this->actingAs($cfo)->put(route('access.accounts.update', $karyawan), ['roles' => ['CFO']])->assertSessionHasErrors('roles');
        $this->actingAs($cfo)->put(route('access.accounts.update', $this->user('admin.demo')), ['roles' => []])->assertSessionHasErrors('roles');
        $this->actingAs($cfo)->put(route('access.accounts.update', $karyawan), ['roles' => ['Warehouse']])->assertSessionHasNoErrors();
        $this->actingAs($cfo)->put(route('access.accounts.update', $karyawan), ['roles' => []])->assertSessionHasNoErrors();
        $this->assertSame([], $karyawan->fresh()->getRoleNames()->all());
        $this->actingAs($cfo)->put(route('access.accounts.update', $cfo), ['roles' => []])->assertForbidden();
    }

    public function test_roles_can_be_added_renamed_and_removed_but_built_in_ones_stay(): void
    {
        $this->actingAs($this->user('admin.demo'));
        $this->post(route('access.roles.store'), ['name' => 'Kepala Cabang'])->assertSessionHasNoErrors();
        $role = Role::findByName('Kepala Cabang');
        $this->put(route('access.roles.update', $role), ['name' => 'Kepala Area'])->assertSessionHasNoErrors();
        $this->assertSame('Kepala Area', $role->fresh()->name);
        $this->delete(route('access.roles.destroy', Role::findByName('HR Admin')))->assertForbidden();
        $this->delete(route('access.roles.destroy', $role))->assertSessionHasNoErrors();
        $this->assertNull(Role::where('name', 'Kepala Area')->first());
    }

    public function test_saving_a_module_tab_preserves_permissions_in_other_modules(): void
    {
        $this->actingAs($this->user('admin.demo'));
        $finance = Role::findByName('Finance');
        $this->get(route('access.index', ['module' => 'project']))->assertOk()
            ->assertSee('Lihat kontrak &amp; dokumen', false)->assertSee('Setujui opname')->assertSee('Project: dana lapangan')->assertDontSee('Kelola seluruh Accounting');
        $this->get(route('access.index', ['module' => 'accounting']))->assertOk()
            ->assertSee('Kelola Petty Cash')->assertSee('Lihat Financial Reports')->assertSee('Kelola seluruh Accounting');

        $this->put(route('access.permissions'), [
            'module' => 'project',
            'permissions' => [$finance->id => ['accounting.view']],
        ])->assertSessionHasErrors('permissions.'.$finance->id.'.0');

        $this->put(route('access.permissions'), [
            'module' => 'project',
            'permissions' => [$finance->id => ['project.view']],
        ])->assertRedirect(route('access.index', ['module' => 'project']));

        $this->assertTrue($finance->fresh()->hasPermissionTo('accounting.view'));
        $this->assertTrue($finance->fresh()->hasPermissionTo('project.view'));
        $this->assertFalse($finance->fresh()->hasPermissionTo('project.documents.view'));
    }

    public function test_hr_creates_accounts_but_cannot_pick_the_role(): void
    {
        $employee = Employee::whereNull('user_id')->first();
        $this->actingAs($this->user('hr.demo'));
        $this->get(route('hris.employees.show', ['employee' => $employee, 'tab' => 'account']))->assertOk()->assertDontSee('Role diatur Super Admin')->assertDontSee('name="role"', false);

        $form = ['username' => 'akun.baru', 'account_email' => 'akun.baru@example.test', 'password' => 'Rahasia123'];
        $this->put(route('hris.employees.account', $employee), $form + ['role' => 'HR Admin'])->assertSessionHasErrors('role');
        $this->put(route('hris.employees.account', $employee), $form)->assertSessionHasNoErrors();
        $this->assertSame(['Karyawan'], User::firstWhere('username', 'akun.baru')->getRoleNames()->all());
    }

    public function test_the_web_password_change_checks_the_current_one(): void
    {
        $user = $this->user('karyawan.demo');
        $this->actingAs($user)->get(route('account.password'))->assertOk();
        $this->put(route('account.password.update'), ['current_password' => 'salah', 'password' => 'BaruSekali1', 'password_confirmation' => 'BaruSekali1'])->assertSessionHasErrors('current_password');
        $this->put(route('account.password.update'), ['current_password' => DemoSeeder::PASSWORD, 'password' => 'BaruSekali1', 'password_confirmation' => 'BaruSekali1'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('BaruSekali1', $user->fresh()->password));
    }

    /** @return array<int, list<string>> what every role has now, as the form would send it */
    private function grid(): array
    {
        return Role::with('permissions')->get()->mapWithKeys(fn (Role $role) => [$role->id => $role->permissions->pluck('name')->all()])->all();
    }

    private function user(string $username): User
    {
        return User::firstWhere('username', $username);
    }
}
