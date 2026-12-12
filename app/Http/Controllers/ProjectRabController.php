<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ModuleConnections;
use App\Services\ProjectRab;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectRabController extends Controller
{
    public function index(Request $request, ProjectRab $rab, ModuleConnections $connections): View
    {
        abort_unless($connections->linked('accounting', 'project'), 403);
        $filters = $request->validate([
            'project_id' => Project::referenceRules($request->user(), openOnly: false),
            'tab' => ['nullable', Rule::in(['estimate', 'comparison'])],
            'as_of' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $project = isset($filters['project_id']) ? Project::findOrFail($filters['project_id']) : null;
        $tab = $filters['tab'] ?? 'estimate';
        $asOf = $filters['as_of'] ?? today()->toDateString();
        $items = $project ? $rab->items($project) : collect();
        $canEdit = $request->user()->canAny(['project.plan.manage', 'accounting.budget.manage']);
        $accounts = $rab->expenseAccounts()->get(['id', 'code', 'name']);
        $choices = $accounts->mapWithKeys(fn (object $account) => [$account->id => $account->code.' · '.$account->name]);
        $defaults = array_intersect_key($accounts->pluck('id', 'code')->all(), array_flip(ProjectRab::DEFAULT_ACCOUNTS));
        $inventoryItems = $connections->linked('inventory', 'project')
            ? DB::table('inventory_items as i')->leftJoin('inventory_uoms as u', 'u.id', '=', 'i.base_uom_id')->where('i.is_active', true)
                ->orderBy('i.code')->get(['i.id', 'i.code', 'i.name', 'u.code as unit'])
            : collect();
        $comparison = $project && $tab === 'comparison' ? $rab->comparison($project, $items, $asOf) : collect();

        return view('project::rab.index', compact('project', 'tab', 'asOf', 'items', 'canEdit', 'choices', 'defaults', 'comparison', 'inventoryItems'));
    }

    public function update(Request $request, Project $project, ProjectRab $rab, ModuleConnections $connections): RedirectResponse
    {
        abort_unless($connections->linked('accounting', 'project') && $request->user()->canAny(['project.plan.manage', 'accounting.budget.manage']), 403);
        $rows = $request->input('items');
        if (is_array($rows) && count($rows) <= ProjectRab::MAX_ROWS) {
            foreach ($rows as &$item) {
                if (is_array($item)) {
                    $price = $item['unit_price'] ?? null;
                    if (is_string($price) && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $price)) {
                        $item['unit_price'] = str_replace('.', '', $price);
                    }
                    $quantity = $item['quantity'] ?? null;
                    if (is_scalar($quantity) && preg_match('/^\d{1,6}(?:[.,]\d{1,3})?$/D', (string) $quantity)) {
                        [$whole, $fraction] = array_pad(preg_split('/[.,]/', (string) $quantity), 2, '');
                        $item['quantity_milli'] = (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
                    } else {
                        unset($item['quantity_milli']);
                    }
                }
            }
            unset($item);
            $request->merge(['items' => $rows]);
        }
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'items' => ['required', 'array', 'min:1', 'max:'.ProjectRab::MAX_ROWS],
            'items.*' => ['required', 'array:category,description,unit,quantity,quantity_milli,unit_price,account_id,inventory_item_id'],
            'items.*.category' => ['required', Rule::in(array_keys(ProjectRab::CATEGORIES))],
            'items.*.description' => ['required', 'string', 'max:160'],
            'items.*.unit' => ['required', 'string', 'max:24'],
            'items.*.quantity' => ['required'],
            'items.*.quantity_milli' => ['required', 'integer', 'min:1', 'max:999999999'],
            'items.*.unit_price' => ['required', 'integer', 'min:0', 'max:999999999'],
            'items.*.account_id' => ['nullable', 'integer', Rule::exists('accounting_accounts', 'id')->where('type', 'expense')->where('is_control', false)],
            'items.*.inventory_item_id' => $connections->linked('inventory', 'project') ? ['nullable', 'integer', 'exists:inventory_items,id'] : ['prohibited'],
        ], ['items.*.quantity_milli.required' => 'Isi volume antara 0,001 dan 999.999,999 dengan maksimal tiga angka desimal.']);

        $rab->save($project, $data['items'], (int) $data['revision']);

        return redirect()->route('project.rab.index', ['project_id' => $project->id])->with('status', 'RAB disimpan.');
    }
}
