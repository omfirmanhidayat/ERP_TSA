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
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProjectClosingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-09 10:00:00');
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Super Admin'));
    }

    private function project(string $workflow, array $values = []): Project
    {
        return Project::factory()->create($values + [
            'status' => 'active', 'starts_on' => '2026-11-01', 'code' => 'PRJ-'.strtoupper($workflow),
            'project_type_id' => ProjectType::factory()->create(['category' => $workflow])->id,
        ]);
    }

    private function rate(Project $project, array $values = []): int
    {
        return DB::table('project_rates')->insertGetId($values + ['project_id' => $project->id, 'code' => 'R-'.fake()->unique()->numberBetween(1, 999), 'name' => 'Pasang baru',
            'kind' => 'install', 'price' => 200000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function order(Project $project, array $values): int
    {
        static $number = 0;
        $number++;

        return DB::table('project_field_orders')->insertGetId($values + ['project_id' => $project->id, 'number' => 'WO-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
            'type' => 'install', 'title' => 'Order', 'scheduled_on' => '2026-11-20', 'status' => 'done', 'completed_on' => '2026-11-20', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param  list<list<string>>  $rows */
    private function sheet(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'isp').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'isp.xlsx', null, null, true);
    }

    public function test_per_wo_reconciliation_matches_the_isp_and_carries_pending_orders_over(): void
    {
        $project = $this->project('ikr', ['payment_days' => 30]);
        $rate = $this->rate($project);
        $valid = $this->order($project, ['external_ref' => 'ORD-1', 'project_rate_id' => $rate]);
        $rejected = $this->order($project, ['external_ref' => 'ORD-2', 'project_rate_id' => $rate]);
        $pending = $this->order($project, ['external_ref' => 'ORD-3', 'project_rate_id' => $rate]);
        $this->order($project, ['external_ref' => 'ORD-9', 'status' => 'in_progress', 'completed_on' => null]);

        $this->post(route('project.recons.store', $project), ['period_start' => '2026-11-01', 'period_end' => '2026-11-25',
            'file' => $this->sheet([['No Order', 'Status'], ['ORD-1', 'Completed'], ['ORD-2', 'Reject - alamat salah'], ['ORD-3', 'On progress'], ['ORD-77', 'Completed']])])->assertSessionHasNoErrors();
        $recon = DB::table('project_recons')->first();
        $this->assertSame(['valid', 'reject', 'pending', 'missing_ours'], DB::table('project_recon_lines')->where('project_recon_id', $recon->id)->orderBy('id')->pluck('result')->all());
        $this->get(route('project.show', [$project, 'tab' => 'recon', 'recon' => $recon->id]))->assertOk()->assertSee('ORD-77')->assertSee('Tidak ada di tracker');

        $line = DB::table('project_recon_lines')->where('project_field_order_id', $pending)->value('id');
        $this->put(route('project.recons.lines.update', [$project, $recon->id, $line]), ['result' => 'pending'])->assertSessionHasNoErrors();
        $this->post(route('project.invoices.store', $project), ['source' => 'recon:'.$recon->id, 'issued_on' => '2026-12-01'])->assertSessionHasErrors('source');
        $this->put(route('project.recons.agree', [$project, $recon->id]), ['agreed_on' => '2026-12-01', 'client_signer' => 'Budi, Mitra ISP'])->assertSessionHasNoErrors();
        $this->put(route('project.recons.lines.update', [$project, $recon->id, $line]), ['result' => 'valid'])->assertSessionHasErrors('recon');
        $this->get(route('project.recons.print', [$project, $recon->id]))->assertOk()->assertSee('Budi, Mitra ISP');

        $this->post(route('project.invoices.store', $project), ['source' => 'recon:'.$recon->id, 'issued_on' => '2026-12-01'])->assertSessionHasNoErrors();
        $invoice = DB::table('project_invoices')->first();
        $this->assertSame([200000, 200000, '2026-12-31', 'per_wo'], [(int) $invoice->gross, (int) $invoice->net, $invoice->due_on, $invoice->billing_model]);
        $this->post(route('project.invoices.store', $project), ['source' => 'recon:'.$recon->id, 'issued_on' => '2026-12-01'])->assertSessionHasErrors('source');

        $this->put(route('project.invoices.update', [$project, $invoice->id]), ['number' => 'INV/001', 'status' => 'sent', 'documents' => ['invoice', 'recon']])->assertSessionHasErrors('sent_on');
        $this->put(route('project.invoices.update', [$project, $invoice->id]), ['number' => 'INV/001', 'tax_invoice_number' => '010.000-26.1', 'status' => 'sent', 'sent_on' => '2026-12-02',
            'due_on' => '2026-12-31', 'documents' => ['invoice', 'recon']])->assertSessionHasNoErrors();
        $this->post(route('project.invoices.followups.store', [$project, $invoice->id]), ['followed_on' => '2026-12-09', 'note' => 'Diproses finance client', 'next_on' => '2026-12-15'])->assertSessionHasNoErrors();
        $this->get(route('project.show', [$project, 'tab' => 'billing', 'invoice' => $invoice->id]))->assertOk()->assertSee('INV/001')->assertSee('Diproses finance client');
        $this->get(route('project.invoices.print', [$project, $invoice->id]))->assertOk()->assertSee('010.000-26.1');
        $this->delete(route('project.invoices.destroy', [$project, $invoice->id]))->assertSessionHasErrors('invoice');

        $this->post(route('project.recons.store', $project), ['period_start' => '2026-11-26', 'period_end' => '2026-12-09'])->assertSessionHasNoErrors();
        $next = DB::table('project_recons')->orderByDesc('id')->first();
        $this->assertSame([$pending], DB::table('project_recon_lines')->where('project_recon_id', $next->id)->pluck('project_field_order_id')->all());
        $this->assertNotContains($rejected, DB::table('project_recon_lines')->where('project_recon_id', $next->id)->pluck('project_field_order_id')->all());
        $this->assertNotNull($valid);
    }

    public function test_flat_contracts_bill_active_customers_minus_late_ticket_penalties(): void
    {
        $project = $this->project('maintenance', ['billing_model' => 'flat_active', 'flat_rate' => 7000, 'sla_target_percent' => 95]);
        $rate = $this->rate($project, ['kind' => 'ticket', 'price' => 0, 'resolution_hours' => 4, 'penalty_amount' => 5000]);
        $this->order($project, ['type' => 'maintenance', 'project_rate_id' => $rate, 'service_id' => 'S1', 'reported_at' => '2026-11-10 08:00:00', 'due_at' => '2026-11-10 12:00:00', 'completed_at' => '2026-11-10 15:00:00', 'completed_on' => '2026-11-10']);
        $this->order($project, ['type' => 'maintenance', 'project_rate_id' => $rate, 'service_id' => 'S1', 'reported_at' => '2026-11-20 08:00:00', 'due_at' => '2026-11-20 12:00:00', 'completed_at' => '2026-11-20 10:00:00', 'completed_on' => '2026-11-20']);

        $this->post(route('project.customers.store', $project), ['period' => '2026-10', 'file' => $this->sheet([['ID Layanan', 'Nama Pelanggan'], ['S1', 'Andi'], ['S2', 'Sari'], ['S3', 'Tono']])])->assertSessionHasNoErrors();
        $this->post(route('project.customers.store', $project), ['period' => '2026-11', 'file' => $this->sheet([['ID Layanan', 'Nama Pelanggan'], ['S1', 'Andi'], ['S2', 'Sari'], ['S4', 'Wati'], ['S5', 'Rudi']])])->assertSessionHasNoErrors();
        $this->get(route('project.show', [$project, 'tab' => 'customers']))->assertOk()->assertSee('Wati')->assertSee('Tono')->assertSee('+1');
        $this->get(route('project.show', [$project, 'tab' => 'sla', 'month' => '2026-11']))->assertOk()->assertSee('Repeat issue');

        $this->post(route('project.recons.store', $project), ['period_start' => '2026-11-01', 'period_end' => '2026-11-30'])->assertSessionHasNoErrors();
        $recon = DB::table('project_recons')->first();
        $this->assertSame(4, (int) $recon->active_count);
        $this->put(route('project.recons.agree', [$project, $recon->id]), ['agreed_on' => '2026-12-02', 'client_signer' => 'ISP'])->assertSessionHasNoErrors();
        $this->post(route('project.invoices.store', $project), ['source' => 'recon:'.$recon->id, 'issued_on' => '2026-12-02'])->assertSessionHasNoErrors();
        $invoice = DB::table('project_invoices')->first();
        $this->assertSame([4, 28000, 5000, 23000], [(int) $invoice->quantity, (int) $invoice->gross, (int) $invoice->penalty, (int) $invoice->net]);
        $this->get(route('project.show', [$project, 'tab' => 'profit']))->assertOk()->assertSee('Pendapatan vs biaya');
    }

    public function test_dismantle_devices_set_the_failed_rate_and_penalties(): void
    {
        $project = $this->project('dismantle');
        $rate = $this->rate($project, ['kind' => 'dismantle', 'price' => 60000, 'failed_price' => 20000, 'device_penalty' => 15000]);
        $pulled = $this->order($project, ['type' => 'dismantle', 'project_rate_id' => $rate, 'external_ref' => 'D1']);
        $lost = $this->order($project, ['type' => 'dismantle', 'project_rate_id' => $rate, 'external_ref' => 'D2']);
        $proof = $this->order($project, ['type' => 'dismantle', 'project_rate_id' => $rate, 'external_ref' => 'D3']);
        foreach ([[$pulled, 'retrieved'], [$lost, 'lost'], [$proof, 'failed']] as [$order, $status]) {
            DB::table('project_order_devices')->insert(['project_id' => $project->id, 'project_field_order_id' => $order, 'serial' => 'SN'.$order, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('project_order_events')->insert(['project_field_order_id' => $proof, 'action' => 'failed_visit', 'note' => 'Rumah kosong', 'created_at' => now()]);

        $this->post(route('project.recons.store', $project), ['period_start' => '2026-11-01', 'period_end' => '2026-11-30'])->assertSessionHasNoErrors();
        $lines = DB::table('project_recon_lines')->orderBy('id')->get();
        $this->assertSame([[60000, 0], [20000, 15000], [20000, 0]], $lines->map(fn ($line) => [(int) $line->amount, (int) $line->penalty])->all());

        $this->post(route('project.handovers.store', $project), ['handed_on' => '2026-12-09', 'receiver' => 'Gudang ISP', 'devices' => DB::table('project_order_devices')->pluck('id')->all()])
            ->assertRedirect();
        $this->assertSame(1, DB::table('project_order_devices')->whereNotNull('project_device_handover_id')->count());
        $this->post(route('project.salvages.store', $project), ['name' => 'Kabel drop', 'unit' => 'm', 'quantity' => '120,5', 'condition' => 'good', 'destination' => 'stock', 'recovered_on' => '2026-12-09'])
            ->assertSessionHasNoErrors();
        $this->get(route('project.show', [$project, 'tab' => 'inventory']))->assertOk()->assertSee('Retrieval rate')->assertSee('Kabel drop')->assertSee('SN'.$pulled);
    }

    public function test_technician_fees_count_valid_orders_minus_rejects(): void
    {
        $project = $this->project('ikr', ['reject_deduction' => 1]);
        $employee = Employee::create(['employee_number' => 'TK-9', 'full_name' => 'Teknisi Fee', 'join_date' => '2026-01-01']);
        foreach (range(1, 3) as $index) {
            $this->order($project, ['employee_id' => $employee->id, 'completed_on' => '2026-12-0'.$index]);
        }
        $rejected = $this->order($project, ['employee_id' => $employee->id, 'completed_on' => '2026-12-05']);
        DB::table('project_order_events')->insert(['project_field_order_id' => $rejected, 'action' => 'rejected', 'note' => 'Foto buram', 'created_at' => '2026-12-04 09:00:00']);

        $this->get(route('project.show', [$project, 'tab' => 'fees', 'month' => '2026-12']))->assertOk()->assertSee('Teknisi Fee')
            ->assertSeeInOrder(['Teknisi Fee', '4', '1', '3']);
        $this->actingAs(User::factory()->create()->assignRole('Teknisi Project'))->get(route('project.show', [$project, 'tab' => 'fees']))->assertForbidden();
    }

    public function test_preventive_visits_and_stock_minimums_are_planned_per_area(): void
    {
        $project = $this->project('maintenance');
        $area = DB::table('project_areas')->insertGetId(['project_id' => $project->id, 'code' => 'CMH-1', 'name' => 'Cimahi 1', 'created_at' => now(), 'updated_at' => now()]);
        $point = DB::table('project_network_points')->insertGetId(['project_id' => $project->id, 'project_area_id' => $area, 'type' => 'odp', 'code' => 'ODP-01', 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('project.pm.store', $project), ['title' => 'Bersihkan ODP', 'points' => [$point], 'starts_on' => '2026-12-10', 'every_days' => 30, 'repeats' => 3])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-10', '2027-01-09', '2027-02-08'], DB::table('project_field_orders')->where('type', 'preventive')->orderBy('scheduled_on')->pluck('scheduled_on')->all());
        $this->assertSame(3, DB::table('project_field_orders')->where('project_area_id', $area)->where('network_point_id', $point)->count());
        $this->get(route('project.show', [$project, 'tab' => 'pm', 'month' => '2026-12']))->assertOk()->assertSee('Bersihkan ODP ODP ODP-01')->assertSee('0/1 kunjungan');

        $item = DB::table('inventory_items')->insertGetId(['code' => 'ONT-1', 'name' => 'ONT ZTE', 'created_at' => now(), 'updated_at' => now()]
            + (Schema::hasColumn('inventory_items', 'base_uom_id') ? ['base_uom_id' => DB::table('inventory_uoms')->value('id')] : []));
        $this->post(route('project.minimums.store', $project), ['inventory_item_id' => $item, 'project_area_id' => $area, 'minimum' => '10'])->assertSessionHasNoErrors();
        $this->get(route('project.show', [$project, 'tab' => 'inventory']))->assertOk()->assertSee('ONT ZTE')->assertSee('Perlu ditambah');
    }
}
