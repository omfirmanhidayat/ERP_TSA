<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeRequests;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SimulationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_employees_get_attendance_and_requests_that_can_be_replaced_and_removed(): void
    {
        $this->travelTo('2026-12-05 19:00:00');
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        Employee::where('email', 'like', '%'.DemoSeeder::DOMAIN)->get()->each(fn (Employee $employee) => $employee->update(['email' => str_replace(DemoSeeder::DOMAIN, '@contoh.id', $employee->email)]));
        $own = DB::table('attendance_records')->count();
        $ownLeave = DB::table('leave_requests')->count();

        $this->seed(SimulationSeeder::class);
        $simulated = DB::table('attendance_records')->where('source', SimulationSeeder::SOURCE)->count();
        $this->assertGreaterThan(0, $simulated);
        $this->assertSame($own, DB::table('attendance_records')->where('source', '!=', SimulationSeeder::SOURCE)->count());
        $this->assertSame($ownLeave + 10, DB::table('leave_requests')->count());
        $this->assertSame(['approved', 'pending', 'rejected'], DB::table('cash_advance_requests')->where('request_number', 'like', '%SIM%')->distinct()->orderBy('status')->pluck('status')->all());
        $this->assertSame(3, DB::table('attendance_corrections')->whereIn('id', json_decode(Storage::disk('local')->get(SimulationSeeder::MANIFEST), true)['corrections'])->count());
        $this->assertTrue(app(EmployeeRequests::class)->pendingFor(User::where('username', 'admin.demo')->firstOrFail())->isNotEmpty());

        $this->seed(SimulationSeeder::class);
        $this->assertSame($simulated, DB::table('attendance_records')->where('source', SimulationSeeder::SOURCE)->count());
        $this->assertSame($ownLeave + 10, DB::table('leave_requests')->count());

        SimulationSeeder::clear();
        $this->assertSame(0, DB::table('attendance_records')->where('source', SimulationSeeder::SOURCE)->count());
        $this->assertSame($ownLeave, DB::table('leave_requests')->count());
        $this->assertSame(0, DB::table('cash_advance_requests')->where('request_number', 'like', '%SIM%')->count());
        $this->assertFalse(Storage::disk('local')->exists(SimulationSeeder::MANIFEST));
    }
}
