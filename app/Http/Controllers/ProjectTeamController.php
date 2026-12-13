<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ModuleConnections;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Field crews of a project. Members and the foreman are picked from the employees HRIS assigned to the project, so a
 * crew never holds someone who is not on the project.
 */
class ProjectTeamController extends Controller
{
    public const MAX_MEMBERS = 50;

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeLink($request);
        $data = $this->validated($request, $project);
        try {
            DB::transaction(function () use ($project, $data) {
                Project::lockOpen($project->id);
                $team = DB::table('project_teams')->insertGetId([
                    'project_id' => $project->id, 'name' => $data['name'], 'leader_employee_id' => $data['leader_employee_id'] ?? null, 'project_area_id' => $data['project_area_id'],
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->syncMembers($team, $data['members']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama regu sudah dipakai di project ini.']);
        }

        return $this->back($project, 'Regu ditambahkan.');
    }

    public function update(Request $request, Project $project, int $team): RedirectResponse
    {
        $this->authorizeLink($request);
        abort_unless(DB::table('project_teams')->where('project_id', $project->id)->where('id', $team)->exists(), 404);
        $data = $this->validated($request, $project, $team);
        try {
            DB::transaction(function () use ($team, $data) {
                DB::table('project_teams')->where('id', $team)->update([
                    'name' => $data['name'], 'leader_employee_id' => $data['leader_employee_id'] ?? null, 'project_area_id' => $data['project_area_id'], 'updated_at' => now(),
                ]);
                $this->syncMembers($team, $data['members']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Nama regu sudah dipakai di project ini.']);
        }

        return $this->back($project, 'Regu diperbarui.');
    }

    public function destroy(Request $request, Project $project, int $team): RedirectResponse
    {
        $this->authorizeLink($request);
        abort_unless(DB::table('project_teams')->where('project_id', $project->id)->where('id', $team)->delete(), 404);

        return $this->back($project, 'Regu dihapus.');
    }

    /** @return array{name: string, leader_employee_id: ?int, project_area_id: ?int, members: list<int>} */
    private function validated(Request $request, Project $project, ?int $team = null): array
    {
        $onProject = Rule::exists('project_employee', 'employee_id')->where('project_id', $project->id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('project_teams')->where('project_id', $project->id)->ignore($team)],
            'leader_employee_id' => ['nullable', 'integer', $onProject],
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'member_ids' => ['nullable', 'array', 'max:'.self::MAX_MEMBERS],
            'member_ids.*' => ['integer', 'distinct', $onProject],
        ], [
            'name.unique' => 'Nama regu sudah dipakai di project ini.',
            'leader_employee_id.exists' => 'Mandor harus karyawan yang ditugaskan ke project ini.',
            'member_ids.*.exists' => 'Anggota harus karyawan yang ditugaskan ke project ini.',
        ], ['name' => 'Nama regu', 'leader_employee_id' => 'Mandor', 'project_area_id' => 'Area', 'member_ids' => 'Anggota']);

        $members = array_values(array_unique(array_map('intval', [...($data['member_ids'] ?? []), ...array_filter([$data['leader_employee_id'] ?? null])])));
        $taken = DB::table('project_team_members as m')->join('project_teams as t', 't.id', '=', 'm.project_team_id')
            ->join('employees as e', 'e.id', '=', 'm.employee_id')
            ->where('t.project_id', $project->id)->when($team, fn ($query, $id) => $query->where('t.id', '!=', $id))
            ->whereIn('m.employee_id', $members)->pluck('e.full_name');
        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages(['member_ids' => 'Sudah masuk regu lain: '.$taken->implode(', ').'.']);
        }

        return ['name' => $data['name'], 'leader_employee_id' => $data['leader_employee_id'] ?? null, 'project_area_id' => $data['project_area_id'] ?? null, 'members' => $members];
    }

    /** @param list<int> $members */
    private function syncMembers(int $team, array $members): void
    {
        DB::table('project_team_members')->where('project_team_id', $team)->delete();
        DB::table('project_team_members')->insert(array_map(fn (int $employee) => ['project_team_id' => $team, 'employee_id' => $employee], $members));
    }

    private function authorizeLink(Request $request): void
    {
        abort_unless($request->user()->can('hris.employee.view') && app(ModuleConnections::class)->linked('hris', 'project'), 403);
    }

    private function back(Project $project, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'employees'])->with('status', $status);
    }
}
