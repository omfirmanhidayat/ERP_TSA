<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Models\WorkSite;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WorkSiteAccessTest extends TestCase
{
    use RefreshDatabase;

    private WorkSite $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        $this->site = WorkSite::create(['code' => 'UJI-1', 'name' => 'Depok Uji', 'latitude' => -6.4, 'longitude' => 106.8, 'geofence_radius_meters' => 200, 'is_active' => true]);
    }

    public function test_lokasi_kerja_is_its_own_permission_on_the_role_page(): void
    {
        $admin = User::where('username', 'admin.demo')->firstOrFail();
        $this->actingAs($admin)->get(route('access.index'))->assertOk()->assertSee('hris.work_sites.manage');
        $this->assertTrue(Role::findByName('HR Admin')->hasPermissionTo('hris.work_sites.manage'));

        $grid = Role::with('permissions')->where('name', '!=', 'Super Admin')->get()
            ->mapWithKeys(fn (Role $role) => [$role->id => $role->permissions->pluck('name')
                ->reject(fn (string $name) => $role->name === 'HR Admin' && $name === 'hris.work_sites.manage')->values()->all()])->all();
        $this->put(route('access.permissions'), ['permissions' => $grid])->assertSessionHasNoErrors();

        $hr = User::where('username', 'hr.demo')->firstOrFail();
        $this->actingAs($hr->fresh())->get(route('hris.work-sites.index'))->assertForbidden();
        $this->get(route('hris.work-shifts.index'))->assertOk()->assertDontSee(route('hris.work-sites.index'));
    }

    public function test_the_checklist_releases_unchecked_employees_without_opening_them(): void
    {
        [$stays, $goes, $joins] = Employee::where('employment_status', 'active')->orderBy('id')->take(3)->get()->all();
        DB::table('employee_work_sites')->whereIn('employee_id', [$stays->id, $goes->id, $joins->id])->delete();
        $other = WorkSite::create(['code' => 'UJI-2', 'name' => 'Cabang Uji', 'latitude' => -6.6, 'longitude' => 106.8, 'geofence_radius_meters' => 200, 'is_active' => true]);
        foreach ([$stays, $goes] as $employee) {
            DB::table('employee_work_sites')->insert(['employee_id' => $employee->id, 'work_site_id' => $this->site->id, 'effective_from' => today()->subMonth()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('employee_work_sites')->insert(['employee_id' => $goes->id, 'work_site_id' => $other->id, 'effective_from' => today()->subMonth()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail())
            ->get(route('hris.work-sites.index'))->assertOk()->assertSee('hapus centang untuk melepas');

        $this->post(route('hris.work-sites.assign', $this->site->id), ['employee_ids' => [$stays->id, $joins->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('status', '1 karyawan ditugaskan ke Depok Uji, 1 karyawan dilepas dari Depok Uji.');

        $this->assertEqualsCanonicalizing([$stays->id, $joins->id], $this->site->currentEmployees()->pluck('employees.id')->all());
        $this->assertSame(['Cabang Uji'], $goes->currentSites()->pluck('name')->all());
        $this->assertSame(today()->subDay()->toDateString(), substr((string) DB::table('employee_work_sites')->where('employee_id', $goes->id)->where('work_site_id', $this->site->id)->value('effective_until'), 0, 10));
    }

    public function test_unchecking_everyone_empties_the_site_and_says_who_cannot_check_in(): void
    {
        $employee = Employee::where('employment_status', 'active')->firstOrFail();
        DB::table('employee_work_sites')->where('employee_id', $employee->id)->delete();
        DB::table('employee_work_sites')->insert(['employee_id' => $employee->id, 'work_site_id' => $this->site->id, 'effective_from' => today()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(User::where('username', 'admin.demo')->firstOrFail())
            ->post(route('hris.work-sites.assign', $this->site->id), [])
            ->assertSessionHas('status', '1 karyawan dilepas dari Depok Uji. 1 di antaranya belum punya lokasi lain, jadi belum bisa absen.');
        $this->assertFalse(DB::table('employee_work_sites')->where('employee_id', $employee->id)->where('work_site_id', $this->site->id)->exists());

        $this->post(route('hris.work-sites.assign', $this->site->id), [])->assertSessionHas('status', 'Tidak ada perubahan di Depok Uji.');
    }
}
