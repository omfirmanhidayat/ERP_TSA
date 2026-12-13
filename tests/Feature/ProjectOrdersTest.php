<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectType;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProjectOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    private function project(string $workflow): Project
    {
        return Project::factory()->create([
            'status' => 'active', 'starts_on' => '2026-12-01', 'code' => 'PRJ-'.strtoupper($workflow),
            'project_type_id' => ProjectType::factory()->create(['category' => $workflow])->id,
        ]);
    }

    /** @param  list<list<string>>  $rows */
    private function sheet(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'wo').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'inbox.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function technician(Project $project): array
    {
        $user = User::factory()->create()->assignRole('Teknisi Project');
        $employee = Employee::create(['user_id' => $user->id, 'employee_number' => 'TK-01', 'full_name' => 'Teknisi Satu', 'join_date' => '2026-01-01']);
        $project->employees()->attach($employee->id);

        return [$user, $employee];
    }

    public function test_billing_model_and_rate_card_are_kept_per_contract(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = $this->project('maintenance');

        $this->get(route('project.show', [$project, 'tab' => 'contract', 'section' => 'rates']))->assertOk()
            ->assertSee('Model tagih &amp; tarif', false)->assertSee('Gangguan kritis (massal)');
        $this->put(route('project.billing-terms.update', $project), ['billing_model' => 'flat_active'])->assertSessionHasErrors('flat_rate');
        $this->put(route('project.billing-terms.update', $project), ['billing_model' => 'flat_active', 'flat_rate' => '7.000', 'cutoff_day' => 25, 'payment_days' => 30])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'billing_model' => 'flat_active', 'flat_rate' => 7000, 'cutoff_day' => 25]);

        $this->post(route('project.rates.store', $project), ['code' => 'tkt-p1', 'name' => 'Gangguan kritis', 'kind' => 'ticket', 'price' => '150.000',
            'response_hours' => 1, 'resolution_hours' => 4, 'penalty_amount' => '50.000', 'required_photos' => ['before', 'after'], 'is_active' => 1])->assertSessionHasNoErrors();
        $rate = DB::table('project_rates')->first();
        $this->assertSame(['TKT-P1', 150000, '["before","after"]'], [$rate->code, (int) $rate->price, $rate->required_photos]);
        $this->post(route('project.rates.store', $project), ['code' => 'TKT-P1', 'name' => 'Lagi', 'kind' => 'ticket', 'price' => 1, 'is_active' => 1])->assertSessionHasErrors('code');

        $this->post(route('project.field-orders.store', $project), ['type' => 'maintenance', 'title' => 'LOS merah', 'priority' => 'low', 'project_rate_id' => $rate->id,
            'reported_at' => '2026-12-09T08:00', 'scheduled_on' => '2026-12-09'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-09 12:00:00', DB::table('project_field_orders')->value('due_at'));
        $this->delete(route('project.rates.destroy', [$project, $rate->id]))->assertSessionHasErrors('rate');

        $this->actingAs(User::factory()->create()->assignRole('Waspang'))
            ->post(route('project.rates.store', $project), ['code' => 'X', 'name' => 'X', 'kind' => 'ticket', 'price' => 1, 'is_active' => 1])->assertForbidden();
    }

    public function test_imported_orders_go_from_inbox_to_closing_and_qc(): void
    {
        $admin = User::factory()->create()->assignRole('Super Admin');
        $project = $this->project('ikr');
        [$user, $employee] = $this->technician($project);
        DB::table('project_rates')->insert(['project_id' => $project->id, 'code' => 'PSB-1P', 'name' => 'Pasang baru 1P', 'kind' => 'install', 'price' => 250000,
            'required_photos' => json_encode(['house', 'ont']), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($admin)->get(route('project.orders.template', $project))->assertOk();
        $file = $this->sheet([['No Order', 'Pelanggan', 'ID Layanan', 'Alamat', 'Jenis', 'Jadwal'],
            ['ORD-1', 'Bpk Andi', '1220030001', 'Jl. Melati 3', 'psb-1p', '2026-12-10'], ['ORD-2', 'Ibu Sari', '1220030002', 'Jl. Mawar 1', 'PSB-1P', '10/12/2026'], ['', 'Tanpa nomor', '', '', '', '']]);
        $this->post(route('project.orders.import', $project), ['file' => $file])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('project_field_orders')->where('status', 'inbox')->count());
        $this->post(route('project.orders.import', $project), ['file' => $this->sheet([['No Order', 'Pelanggan'], ['ORD-1', 'Bpk Andi']])])
            ->assertSessionHas('status', fn (string $status) => str_contains($status, '0 order masuk') && str_contains($status, '1 baris dilewati'));
        $order = DB::table('project_field_orders')->where('external_ref', 'ORD-1')->first();
        $this->assertSame(['2026-12-10', 'Bpk Andi'], [$order->scheduled_on, $order->customer]);
        $this->assertNotNull($order->project_rate_id);

        $this->post(route('project.orders.step', [$project, $order->id, 'validate']))->assertSessionHasNoErrors();
        $this->post(route('project.orders.step', [$project, $order->id, 'dispatch']), ['scheduled_on' => '2026-12-10'])->assertSessionHasErrors('employee_id');
        $this->post(route('project.orders.step', [$project, $order->id, 'dispatch']), ['scheduled_on' => '2026-12-10', 'employee_id' => $employee->id])->assertSessionHasNoErrors();
        $other = DB::table('project_field_orders')->where('external_ref', 'ORD-2')->value('id');

        $this->actingAs($user)->get(route('project.my-orders'))->assertOk()->assertSee($order->number)->assertDontSee('Ibu Sari');
        $this->get(route('project.orders.show', [$project, $other]))->assertForbidden();
        $this->get(route('project.show', $project))->assertForbidden();
        $this->get(route('project.orders.show', [$project, $order->id, 'mine' => 1]))->assertOk()->assertSee('Bpk Andi')->assertSee('Foto depan rumah / lokasi');
        $this->post(route('project.orders.step', [$project, $order->id, 'start']))->assertSessionHasNoErrors();
        $this->post(route('project.orders.step', [$project, $order->id, 'submit']))->assertSessionHasErrors('order');
        $this->post(route('project.orders.step', [$project, $order->id, 'approve']))->assertForbidden();

        $this->post(route('project.orders.evidence', [$project, $order->id]), ['ont_serial' => 'ZTEG0001', 'attenuation' => '-19.5', 'latitude' => '-6.9', 'longitude' => '107.6',
            'photo_kind' => 'house', 'photos' => [UploadedFile::fake()->image('rumah.jpg')], 'material_name' => ['Drop core'], 'material_unit' => ['m'], 'material_qty' => ['85']])
            ->assertSessionHasNoErrors();
        $this->post(route('project.orders.evidence', [$project, $order->id]), ['photo_kind' => 'ont', 'photos' => [UploadedFile::fake()->image('ont.jpg')]])->assertSessionHasNoErrors();
        $this->assertSame(85000, (int) DB::table('project_order_materials')->value('quantity_milli'));
        $this->post(route('project.orders.step', [$project, $order->id, 'submit']), ['note' => 'Aktif'])->assertSessionHasNoErrors();
        $this->assertSame('submitted', DB::table('project_field_orders')->where('id', $order->id)->value('status'));

        $this->actingAs($admin)->post(route('project.orders.step', [$project, $order->id, 'reject']))->assertSessionHasErrors('note');
        $this->post(route('project.orders.step', [$project, $order->id, 'reject']), ['note' => 'Foto ONT buram'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('project.orders.step', [$project, $order->id, 'submit']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('project.orders.step', [$project, $order->id, 'approve']))->assertSessionHasNoErrors();

        $done = DB::table('project_field_orders')->find($order->id);
        $this->assertSame(['done', '2026-12-09', 1], [$done->status, $done->completed_on, (int) $done->reject_count]);
        $this->assertSame(['imported', 'validated', 'dispatched', 'started', 'submitted', 'rejected', 'submitted', 'approved'],
            DB::table('project_order_events')->where('project_field_order_id', $order->id)->orderBy('id')->pluck('action')->all());
        $this->get(route('project.orders.show', [$project, $order->id]))->assertOk()->assertSee('Foto ONT buram')->assertSee('Drop core');
        $this->get(route('project.show', [$project, 'tab' => 'field', 'section' => 'orders']))->assertOk()->assertSee('ORD-1')->assertSee('Inbox');
    }

    public function test_dismantle_orders_track_devices_and_failed_visits(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
        $project = $this->project('dismantle');
        $this->post(route('project.field-orders.store', $project), ['type' => 'dismantle', 'title' => 'Tarik ONT', 'scope' => 'customer', 'external_ref' => 'DMT-1', 'scheduled_on' => '2026-12-09'])
            ->assertSessionHasNoErrors();
        $order = DB::table('project_field_orders')->first();

        $this->post(route('project.orders.devices.store', [$project, $order->id]), ['serial' => 'ZTEG9', 'device' => 'ONT'])->assertSessionHasNoErrors();
        $this->post(route('project.orders.devices.store', [$project, $order->id]), ['serial' => 'ZTEG9', 'device' => 'ONT'])->assertSessionHasErrors('serial');
        $device = DB::table('project_order_devices')->value('id');
        $this->post(route('project.orders.step', [$project, $order->id, 'submit']))->assertSessionHasErrors('order');

        $this->post(route('project.orders.failed', [$project, $order->id]), ['reason' => 'Rumah kosong', 'latitude' => '-6.9', 'longitude' => '107.6',
            'photo' => UploadedFile::fake()->image('pagar.jpg')])->assertSessionHasNoErrors();
        $this->assertSame('pending', DB::table('project_field_orders')->value('status'));
        $event = DB::table('project_order_events')->where('action', 'failed_visit')->first();
        $this->get(route('project.orders.event-photo', [$project, $event->id]))->assertOk();

        $this->put(route('project.orders.devices.update', [$project, $order->id, $device]), ['status' => 'retrieved', 'condition' => 'Baik', 'warehouse_on' => '2026-12-09'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_order_devices', ['id' => $device, 'status' => 'retrieved', 'warehouse_on' => '2026-12-09']);
        $this->get(route('project.orders.show', [$project, $order->id]))->assertOk()->assertSee('ZTEG9')->assertSee('Rumah kosong');
    }
}
