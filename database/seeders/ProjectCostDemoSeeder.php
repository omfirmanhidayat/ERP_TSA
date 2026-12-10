<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\ProjectType;
use App\Services\ProjectRab;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProjectCostDemoSeeder extends Seeder
{
    public function run(ProjectRab $rab): void
    {
        DB::transaction(function () use ($rab) {
            $types = ProjectType::pluck('id', 'code');
            $accounts = $rab->expenseAccounts()->pluck('id', 'code');
            foreach (['IKR', 'NRO', 'MS', 'IKR', 'NRO'] as $index => $code) {
                $project = Project::where('code', sprintf('DEMO-PRJ-%02d', $index + 1))->where('is_demo', true)->lockForUpdate()->first();
                if (! $project) {
                    continue;
                }
                if (! $project->project_type_id && isset($types[$code])) {
                    $project->update(['project_type_id' => $types[$code]]);
                }
                if ((int) $project->rab_revision !== 0 || $rab->items($project)->isNotEmpty()) {
                    continue;
                }

                $rows = [
                    ['material', 'Material jaringan', 'paket', 14 + $index * 2, 1_350_000, '5112'],
                    ['transport', 'Perjalanan dan mobilisasi tim', 'perjalanan', 5 + $index, 650_000, '6100'],
                    ['labor', 'Kebutuhan tenaga teknisi', 'OH', 18 + $index * 3, 250_000, '6112'],
                    ['equipment', 'Sewa alat ukur dan perlengkapan', 'hari', 3 + $index, 900_000, null],
                    ['subcontract', 'Pekerjaan pendukung lapangan', 'paket', 1, 2_200_000 + $index * 300_000, '5110'],
                ];
                $rab->save($project, array_map(fn (array $row) => [
                    'category' => $row[0], 'description' => $row[1], 'unit' => $row[2],
                    'quantity_milli' => $row[3] * 1000, 'unit_price' => $row[4], 'account_id' => $accounts[$row[5] ?? ''] ?? null,
                ], $rows), 0);
            }
        });
    }
}
