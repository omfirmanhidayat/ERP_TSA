<?php

namespace App\Http\Controllers;

use App\Models\ProjectClient;
use App\Models\ProjectType;
use App\Services\ProjectComponents;
use App\Services\ProjectSchedule;
use App\Services\ProjectTemplates;
use App\Services\ProjectWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProjectSettingsController extends Controller
{
    public const MAX_QC_ITEMS = 40;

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
        $componentCounts = $section === 'types'
            ? DB::table('project_type_components')->groupBy('project_type_id')->selectRaw('project_type_id, COUNT(*) as total')->pluck('total', 'project_type_id')
            : collect();

        return view('project::settings', compact('section', 'label', 'records', 'record', 'templateCounts', 'componentCounts'));
    }

    public function store(Request $request, string $section): RedirectResponse
    {
        [$label, $model] = self::SECTIONS[$section];
        $item = $model::create($this->validated($request, new $model));
        if ($item instanceof ProjectType) {
            app(ProjectComponents::class)->prepare($item);

            return redirect()->route('project.settings', $section)->with('status', $label.' ditambahkan dengan komponen pekerjaan dan jadwal standar '
                .ProjectWorkflow::TYPES[$item->category ?? ProjectWorkflow::DEFAULT].'. Sesuaikan lewat kolom Komponen pekerjaan.');
        }

        return redirect()->route('project.settings', $section)->with('status', $label.' ditambahkan.');
    }

    public function update(Request $request, string $section, int $record): RedirectResponse
    {
        [$label, $model] = self::SECTIONS[$section];
        $item = $model::findOrFail($record);
        $item->update($this->validated($request, $item));
        if ($item instanceof ProjectType && $item->wasChanged('category')) {
            $item->projects()->update(['workflow' => $item->category ?? ProjectWorkflow::DEFAULT, 'hidden_parts' => null]);
        }

        return redirect()->route('project.settings', $section)->with('status', $label.' disimpan.');
    }

    public function destroy(string $section, int $record): RedirectResponse
    {
        [$label, $model] = self::SECTIONS[$section];
        $item = $model::withCount('projects')->findOrFail($record);
        $stock = $section === 'clients' ? DB::table('inventory_movements')->where('project_client_id', $item->id)->count() : 0;
        if ($item->projects_count > 0 || $stock > 0) {
            throw ValidationException::withMessages(['delete' => $label.' '.$item->name.' masih dipakai '
                .collect([$item->projects_count ? $item->projects_count.' project' : null, $stock ? $stock.' transaksi stok Inventory' : null])->filter()->implode(' dan ')
                .'. Nonaktifkan saja agar tidak bisa dipilih lagi.']);
        }
        $item->delete();

        return redirect()->route('project.settings', $section)->with('status', $label.' '.$item->name.' dihapus.');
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

    public function qcTemplates(Request $request): View
    {
        $edit = $request->validate(['edit' => ['nullable', 'integer', 'min:1']])['edit'] ?? null;
        $record = $edit ? DB::table('project_qc_templates')->find($edit) : null;
        abort_if($edit && ! $record, 404);

        return view('project::qc-templates', [
            'templates' => DB::table('project_qc_templates as t')->leftJoin('project_qc_checks as c', 'c.project_qc_template_id', '=', 't.id')
                ->groupBy('t.id', 't.name', 't.items', 't.is_active', 't.created_at', 't.updated_at')->orderByDesc('t.is_active')->orderBy('t.name')
                ->selectRaw('t.*, COUNT(c.id) as checks_count')->get(),
            'record' => $record,
        ]);
    }

    public function storeQcTemplate(Request $request): RedirectResponse
    {
        DB::table('project_qc_templates')->insert($this->validatedQcTemplate($request) + ['created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('project.settings.qc')->with('status', 'Checklist QC ditambahkan.');
    }

    public function updateQcTemplate(Request $request, int $template): RedirectResponse
    {
        abort_unless(DB::table('project_qc_templates')->where('id', $template)->exists(), 404);
        DB::table('project_qc_templates')->where('id', $template)->update($this->validatedQcTemplate($request, $template) + ['updated_at' => now()]);

        return redirect()->route('project.settings.qc')->with('status', 'Checklist QC disimpan.');
    }

    public function destroyQcTemplate(int $template): RedirectResponse
    {
        $row = DB::table('project_qc_templates')->find($template);
        abort_unless($row, 404);
        if ($used = DB::table('project_qc_checks')->where('project_qc_template_id', $template)->count()) {
            throw ValidationException::withMessages(['delete' => 'Checklist '.$row->name.' sudah dipakai '.$used.' catatan QC. Nonaktifkan saja agar tidak bisa dipilih lagi.']);
        }
        DB::table('project_qc_templates')->where('id', $template)->delete();

        return redirect()->route('project.settings.qc')->with('status', 'Checklist QC '.$row->name.' dihapus.');
    }

    /** @return array{name: string, items: string, is_active: bool} */
    private function validatedQcTemplate(Request $request, ?int $ignore = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('project_qc_templates', 'name')->ignore($ignore)],
            'items' => ['required', 'string', 'max:5000'],
            'is_active' => ['required', 'boolean'],
        ], ['name.unique' => 'Nama checklist sudah dipakai.'], ['name' => 'Nama checklist', 'items' => 'Butir pemeriksaan']);
        $items = collect(preg_split('/\r\n|\r|\n/', $data['items']))->map(fn (string $item) => mb_substr(trim($item), 0, 200))->filter()->unique()->values();
        if ($items->isEmpty() || $items->count() > self::MAX_QC_ITEMS) {
            throw ValidationException::withMessages(['items' => 'Tulis 1 sampai '.self::MAX_QC_ITEMS.' butir, satu butir per baris.']);
        }

        return ['name' => $data['name'], 'items' => $items->toJson(JSON_UNESCAPED_UNICODE), 'is_active' => (bool) $data['is_active']];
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
            $rules['is_ftth'] = ['sometimes', 'boolean'];
        }

        return $request->validate($rules, [], ['category' => 'Kategori']);
    }
}
