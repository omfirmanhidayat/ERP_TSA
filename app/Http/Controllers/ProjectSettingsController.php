<?php

namespace App\Http\Controllers;

use App\Models\ProjectClient;
use App\Models\ProjectType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

        return view('project::settings', compact('section', 'label', 'records', 'record'));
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
        }

        return $request->validate($rules);
    }
}
