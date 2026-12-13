<?php

namespace App\Http\Controllers;

use App\Models\ProjectType;
use App\Services\ProjectComponents;
use App\Services\ProjectFieldWork;
use App\Services\ProjectWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The work components a project type is broken down into, kept in Project settings. */
class ProjectComponentController extends Controller
{
    public function index(ProjectType $type, ProjectComponents $components): View
    {
        $workflow = $type->category ?? ProjectWorkflow::DEFAULT;
        $rows = $components->rows($type->id);
        $usage = DB::table('project_work_items')->whereIn('project_type_component_id', $rows->pluck('id'))
            ->groupBy('project_type_component_id')->selectRaw('project_type_component_id, COUNT(DISTINCT project_id) as total')
            ->pluck('total', 'project_type_component_id');
        $standard = collect(ProjectComponents::DEFAULTS[$workflow] ?? [])->flatten(1)->pluck(0)->map(fn (string $name) => mb_strtolower($name));
        $missing = $standard->diff($rows->pluck('name')->map(fn (string $name) => mb_strtolower($name)))->count();
        $groups = collect(ProjectComponents::groups($workflow))->merge($rows->pluck('group'))->unique()->values();

        return view('project::components', compact('type', 'workflow', 'rows', 'usage', 'missing', 'groups'));
    }

    public function store(Request $request, ProjectType $type): RedirectResponse
    {
        if (DB::table('project_type_components')->where('project_type_id', $type->id)->count() >= ProjectComponents::MAX_ROWS) {
            throw ValidationException::withMessages(['name' => 'Komponen paling banyak '.ProjectComponents::MAX_ROWS.' baris per jenis project.']);
        }
        $data = $this->validated($request, $type);
        $siblings = DB::table('project_type_components')->where('project_type_id', $type->id);
        $lastInGroup = (clone $siblings)->where('group', $data['group'])->max('sort_order');
        if ($lastInGroup === null) {
            $sort = (int) (clone $siblings)->max('sort_order') + 100;
        } else {
            (clone $siblings)->where('sort_order', '>', $lastInGroup)->increment('sort_order', 10);
            $sort = (int) $lastInGroup + 10;
        }
        DB::table('project_type_components')->insert($data + ['project_type_id' => $type->id, 'sort_order' => $sort, 'created_at' => now(), 'updated_at' => now()]);

        return $this->back($type, 'Komponen '.$data['name'].' ditambahkan.');
    }

    public function update(Request $request, ProjectType $type, int $component): RedirectResponse
    {
        $row = DB::table('project_type_components')->where('project_type_id', $type->id)->where('id', $component);
        abort_unless($row->exists(), 404);
        $data = $this->validated($request, $type, $component);
        $row->update($data + ['updated_at' => now()]);

        return $this->back($type, 'Komponen '.$data['name'].' disimpan. Pekerjaan di project yang sudah dibuat tidak berubah.');
    }

    public function destroy(ProjectType $type, int $component): RedirectResponse
    {
        $row = DB::table('project_type_components')->where('project_type_id', $type->id)->where('id', $component)->first();
        abort_unless($row, 404);
        DB::table('project_type_components')->where('id', $component)->delete();

        return $this->back($type, 'Komponen '.$row->name.' dihapus dari '.$type->name.'. Pekerjaan di project yang sudah dibuat tetap ada.');
    }

    public function defaults(ProjectType $type, ProjectComponents $components): RedirectResponse
    {
        $added = $components->addDefaults($type->id, $type->category);

        return $this->back($type, $added ? $added.' komponen standar ditambahkan.' : 'Semua komponen standar sudah ada.');
    }

    /** @return array{group: string, name: string, unit: string, production_target_milli: ?int} */
    private function validated(Request $request, ProjectType $type, ?int $ignore = null): array
    {
        $data = $request->validate([
            'group' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:160', Rule::unique('project_type_components')->where('project_type_id', $type->id)->ignore($ignore)],
            'unit' => ['required', 'string', 'max:24'],
            'production_target' => ['nullable', 'string', 'max:20'],
        ], ['name.unique' => 'Komponen dengan nama ini sudah ada di '.$type->name.'.'],
            ['group' => 'Tahap', 'name' => 'Komponen', 'unit' => 'Satuan', 'production_target' => 'Target produksi per hari']);

        $production = isset($data['production_target']) ? ProjectFieldWork::milli($data['production_target']) : null;
        if (isset($data['production_target']) && ! $production) {
            throw ValidationException::withMessages(['production_target' => 'Isi target produksi dengan angka lebih dari 0, maksimal tiga desimal.']);
        }

        return ['group' => trim($data['group']), 'name' => trim($data['name']), 'unit' => trim($data['unit']), 'production_target_milli' => $production];
    }

    private function back(ProjectType $type, string $status): RedirectResponse
    {
        return redirect()->route('project.settings.components', $type)->with('status', $status);
    }
}
