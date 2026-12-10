<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\Position;
use App\Models\User;
use App\Models\WorkShift;
use App\Models\WorkSite;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PositionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('username', 'hr.demo')->firstOrFail());
    }

    public function test_the_fifteen_positions_come_ranked_with_their_default_superiors(): void
    {
        $this->assertSame(15, Position::count());
        $this->assertSame('CEO', Position::ranked()->value('code'));
        $this->assertSame('OB', Position::ranked()->get()->last()->code);

        $parent = fn (string $code) => Position::where('code', $code)->firstOrFail()->parent?->code;
        $this->assertNull($parent('CEO'));
        $this->assertSame(['CEO', 'CEO', 'CEO'], [$parent('CFO'), $parent('CTO'), $parent('COO')]);
        $this->assertSame(['PM-FTTH', 'PM-XL', 'PM-NRO'], [$parent('TEK-FTTH'), $parent('TEK-XL'), $parent('ADM-NRO')]);
        $this->assertSame([1, 2, 3, 6], Position::whereIn('code', ['CEO', 'CFO', 'PM-XL', 'TEK-XL'])->orderBy('rank')->pluck('rank')->all());

        $this->get(route('hris.positions.index'))->assertOk()->assertSee('Project Manager FTTH')->assertSee('Office Boy');
    }

    public function test_hr_adds_and_renames_a_position_and_holders_follow(): void
    {
        $this->post(route('hris.positions.store'), ['name' => 'Supervisor Gudang', 'rank' => 4, 'parent_id' => Position::where('code', 'COO')->value('id'), 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $position = Position::where('name', 'Supervisor Gudang')->firstOrFail();
        $this->assertSame('SUPERVISOR-GUDANG', $position->code);
        $this->assertSame('Menambah jabatan', ActivityLog::latest('id')->value('description'));

        $teknisi = Position::where('code', 'TEK-XL')->firstOrFail();
        $this->put(route('hris.positions.update', $teknisi), ['name' => 'Teknisi Lapangan XL', 'rank' => 6, 'parent_id' => $teknisi->parent_id, 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Teknisi Lapangan XL'], Employee::where('position_id', $teknisi->id)->distinct()->pluck('job_title')->all());
        $this->assertSame('Mengubah jabatan', ActivityLog::latest('id')->value('description'));
    }

    public function test_positions_and_units_share_one_page_and_the_unit_follows_the_position(): void
    {
        $this->get(route('hris.positions.index', ['tab' => 'units']))->assertOk()->assertSee('Jabatan &amp; unit', false)->assertSee('Tambah unit');
        $this->post(route('hris.units.store'), ['code' => 'gudang', 'name' => 'Gudang', 'unit_type' => 'department', 'is_active' => '1'])
            ->assertRedirect(route('hris.positions.index', ['tab' => 'units']))->assertSessionHasNoErrors();
        $unit = OrganizationalUnit::where('code', 'GUDANG')->firstOrFail();
        $this->put(route('hris.units.update', $unit), ['code' => 'GUDANG', 'name' => 'Gudang & Logistik', 'unit_type' => 'division', 'parent_id' => $unit->id, 'is_active' => '1'])->assertSessionHasErrors('parent_id');

        $warehouse = Position::where('code', 'ADM-WH')->firstOrFail();
        $this->put(route('hris.positions.update', $warehouse), ['name' => $warehouse->name, 'rank' => $warehouse->rank, 'parent_id' => $warehouse->parent_id, 'organizational_unit_id' => $unit->id, 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->get(route('hris.positions.index'))->assertSee('Gudang');
        $this->get(route('hris.employees.create'))->assertSee('data-unit="'.$unit->id.'"', false);

        $data = ['employee_number' => 'TSA-0099', 'full_name' => 'Dewi Kartika', 'position_id' => $warehouse->id, 'employment_type' => 'permanent', 'employment_status' => 'active', 'join_date' => today()->toDateString(),
            'manager_id' => Employee::where('position_id', $warehouse->parent_id)->where('employment_status', 'active')->value('id'),
            'work_shift_id' => WorkShift::where('is_active', true)->value('id'), 'work_site_ids' => [WorkSite::where('is_active', true)->value('id')],
            'identity_number' => '3275999900000099', 'bank_name' => 'BCA', 'bank_account_number' => '1234567890', 'bank_account_name' => 'Dewi Kartika'];
        $other = OrganizationalUnit::where('id', '!=', $unit->id)->firstOrFail();
        $this->post(route('hris.employees.store'), $data + ['organizational_unit_id' => $other->id])
            ->assertSessionHasErrors(['organizational_unit_id' => "Jabatan {$warehouse->name} terdaftar di unit Gudang, bukan {$other->name}. Pilih unit Gudang, pilih jabatan yang ada di unit {$other->name}, atau ubah dulu unit jabatan {$warehouse->name} di Pengaturan › Jabatan & unit."]);
        $this->assertDatabaseMissing('employees', ['employee_number' => 'TSA-0099']);
        $this->post(route('hris.employees.store'), $data + ['organizational_unit_id' => $unit->id])->assertSessionHasNoErrors();
        $employee = Employee::where('employee_number', 'TSA-0099')->firstOrFail();
        $this->assertSame($unit->id, $employee->organizational_unit_id);

        $update = $data + ['organizational_unit_id' => $other->id];
        $this->put(route('hris.employees.update', $employee), $update)->assertSessionHasErrors('organizational_unit_id');
        $this->assertSame($unit->id, $employee->fresh()->organizational_unit_id);
        $this->put(route('hris.positions.update', $warehouse), ['name' => $warehouse->name, 'rank' => $warehouse->rank, 'parent_id' => $warehouse->parent_id, 'organizational_unit_id' => '', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->put(route('hris.employees.update', $employee), $update)->assertSessionHasNoErrors();
        $this->assertSame($other->id, $employee->fresh()->organizational_unit_id);
    }

    public function test_the_super_admin_deletes_an_empty_unit(): void
    {
        $busy = OrganizationalUnit::whereHas('employees', fn ($query) => $query->where('employment_status', 'active'))->firstOrFail();
        $empty = OrganizationalUnit::create(['code' => 'KOSONG', 'name' => 'Unit Kosong', 'unit_type' => 'team', 'parent_id' => $busy->id, 'is_active' => true]);
        $child = OrganizationalUnit::create(['code' => 'ANAK', 'name' => 'Sub Unit', 'unit_type' => 'team', 'parent_id' => $empty->id, 'is_active' => true]);
        $position = Position::where('code', 'OB')->firstOrFail();
        $position->update(['organizational_unit_id' => $empty->id]);

        $this->get(route('hris.positions.index', ['tab' => 'units']))->assertDontSee('Hapus Unit Kosong');
        $this->delete(route('hris.units.destroy', $empty))->assertForbidden();

        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail());
        $this->get(route('hris.positions.index', ['tab' => 'units']))->assertSee('aria-label="Hapus Unit Kosong"', false);
        $this->delete(route('hris.units.destroy', $busy))->assertSessionHasErrors('delete');
        $this->delete(route('hris.units.destroy', $empty))->assertRedirect(route('hris.positions.index', ['tab' => 'units']))->assertSessionHasNoErrors();

        $this->assertModelMissing($empty);
        $this->assertSame($busy->id, $child->fresh()->parent_id);
        $this->assertNull($position->fresh()->organizational_unit_id);
        $this->assertSame('Menghapus unit organisasi', ActivityLog::latest('id')->value('description'));
    }

    public function test_the_settings_menu_has_one_entry_for_positions_and_units(): void
    {
        $this->get(route('hris.positions.index'))->assertSee('Jabatan &amp; unit', false)->assertDontSee('>Unit organisasi</a>', false);
    }

    public function test_a_position_cannot_report_to_itself_or_below(): void
    {
        $ceo = Position::where('code', 'CEO')->firstOrFail();
        $this->put(route('hris.positions.update', $ceo), ['name' => 'CEO', 'rank' => 1, 'parent_id' => Position::where('code', 'TEK-FTTH')->value('id'), 'is_active' => '1'])
            ->assertSessionHasErrors('parent_id');
        $this->post(route('hris.positions.store'), ['name' => 'CEO', 'rank' => 1])->assertSessionHasErrors('name');
    }

    public function test_only_hr_settings_can_manage_positions(): void
    {
        $this->actingAs(User::where('username', 'karyawan.demo')->firstOrFail());
        $this->get(route('hris.positions.index'))->assertForbidden();
        $this->post(route('hris.positions.store'), ['name' => 'Jabatan Liar', 'rank' => 5])->assertForbidden();
        $this->assertFalse(Position::where('name', 'Jabatan Liar')->exists());
    }

    public function test_the_employee_form_picks_a_position_and_keeps_the_old_title_in_sight(): void
    {
        $this->get(route('hris.employees.create'))->assertOk()->assertSee('name="position_id"', false)->assertSee('Admin Warehouse');

        $employee = Employee::where('employee_number', 'TSA-0012')->firstOrFail();
        $employee->update(['position_id' => null, 'job_title' => 'Juru Ukur']);
        $this->get(route('hris.employees.edit', $employee))->assertOk()->assertSee('Jabatan lama: Juru Ukur');

        $inactive = Position::where('code', 'OB')->firstOrFail();
        $inactive->update(['is_active' => false]);
        $data = ['employee_number' => $employee->employee_number, 'full_name' => $employee->full_name, 'organizational_unit_id' => $employee->organizational_unit_id,
            'employment_type' => 'permanent', 'employment_status' => 'active', 'join_date' => $employee->join_date->toDateString()];
        $this->put(route('hris.employees.update', $employee), $data)->assertSessionHasErrors('position_id');
        $this->put(route('hris.employees.update', $employee), $data + ['position_id' => $inactive->id])->assertSessionHasErrors('position_id');
        $position = Position::where('code', 'TEK-FTTH')->firstOrFail();
        $manager = Employee::where('position_id', $position->parent_id)->where('employment_status', 'active')->firstOrFail();
        $this->put(route('hris.employees.update', $employee), $data + ['position_id' => $position->id, 'manager_id' => $manager->id])->assertSessionHasNoErrors();
        $this->assertSame('Teknisi FTTH', $employee->fresh()->job_title);
    }

    public function test_hr_sees_and_assigns_employees_without_a_site_or_shift(): void
    {
        $withoutSite = Employee::withoutSite()->get();
        $withoutShift = Employee::withoutShift()->get();
        $this->assertNotEmpty($withoutSite);
        $this->assertNotEmpty($withoutShift);

        $this->get(route('hris.work-sites.index'))->assertOk()->assertSee('belum punya lokasi kerja')->assertSee($withoutSite->first()->full_name);
        $this->get(route('hris.work-shifts.index'))->assertOk()->assertSee('belum punya jam kerja')->assertSee($withoutShift->first()->full_name);
        $this->get(route('hris.guide'))->assertOk()->assertSee('Tentukan lokasi kerja')->assertSee('Tentukan jam kerja');

        $this->post(route('hris.work-sites.assign-unplaced'), ['employee_ids' => $withoutSite->modelKeys()])->assertSessionHasErrors('work_site_id');
        $this->post(route('hris.work-sites.assign-unplaced'), ['work_site_id' => WorkSite::where('code', 'PKY')->value('id'), 'employee_ids' => $withoutSite->modelKeys()])
            ->assertSessionHasNoErrors();
        $this->post(route('hris.work-shifts.assign'), ['work_shift_id' => WorkShift::value('id'), 'employee_ids' => $withoutShift->modelKeys()])->assertSessionHasNoErrors();

        $this->assertSame(0, Employee::withoutSite()->count());
        $this->assertSame(0, Employee::withoutShift()->count());
        $this->assertSame('Menetapkan jam kerja karyawan', ActivityLog::latest('id')->value('description'));
        $this->get(route('hris.work-sites.index'))->assertOk()->assertDontSee('id="belum-ditugaskan"', false);
    }

    public function test_employees_see_the_guide_without_hr_links(): void
    {
        $this->actingAs(User::where('username', 'karyawan.demo')->firstOrFail());
        $this->get(route('hris.guide'))->assertOk()->assertDontSee('Belum punya lokasi');
    }
}
