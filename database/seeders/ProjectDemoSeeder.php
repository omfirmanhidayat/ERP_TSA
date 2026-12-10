<?php

namespace Database\Seeders;

use App\Models\AssetBranch;
use App\Models\AssetCategory;
use App\Models\AssetItem;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectClient;
use App\Models\User;
use App\Services\AccountingLedger;
use App\Services\AssetLedger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProjectDemoSeeder extends Seeder
{
    public function run(AssetLedger $assets, AccountingLedger $ledger): void
    {
        $actor = User::role('Super Admin')->orderBy('id')->firstOrFail();
        $employees = Employee::where('employment_status', 'active')->orderBy('id')->limit(24)->pluck('id');
        $accounts = DB::table('accounting_accounts')->whereIn('code', ['1110', '1300', '5112', '6100'])->pluck('id', 'code');
        $examples = [
            ['FTTH Cluster Cendana', 'Nusa Fiber Simulasi', 'Depok', 'active', 5, 4, 180_000_000, 36_000_000, 12_500_000],
            ['Backbone Koridor Barat', 'Lintas Media Simulasi', 'Tangerang', 'active', 7, 5, 260_000_000, 59_000_000, 21_500_000],
            ['Revitalisasi POP Merapi', 'Akses Nusantara Simulasi', 'Bekasi', 'on_hold', 3, 2, 95_000_000, 14_000_000, 4_750_000],
            ['Ekspansi Last Mile Sawangan', 'Ruang Net Simulasi', 'Sawangan', 'planning', 2, 2, 120_000_000, 8_750_000, 3_150_000],
            ['Migrasi OLT Pesisir', 'Pesisir Digital Simulasi', 'Jakarta Utara', 'completed', 4, 3, 145_000_000, 45_000_000, 18_200_000],
        ];

        DB::transaction(function () use ($actor, $employees, $accounts, $examples, $assets, $ledger) {
            $branch = AssetBranch::firstOrCreate(['code' => 'DEMO-PRJ'], ['name' => 'Gudang Simulasi Project', 'is_warehouse' => true, 'is_active' => true]);
            $category = AssetCategory::firstOrCreate(['code' => 'PRDEMO'], [
                'name' => 'Peralatan Simulasi Project', 'depreciation_method' => 'none', 'useful_life_months' => 0, 'is_active' => true,
            ]);
            $item = AssetItem::firstOrCreate(['code' => 'PRDEMO-KIT'], [
                'name' => 'Kit inspeksi jaringan (Simulasi Project)', 'asset_category_id' => $category->id, 'unit' => 'unit',
                'default_cost' => 2_500_000, 'is_active' => true, 'is_requestable' => false,
            ]);

            foreach ($examples as $index => [$name, $client, $location, $status, $team, $units, $budget, $purchase, $usage]) {
                $code = sprintf('DEMO-PRJ-%02d', $index + 1);
                $existing = Project::where('code', $code)->first();
                if ($existing) {
                    if (! $existing->is_demo) {
                        throw new RuntimeException('Kode '.$code.' sudah dipakai project aktual.');
                    }

                    continue;
                }

                $start = today()->subDays(62 + $index * 5);
                $movementDate = today()->subDays(9 + $index * 3)->toDateString();
                $clientRecord = ProjectClient::firstOrCreate(['name' => $client], ['code' => sprintf('DEMO-CLT-%02d', $index + 1), 'is_active' => true]);
                $project = new Project([
                    'code' => $code, 'name' => $name, 'client' => $client, 'project_client_id' => $clientRecord->id, 'location' => $location, 'budget' => $budget,
                    'status' => 'active', 'starts_on' => $start,
                    'ends_on' => $status === 'completed' ? today()->subDays(4) : today()->addDays(30 + $index * 9),
                    'description' => 'Simulasi pelaksanaan proyek jaringan, termasuk penugasan tim, aset, material, dan pencatatan biaya.',
                ]);
                $project->forceFill(['is_demo' => true])->save();
                $project->employees()->attach($employees->slice($index * 3)->take($team)->all() ?: $employees->take($team)->all());

                $assets->record('in', [
                    'reason' => 'purchase', 'transacted_on' => $movementDate, 'project_id' => $project->id,
                    'asset_branch_id' => $branch->id, 'asset_item_id' => $item->id, 'quantity' => $units,
                    'unit_cost' => 2_500_000, 'counterparty' => 'Vendor Peralatan Simulasi', 'reference' => $code,
                    'notes' => 'Penerimaan aset untuk simulasi Project.',
                ], $actor, demo: true);

                $base = ['date' => $movementDate, 'project_id' => $project->id];
                $ledger->post($base + ['description' => $code.' · Pembelian material proyek', 'cash_flow' => 'operating'],
                    [[$accounts['1300'], $purchase, 0], [$accounts['1110'], 0, $purchase]], 'inventory', $actor->id, simulation: true);
                $ledger->post($base + ['description' => $code.' · Pemakaian material proyek'],
                    [[$accounts['5112'], $usage, 0], [$accounts['1300'], 0, $usage]], 'inventory', $actor->id, simulation: true);

                $fieldCost = 3_000_000 + $index * 1_250_000;
                $ledger->post($base + ['description' => $code.' · Biaya mobilisasi tim', 'cash_flow' => 'operating'],
                    [[$accounts['6100'], $fieldCost, 0], [$accounts['1110'], 0, $fieldCost]], 'payment', $actor->id, simulation: true);

                DB::table('accounting_budgets')->insert([
                    'month' => substr($movementDate, 0, 7).'-01', 'account_id' => $accounts['5112'], 'amount' => 2 * $usage,
                    'project_id' => $project->id, 'is_simulation' => true,
                ]);

                foreach (['Survei dan persetujuan ruang lingkup', 'Pengerahan tim dan pengadaan material', 'Uji terima dan serah terima'] as $step => $milestone) {
                    $due = $start->copy()->addDays(6 + $step * 24);
                    DB::table('project_milestones')->insert([
                        'project_id' => $project->id, 'name' => $milestone, 'due_on' => $due->toDateString(),
                        'completed_on' => $status === 'completed' || ($step === 0 && $status !== 'planning') ? $due->toDateString() : null,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }

                $project->update(['status' => $status]);
            }
        });
        $this->call(ProjectCostDemoSeeder::class);
    }
}
