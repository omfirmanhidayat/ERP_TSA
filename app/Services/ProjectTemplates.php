<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Schedule templates kept on a project type. Each row is placed relative to the project's start date, so a new
 * deployment, maintenance, or dismantle project starts with its usual milestones and tasks.
 */
class ProjectTemplates
{
    public const MAX_ROWS = 50;

    /** @return Collection<int, object> */
    public function rows(int $projectTypeId): Collection
    {
        return DB::table('project_type_milestones')->where('project_type_id', $projectTypeId)
            ->orderBy('start_day')->orderBy('id')->get();
    }

    /** Adds the template rows that the project's schedule does not have yet (matched by name) and returns how many. */
    public function apply(Project $project): int
    {
        if (! $project->project_type_id) {
            return 0;
        }

        $existing = DB::table('project_milestones')->where('project_id', $project->id)->pluck('name')
            ->map(fn (string $name) => mb_strtolower($name))->all();
        $start = $project->starts_on->toImmutable();
        $rows = $this->rows($project->project_type_id)
            ->reject(fn (object $row) => in_array(mb_strtolower($row->name), $existing, true))
            ->map(function (object $row) use ($project, $start) {
                $begins = $start->addDays($row->start_day);
                $isTask = $row->kind === 'task';

                return [
                    'project_id' => $project->id, 'name' => $row->name, 'kind' => $row->kind,
                    'starts_on' => $isTask ? $begins->toDateString() : null,
                    'due_on' => $isTask ? $begins->addDays(max(1, $row->duration_days) - 1)->toDateString() : $begins->toDateString(),
                    'created_at' => now(), 'updated_at' => now(),
                ];
            })->values()->all();

        if ($rows !== []) {
            DB::table('project_milestones')->insert($rows);
        }

        return count($rows);
    }
}
