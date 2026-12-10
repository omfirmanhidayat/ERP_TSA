<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkSite;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
    }

    public function test_hr_adds_an_employee_with_an_account_that_can_log_in(): void
    {
        $site = WorkSite::firstOrFail();
        $this->post('/hris/employees', $this->data(['work_site_ids' => [$site->id]]))->assertSessionHasNoErrors();
        $employee = Employee::where('employee_number', 'TSA-0099')->firstOrFail();
        $this->assertTrue($employee->currentSites()->whereKey($site->id)->exists());

        $this->assertSame('tsa-0099', $employee->user->username);
        $this->get(route('hris.employees.show', ['employee' => $employee, 'tab' => 'account']))->assertSee('username tsa-0099, kata sandi sama dengan NIP (TSA-0099)');
        auth()->logout();

        Volt::test('pages.auth.login')->set('form.username', 'TSA-0099')->set('form.password', 'TSA-0099')->call('login')->assertHasNoErrors()->assertRedirect('/hris');
        $this->assertTrue(auth()->user()->hasRole('Karyawan'));
        $this->postJson('/api/mobile/login', ['username' => 'TSA-0099', 'password' => 'TSA-0099'])->assertOk();
    }

    public function test_the_username_follows_the_nip_and_passwords_need_six_characters(): void
    {
        $this->post('/hris/employees', $this->data())->assertSessionHasNoErrors();
        $employee = Employee::where('employee_number', 'TSA-0099')->firstOrFail();
        $this->put(route('hris.employees.update', $employee), $this->data(['employee_number' => 'TSA106']))->assertSessionHasNoErrors();
        $this->assertSame('tsa106', $employee->fresh()->user->username);
        $this->assertTrue(Hash::check('TSA-0099', $employee->fresh()->user->password));

        $this->put(route('hris.employees.account', $employee), ['username' => 'tsa106', 'account_email' => 'dewi@contoh.test', 'password' => 'Ab12'])->assertSessionHasErrors('password');
        $this->put(route('hris.employees.account', $employee), ['username' => 'tsa106', 'account_email' => 'dewi@contoh.test', 'password' => 'Ab1234'])->assertSessionHasNoErrors();

        $taken = Employee::whereNull('user_id')->where('employment_status', 'active')->firstOrFail();
        User::where('username', 'karyawan.demo')->update(['username' => strtolower($taken->employee_number)]);
        $this->artisan('hris:nip-accounts')->expectsOutputToContain('Dilewati (username sudah dipakai akun lain): '.$taken->employee_number)->assertSuccessful();
        $this->get(route('hris.employees.show', ['employee' => $taken, 'tab' => 'account']))->assertSee("Kosongkan untuk memakai NIP ({$taken->employee_number})");
        $this->put(route('hris.employees.account', $taken), ['username' => 'budi.tsa', 'account_email' => 'budi.tsa@contoh.test'])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check($taken->employee_number, $taken->fresh()->user->password));
    }

    public function test_existing_employees_get_logins_named_after_their_nip(): void
    {
        $withAccount = Employee::whereNotNull('user_id')->where('employment_status', 'active')->firstOrFail();
        $withoutAccount = Employee::whereNull('user_id')->where('employment_status', 'active')->firstOrFail();
        $tester = Employee::create(['employee_number' => 'UJI-99', 'full_name' => 'Uji Coba', 'organizational_unit_id' => $withoutAccount->organizational_unit_id, 'employment_type' => 'permanent', 'employment_status' => 'active', 'join_date' => today()]);

        $this->artisan('hris:nip-accounts')->assertSuccessful();
        $this->assertSame(strtolower($withoutAccount->employee_number), $withoutAccount->fresh()->user->username);
        $this->assertTrue(Hash::check($withoutAccount->employee_number, $withoutAccount->fresh()->user->password));
        $this->assertNotSame(strtolower($withAccount->employee_number), $withAccount->fresh()->user->username);
        $this->assertNull($tester->fresh()->user_id);
        $this->assertSame(0, Employee::whereNull('user_id')->where('employment_status', '!=', 'resigned')->where('employee_number', 'not like', 'UJI-%')->count());

        $this->artisan('hris:nip-accounts --reset-existing')->assertSuccessful();
        $this->assertSame(strtolower($withAccount->employee_number), $withAccount->fresh()->user->username);
        $this->assertTrue(Hash::check($withAccount->employee_number, $withAccount->fresh()->user->password));
    }

    public function test_invalid_employee_data_is_explained(): void
    {
        $this->post('/hris/employees', $this->data(['employee_number' => 'TSA-0001', 'employment_type' => 'contract', 'end_date' => null, 'full_name' => '']))
            ->assertSessionHasErrors(['employee_number', 'end_date', 'full_name']);
    }

    public function test_creating_employee_requires_core_details_and_manager_from_the_parent_position(): void
    {
        config(['project.selection_required' => true]);
        $project = Project::factory()->create();
        $position = Position::where('code', 'TEK-XL')->firstOrFail();
        $base = $this->data(['position_id' => $position->id, 'organizational_unit_id' => $position->organizational_unit_id ?? DB::table('organizational_units')->value('id')]);
        $missing = ['identity_number', 'manager_id', 'work_shift_id', 'work_site_ids', 'bank_name', 'bank_account_number', 'bank_account_name'];
        $this->post(route('hris.employees.store'), array_diff_key($base, array_flip($missing)))
            ->assertSessionHasErrors([...$missing, 'project_id']);
        $outside = Employee::where('position_id', Position::where('code', 'PM-FTTH')->value('id'))->firstOrFail();
        $this->post(route('hris.employees.store'), array_replace($base, ['manager_id' => $outside->id, 'project_id' => $project->id]))
            ->assertSessionHasErrors('manager_id');
        $manager = Employee::where('position_id', $position->parent_id)->where('employment_status', 'active')->firstOrFail();
        $this->post(route('hris.employees.store'), array_replace($base, ['manager_id' => $manager->id, 'project_id' => $project->id]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', ['employee_number' => 'TSA-0099', 'manager_id' => $manager->id, 'bank_account_name' => 'Dewi Kartika']);
    }

    public function test_a_manager_cannot_report_to_someone_on_their_own_team(): void
    {
        $leader = Employee::where('employee_number', 'TSA-0008')->firstOrFail();
        $member = Employee::where('employee_number', 'TSA-0012')->firstOrFail();

        $this->put(route('hris.employees.update', $leader), $this->data(['employee_number' => $leader->employee_number, 'manager_id' => $member->id]))
            ->assertSessionHasErrors('manager_id');
    }

    public function test_a_resigned_employee_loses_access_at_once(): void
    {
        $employee = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $employee->update(['employment_status' => 'resigned', 'end_date' => today()]);

        $this->actingAs($employee->user)->get('/hris/me')->assertRedirect('/login');
        $this->assertGuest();
        Volt::test('pages.auth.login')->set('form.username', 'karyawan.demo')->set('form.password', DemoSeeder::PASSWORD)->call('login')->assertHasErrors('form.username');
        $this->assertGuest();
    }

    public function test_the_super_admin_deletes_an_employee_and_keeps_their_history(): void
    {
        $leader = Employee::where('employee_number', 'TSA-0008')->firstOrFail();
        $member = $leader->subordinates()->firstOrFail();
        $this->get(route('hris.employees.show', $leader))->assertOk()->assertDontSee('Hapus karyawan');
        $this->delete(route('hris.employees.destroy', $leader))->assertForbidden();

        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail());
        $account = $leader->user;
        $request = DB::table('approval_requests')->value('id');
        DB::table('approval_actions')->insert(['approval_request_id' => $request, 'approver_id' => $account->id, 'step_order' => 9, 'action' => 'approved', 'acted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->get(route('access.index', ['tab' => 'accounts', 'q' => $account->username]))->assertSee(route('access.accounts.update', $account));
        $this->get(route('hris.employees.show', $leader))->assertOk()->assertSee('data-confirm-button="Hapus karyawan"', false);
        $this->delete(route('hris.employees.destroy', $leader))->assertRedirect(route('hris.employees.index'))->assertSessionHas('status');

        $this->assertSoftDeleted($leader);
        $this->assertModelMissing($account);
        $this->assertSame(0, DB::table('model_has_roles')->where('model_id', $account->id)->where('model_type', User::class)->count());
        $this->assertTrue(DB::table('approval_actions')->where('approval_request_id', $request)->where('step_order', 9)->whereNull('approver_id')->exists());
        $this->assertSame($leader->manager_id, $member->fresh()->manager_id);
        $this->assertSame('delete', ActivityLog::where('subject', $leader->full_name)->value('event'));
        $this->get(route('hris.employees.index'))->assertOk()->assertSee($leader->full_name.' dihapus')->assertDontSee('href="'.route('hris.employees.show', $leader).'"', false);
        $this->get(route('hris.employees.show', $leader))->assertNotFound();
        $this->get(route('access.index', ['tab' => 'accounts', 'q' => $account->username]))->assertDontSee(route('access.accounts.update', $account));

        auth()->logout();
        Volt::test('pages.auth.login')->set('form.username', 'atasan.demo')->set('form.password', DemoSeeder::PASSWORD)->call('login')->assertHasErrors('form.username');
        $this->assertGuest();
    }

    public function test_a_level_c_position_holds_one_person(): void
    {
        $ceo = Position::where('code', 'CEO')->firstOrFail();
        $holder = $ceo->holderOtherThan(null);
        $this->assertNotNull($holder);

        $this->get(route('hris.employees.create'))->assertOk()->assertSee('CEO · diisi '.$holder->full_name);
        $this->post('/hris/employees', $this->data(['position_id' => $ceo->id]))->assertSessionHasErrors(['position_id' => "Jabatan CEO sudah diisi {$holder->full_name}. Jabatan level C hanya untuk satu orang; pindahkan dulu pemegangnya bila ingin diganti."]);
        $this->get(route('hris.employees.edit', $holder))->assertOk()->assertDontSee('CEO · diisi');

        $this->post(route('hris.positions.store'), ['name' => 'Wakil CEO', 'rank' => 1, 'is_active' => 1])->assertSessionHasErrors('rank');
        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail());
        $this->post(route('hris.positions.store'), ['name' => 'Wakil CEO', 'rank' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
    }

    public function test_a_new_employee_number_continues_the_latest_format(): void
    {
        $this->post('/hris/employees', $this->data(['employee_number' => 'tsa104']))->assertSessionHasNoErrors();
        $this->assertSame('TSA105', Employee::nextNumber());
        $this->get(route('hris.employees.create'))->assertOk()->assertSee('value="TSA105"', false);
    }

    public function test_personal_data_follows_indonesian_formats(): void
    {
        $this->post('/hris/employees', $this->data([
            'phone' => '+62 812-3456-7890', 'identity_number' => '3275 0919 0383 0005', 'tax_number' => '12.345.678.9-012.345', 'bpjs_health_number' => '0001234567890',
            'bpjs_employment_number' => '12345678901', 'bank_name' => 'BCA', 'bank_account_number' => '123 456 7890', 'email' => 'Dewi@Contoh.CO.ID',
            'address_street' => 'Jl. Mawar No. 5', 'address_rt' => '1', 'address_rw' => '2', 'address_village' => 'Jakasampurna', 'address_district' => 'Bekasi Barat',
            'address_city' => 'Kota Bekasi', 'address_province' => 'Jawa Barat', 'address_postal_code' => '17145',
        ]))->assertSessionHasNoErrors();
        $employee = Employee::where('employee_number', 'TSA-0099')->firstOrFail();
        $this->assertSame(['081234567890', '3275091903830005', '12.345.678.9-012.345', '1234567890', 'Dewi Kartika', 'dewi@contoh.co.id'], [
            $employee->phone, $employee->identity_number, $employee->tax_number, $employee->bank_account_number, $employee->bank_account_name, $employee->email,
        ]);
        $this->assertSame('Jl. Mawar No. 5, RT 001/RW 002, Kel. Jakasampurna, Kec. Bekasi Barat, Kota Bekasi, Jawa Barat 17145', $employee->address);
        $this->assertSame('Bekasi Barat', $employee->addressParts()['district']);

        $this->post('/hris/employees', $this->data([
            'employee_number' => 'TSA-0100', 'full_name' => 'Dewi 123', 'phone' => '021-555', 'identity_number' => '0012345678901234', 'bank_name' => 'Bank Antah',
            'bpjs_health_number' => '123', 'address_street' => 'Jl. Melati No. 9',
        ]))->assertSessionHasErrors(['full_name', 'phone', 'identity_number', 'bank_name', 'bpjs_health_number', 'address_city', 'address_province', 'address_postal_code']);
    }

    public function test_an_imported_address_stays_until_it_is_rewritten(): void
    {
        $employee = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $employee->update(['address' => 'KP.BOJONG 003/004 SATRIA JAYA, TAMBUN UTARA. Kab Bekasi', 'phone' => '+62 895-2673-0910']);
        $this->get(route('hris.employees.edit', $employee))->assertOk()->assertSee('Alamat lama belum terpisah');

        $this->put(route('hris.employees.update', $employee), $this->data([
            'employee_number' => $employee->employee_number, 'full_name' => $employee->full_name, 'position_id' => $employee->position_id,
            'manager_id' => $employee->manager_id, 'identity_number' => $employee->identity_number,
            'address_street' => $employee->address, 'phone' => $employee->phone,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(['KP.BOJONG 003/004 SATRIA JAYA, TAMBUN UTARA. Kab Bekasi', '089526730910'], [$employee->fresh()->address, $employee->fresh()->phone]);
    }

    public function test_roles_are_left_to_the_super_admin(): void
    {
        $member = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $own = auth()->user()->employee;

        $this->put(route('hris.employees.account', $member), ['username' => 'karyawan.demo', 'account_email' => $member->user->email, 'role' => 'Super Admin'])->assertSessionHasErrors('role');
        $this->put(route('hris.employees.account', $member), ['username' => 'karyawan.demo', 'account_email' => $member->user->email])->assertSessionHasNoErrors();
        $this->assertSame(['Karyawan'], $member->user->fresh()->getRoleNames()->all());

        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail());
        $this->put(route('hris.employees.account', $member), ['username' => 'karyawan.demo', 'account_email' => $member->user->email, 'role' => 'Atasan'])->assertSessionHasNoErrors();
        $this->assertSame(['Atasan'], $member->user->fresh()->getRoleNames()->all());
        $this->put(route('hris.employees.account', $own), ['username' => 'hr.demo', 'account_email' => $own->user->email, 'role' => 'Karyawan'])->assertSessionHasNoErrors();
    }

    public function test_demo_login_picker_is_hidden_outside_local(): void
    {
        auth()->logout();
        $this->get('/login')->assertOk()->assertDontSee('hr.demo');
    }

    public function test_demo_seeder_can_run_again_without_duplicates(): void
    {
        $this->seed(DemoSeeder::class);
        $this->assertSame(35, Employee::count());
        $this->assertSame(1, User::where('username', 'hr.demo')->count());
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function data(array $changes = []): array
    {
        $position = Position::where('code', 'ADM-WH')->firstOrFail();

        return [...['employee_number' => 'TSA-0099', 'full_name' => 'Dewi Kartika', 'position_id' => $position->id, 'employment_type' => 'permanent', 'employment_status' => 'active',
            'manager_id' => Employee::where('position_id', $position->parent_id)->where('employment_status', 'active')->value('id'),
            'organizational_unit_id' => $position->organizational_unit_id ?? DB::table('organizational_units')->value('id'),
            'work_shift_id' => DB::table('work_shifts')->value('id'), 'work_site_ids' => [WorkSite::where('is_active', true)->value('id')],
            'identity_number' => '3275999900000099', 'bank_name' => 'BCA', 'bank_account_number' => '1234567890', 'bank_account_name' => 'Dewi Kartika',
            'join_date' => today()->toDateString()], ...$changes];
    }
}
