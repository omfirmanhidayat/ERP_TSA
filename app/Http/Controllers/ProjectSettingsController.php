<?php

namespace App\Http\Controllers;

use App\Models\ProjectClient;
use App\Models\ProjectType;
use App\Services\ProjectSchedule;
use App\Services\ProjectTemplates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProjectSettingsController extends Controller
{
    public const SECTIONS = [
        'clients' => ['Client', ProjectClient::class],
        'types' => ['Jenis Project', ProjectType::class],
    ];

    public function index(Request $request, string $section = 'clients'): View
    {
        [$label, $model] = self::SECTIONS[$section];
        $edit = $request->validate(['edit' => ['nullable', 'integer', 'min:1']])['edit'] ?? null;
        $record = $edit ? $model::findOrFail($edit) : new $model(['is_active' => true]);
        $records = $model::withCount('projects')->orderByDesc('is_active')->orderBy('name')->paginate(20)->withQueryString();
        $templateCounts = $section === 'types'
            ? DB::table('project_type_milestones')->groupBy('project_type_id')->selectRaw('project_type_id, COUNT(*) as total')->pluck('total', 'project_type_id')
            : collect();

        return view('project::settings', compact('section', 'label', 'records', 'record', 'templateCounts'));
    }

    public function store(Request $request, string $section): RedirectResponse
    {
        [$label, $model] = self::SECTIONS[$section];
        $model::create($this->validated($request, new $model));

        return redirect()->route('project.settings', $section)->with('status', $label.' ditambahkan.');
    }

    public function update(Request $request, string $section, int $record): RedirectResponse
    {
        [$label, $model] = self::SECTIONS[$section];
        $item = $model::findOrFail($record);
        $item->update($this->validated($request, $item));

        return redirect()->route('project.settings', $section)->with('status', $label.' disimpan.');
    }

    public function template(ProjectType $type, ProjectTemplates $templates): View
    {
        return view('project::template', ['type' => $type, 'rows' => $templates->rows($type->id)]);
    }

    public function storeTemplate(Request $request, ProjectType $type): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(ProjectSchedule::KINDS))],
            'start_day' => ['required', 'integer', 'min:0', 'max:3650'],
            'duration_days' => ['nullable', 'required_if:kind,task', 'integer', 'min:1', 'max:3650'],
        ], ['duration_days.required_if' => 'Isi lama pekerjaan dalam hari.'], ['start_day' => 'Mulai hari ke-', 'duration_days' => 'Lama (hari)']);

        if (DB::table('project_type_milestones')->where('project_type_id', $type->id)->count() >= ProjectTemplates::MAX_ROWS) {
            throw ValidationException::withMessages(['name' => 'Template paling banyak '.ProjectTemplates::MAX_ROWS.' baris.']);
        }

        DB::table('project_type_milestones')->insert([
            'project_type_id' => $type->id, 'name' => $data['name'], 'kind' => $data['kind'], 'start_day' => $data['start_day'],
            'duration_days' => $data['kind'] === 'task' ? $data['duration_days'] : 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('project.settings.template', $type)->with('status', 'Baris template ditambahkan.');
    }

    public function destroyTemplate(ProjectType $type, int $row): RedirectResponse
    {
        abort_unless(DB::table('project_type_milestones')->where('project_type_id', $type->id)->where('id', $row)->delete(), 404);

        return redirect()->route('project.settings.template', $type)->with('status', 'Baris template dihapus.');
    }

    private function validated(Request $request, Model $record): array
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => mb_strtoupper(trim($request->input('code')))]);
        }

        $table = $record instanceof ProjectClient ? 'project_clients' : 'project_types';
        $rules = [
            'code' => ['required', 'string', 'alpha_dash:ascii', 'max:30', Rule::unique($table, 'code')->ignore($record)],
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['required', 'boolean'],
        ];
        if ($record instanceof ProjectClient) {
            $rules['name'][] = Rule::unique('project_clients', 'name')->ignore($record);
        } else {
            $rules['category'] = ['nullable', Rule::in(array_keys(ProjectType::CATEGORIES))];
        }

        return $request->validate($rules, [], ['category' => 'Kategori']);
    }
}
