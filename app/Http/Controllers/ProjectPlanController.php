<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectComponents;
use App\Services\ProjectFieldWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Areas or clusters of a project and the work items, with volume and production targets, planned in each. */
class ProjectPlanController extends Controller
{
    public function storeArea(Request $request, Project $project): RedirectResponse
    {
        DB::table('project_areas')->insert($this->validatedArea($request, $project) + ['project_id' => $project->id, 'created_at' => now(), 'updated_at' => now()]);

        return $this->back($project, 'Area ditambahkan.');
    }

    public function updateArea(Request $request, Project $project, int $area): RedirectResponse
    {
        $row = DB::table('project_areas')->where('project_id', $project->id)->where('id', $area);
        abort_unless($row->exists(), 404);
        $row->update($this->validatedArea($request, $project, $area) + ['updated_at' => now()]);

        return $this->back($project, 'Area diperbarui.');
    }

    public function destroyArea(Project $project, int $area): RedirectResponse
    {
        abort_unless(DB::table('project_areas')->where('project_id', $project->id)->where('id', $area)->exists(), 404);
        if (DB::table('project_work_items')->where('project_area_id', $area)->exists()) {
            throw ValidationException::withMessages(['area' => 'Area masih punya daftar pekerjaan. Pindahkan atau hapus pekerjaannya dulu.']);
        }
        DB::table('project_areas')->where('id', $area)->delete();

        return $this->back($project, 'Area dihapus.');
    }

    public function storeItem(Request $request, Project $project): RedirectResponse
    {
        DB::table('project_work_items')->insert($this->validatedItem($request, $project) + ['project_id' => $project->id, 'created_at' => now(), 'updated_at' => now()]);

        return $this->back($project, 'Pekerjaan ditambahkan.');
    }

    /** Turns the type's work components that were given a target into work items of one area, or of none. */
    public function storeComponents(Request $request, Project $project, ProjectComponents $components): RedirectResponse
    {
        $data = $request->validate([
            'component_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'targets' => ['required', 'array', 'max:'.ProjectComponents::MAX_ROWS],
            'targets.*' => ['nullable', 'string', 'max:20'],
        ], [], ['component_area_id' => 'Area', 'targets' => 'Volume target']);

        $targets = [];
        $invalid = [];
        foreach ($data['targets'] as $componentId => $value) {
            if ($value === null || trim($value) === '') {
                continue;
            }
            $milli = ProjectFieldWork::milli($value);
            if ($milli) {
                $targets[(int) $componentId] = $milli;
            } else {
                $invalid['targets.'.$componentId] = 'Isi volume target dengan angka lebih dari 0, maksimal tiga desimal.';
            }
        }
        if ($invalid !== []) {
            throw ValidationException::withMessages($invalid);
        }
        if ($targets === []) {
            throw ValidationException::withMessages(['targets' => 'Isi volume target minimal satu komponen.']);
        }

        $added = $components->apply($project, $targets, $data['component_area_id'] ?? null);

        return $this->back($project, $added
            ? $added.' komponen ditambahkan ke daftar pekerjaan.'
            : 'Tidak ada pekerjaan baru: komponen yang diisi sudah ada di area tersebut.');
    }

    public function updateItem(Request $request, Project $project, int $item): RedirectResponse
    {
        $row = DB::table('project_work_items')->where('project_id', $project->id)->where('id', $item);
        abort_unless($row->exists(), 404);
        $row->update($this->validatedItem($request, $project) + ['updated_at' => now()]);

        return $this->back($project, 'Pekerjaan diperbarui.');
    }

    public function destroyItem(Project $project, int $item): RedirectResponse
    {
        abort_unless(DB::table('project_work_items')->where('project_id', $project->id)->where('id', $item)->exists(), 404);
        if (DB::table('project_daily_reports')->where('project_work_item_id', $item)->exists()) {
            throw ValidationException::withMessages(['item' => 'Pekerjaan sudah punya laporan progres sehingga tidak bisa dihapus.']);
        }
        DB::table('project_work_items')->where('id', $item)->delete();

        return $this->back($project, 'Pekerjaan dihapus.');
    }

    /** @return array{code: string, name: string, notes: ?string} */
    private function validatedArea(Request $request, Project $project, ?int $ignore = null): array
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => mb_strtoupper(trim($request->input('code')))]);
        }
        $data = $request->validate([
            'code' => ['required', 'string', 'alpha_dash:ascii', 'max:30', Rule::unique('project_areas')->where('project_id', $project->id)->ignore($ignore)],
            'name' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['code.unique' => 'Kode area sudah dipakai di project ini.'], ['code' => 'Kode area', 'name' => 'Nama area']);

        return $data + ['notes' => null];
    }

    /** @return array<string, mixed> */
    private function validatedItem(Request $request, Project $project): array
    {
        $data = $request->validate([
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'name' => ['required', 'string', 'max:160'],
            'unit' => ['required', 'string', 'max:24'],
            'target' => ['required', 'string', 'max:20'],
            'production_target' => ['nullable', 'string', 'max:20'],
            'production_period' => ['required', Rule::in(array_keys(ProjectFieldWork::PERIODS))],
        ], [], ['project_area_id' => 'Area', 'name' => 'Pekerjaan', 'unit' => 'Satuan', 'target' => 'Volume target', 'production_target' => 'Target produksi']);

        $target = ProjectFieldWork::milli($data['target']);
        $production = isset($data['production_target']) ? ProjectFieldWork::milli($data['production_target']) : null;
        $errors = array_filter([
            'target' => ! $target ? 'Isi volume target dengan angka lebih dari 0, maksimal tiga desimal.' : null,
            'production_target' => isset($data['production_target']) && ! $production ? 'Isi target produksi dengan angka lebih dari 0, maksimal tiga desimal.' : null,
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'project_area_id' => $data['project_area_id'] ?? null, 'name' => $data['name'], 'unit' => $data['unit'],
            'target_milli' => $target, 'production_target_milli' => $production, 'production_period' => $data['production_period'],
        ];
    }

    private function back(Project $project, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'work'])->with('status', $status);
    }
}
