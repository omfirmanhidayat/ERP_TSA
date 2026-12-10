<?php

namespace Database\Seeders;

use App\Models\Project;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProjectScheduleDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (Project::where('is_demo', true)->orderBy('id')->lockForUpdate()->get() as $project) {
                $start = $project->starts_on->toImmutable();
                $review = today()->startOfMonth()->addDays(10);
                if ($project->ends_on) {
                    $review = $review->min($project->ends_on);
                }
                $reviewDay = (int) $start->diffInDays($review->max($start));

                foreach ([
                    ['Mobilisasi tim lapangan', 'task', 7, 18],
                    ['Pemasangan dan pengujian lapangan', 'task', 19, 53],
                    ['Rapat evaluasi project', 'event', 45, 45],
                    ['Pemeriksaan progres bulanan', 'event', $reviewDay, $reviewDay],
                ] as [$title, $type, $from, $to]) {
                    $key = ['project_id' => $project->id, 'kind' => $type, 'name' => $title];
                    if (! DB::table('project_milestones')->where($key)->exists()) {
                        DB::table('project_milestones')->insert($key + [
                            'starts_on' => $start->addDays($from)->toDateString(),
                            'due_on' => $start->addDays($to)->toDateString(),
                            'completed_on' => $project->status === 'completed' ? $start->addDays($to)->toDateString() : null,
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }
            }
        });
    }
}
