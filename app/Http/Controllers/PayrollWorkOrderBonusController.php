<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Project;
use App\Services\PayrollProjectWorkOrders;
use App\Services\PayrollWorkOrderBonuses;
use App\Services\ProjectFieldWork;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PayrollWorkOrderBonusController extends Controller
{
    public function index(Request $request, PayrollPeriod $period, PayrollWorkOrderBonuses $bonuses, PayrollProjectWorkOrders $workOrders): View
    {
        $summary = $bonuses->summary($period);
        if ($request->boolean('legacy') || $request->hasAny(['entry', 'copy'])) {
            return $this->history($request, $period, $bonuses, $summary);
        }

        $data = $request->validate(['project' => ['nullable', 'integer'], 'tab' => ['nullable', 'in:entry,settings']]);
        $projects = Project::references($request->user(), openOnly: false, from: 'hris');
        $project = isset($data['project']) && isset($projects[$data['project']]) ? Project::findOrFail($data['project']) : null;
        $scheme = $project ? $workOrders->scheme($project) : null;
        $tab = $data['tab'] ?? 'entry';
        $projectEntries = $summary['project_entries'];
        $entries = $project && $tab === 'entry'
            ? $projectEntries->where('project_id', $project->id)->keyBy('employee_id')
            : collect();
        $canEdit = $period->isOpen() && $request->user()->can('hris.settings.manage');
        $members = $scheme && $tab === 'entry' && $canEdit ? $workOrders->members($project, $period)->orderBy('full_name')->orderBy('employees.id')
            ->simplePaginate(PayrollProjectWorkOrders::PAGE_SIZE, ['employees.id', 'full_name', 'employee_number'])->withQueryString() : null;
        $fieldCounts = $members ? app(ProjectFieldWork::class)->completedOrderCounts($project, $period->starts_on->toDateString(), $period->ends_on->toDateString()) : collect();
        $archivedEntries = $members && $entries->isNotEmpty()
            ? $entries->except($workOrders->members($project, $period)->whereIn('employees.id', $entries->keys())->pluck('employees.id')->all())
            : collect();
        $projectSummaries = $project === null
            ? $workOrders->projectSummaries($period, array_map('intval', array_keys($projects)), $projectEntries)
            : collect();

        return view('hris::payroll.work-order-bonuses', [
            'period' => $period, 'project' => $project, 'projects' => $projects, 'scheme' => $scheme, 'tab' => $tab,
            'members' => $members, 'entries' => $entries, 'fieldCounts' => $fieldCounts, 'archivedEntries' => $archivedEntries, 'canEdit' => $canEdit,
            'summary' => $summary, 'projectSummaries' => $projectSummaries,
            'projectsAvailable' => Project::available($request->user(), 'hris'),
            'hasHistory' => $summary['individual_count'] > 0 || $summary['legacy_count'] > 0,
        ]);
    }

    public function saveScheme(Request $request, PayrollPeriod $period, Project $project, PayrollProjectWorkOrders $workOrders): RedirectResponse
    {
        abort_unless(Project::available($request->user(), 'hris'), 403);
        $version = $request->validate(['scheme_version' => ['required', 'integer', 'min:0']])['scheme_version'];
        $workOrders->saveScheme($period, $project, $this->schemeData($request), (int) $version);

        return redirect()->route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $project])
            ->with('status', 'Skema Bonus WO '.$project->name.' disimpan.');
    }

    public function saveCounts(Request $request, PayrollPeriod $period, Project $project, PayrollProjectWorkOrders $workOrders): RedirectResponse
    {
        abort_unless(Project::available($request->user(), 'hris'), 403);
        $data = $request->validate([
            'scheme_version' => ['required', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1'],
            'refresh_scheme' => ['nullable', 'boolean'],
            'counts' => ['sometimes', 'array', 'max:'.PayrollProjectWorkOrders::PAGE_SIZE],
            'counts.*' => ['nullable', 'integer', 'between:0,100000'],
        ], attributes: ['counts.*' => 'jumlah WO']);
        $count = $workOrders->saveCounts($period, $project, $data['counts'] ?? [], (int) $data['scheme_version'], $request->boolean('refresh_scheme'), $request->user()->id);

        return redirect()->route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $project, 'page' => $data['page'] ?? 1])
            ->with('status', $count ? "WO {$count} karyawan pada {$project->name} disimpan." : 'Belum ada perubahan jumlah WO.');
    }

    public function removeCount(Request $request, PayrollPeriod $period, Project $project, int $employee, PayrollProjectWorkOrders $workOrders): RedirectResponse
    {
        abort_unless(Project::available($request->user(), 'hris'), 403);
        $workOrders->remove($period, $project, $employee);

        return redirect()->route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $project])->with('status', 'Catatan WO karyawan dihapus.');
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function history(Request $request, PayrollPeriod $period, PayrollWorkOrderBonuses $bonuses, array $summary): View
    {
        $data = $request->validate(['entry' => ['nullable', 'integer'], 'copy' => ['nullable', 'integer']]);
        $entries = $bonuses->entries($period);
        $entry = isset($data['entry']) ? $entries->firstWhere('id', $data['entry']) ?? abort(404) : null;
        $preset = isset($data['copy']) ? $entries->firstWhere('id', $data['copy']) ?? abort(404) : null;
        $canEdit = $period->isOpen() && $request->user()->can('hris.settings.manage');

        return view('hris::payroll.work-order-history', [
            'period' => $period, 'canEdit' => $canEdit, 'entries' => $entries, 'entry' => $entry, 'preset' => $entry ?? $preset,
            'summary' => $summary, 'projectsAvailable' => Project::available($request->user(), 'hris'),
            'employees' => $canEdit ? Employee::employedDuring($period->starts_on, $period->ends_on)->orderBy('full_name')
                ->get(['id', 'full_name', 'employee_number'])->mapWithKeys(fn (Employee $employee) => [$employee->id => $employee->full_name.' ('.$employee->employee_number.')']) : collect(),
            'teams' => $bonuses->teams($period),
            'legacyEntries' => $bonuses->legacyRows($period)->join('employees', 'employees.id', '=', 'payroll_work_order_bonuses.employee_id')
                ->orderBy('full_name')->get(['payroll_work_order_bonuses.*', 'employees.full_name']),
        ]);
    }

    public function store(Request $request, PayrollPeriod $period, PayrollWorkOrderBonuses $bonuses): RedirectResponse
    {
        $bonuses->save($period, $this->data($request), $request->user()->id);

        return redirect()->route('hris.payroll.wo-bonuses.index', $period)->with('status', 'Catatan WO karyawan disimpan.');
    }

    public function update(Request $request, PayrollPeriod $period, int $entry, PayrollWorkOrderBonuses $bonuses): RedirectResponse
    {
        $bonuses->save($period, $this->data($request), $request->user()->id, $entry);

        return redirect()->route('hris.payroll.wo-bonuses.index', $period)->with('status', 'Catatan WO karyawan diperbarui.');
    }

    public function preview(Request $request, PayrollPeriod $period, PayrollWorkOrderBonuses $bonuses): RedirectResponse
    {
        $data = $this->data($request);
        $employee = $bonuses->employeeForPeriod($period, $data['employee_id']);
        $entry = $request->validate(['entry' => ['nullable', 'integer']])['entry'] ?? null;

        return redirect()->route('hris.payroll.wo-bonuses.index', ['period' => $period, 'legacy' => 1, 'entry' => $entry])
            ->withInput()->with('wo_preview', PayrollWorkOrderBonuses::calculateEmployee($data) + ['employee' => $employee->full_name]);
    }

    public function destroy(PayrollPeriod $period, int $entry, PayrollWorkOrderBonuses $bonuses): RedirectResponse
    {
        DB::transaction(function () use ($period, $entry, $bonuses) {
            $locked = $period->lockForBonusEdit();
            abort_unless($bonuses->entryRows($locked)->where('id', $entry)->delete() === 1, 404);
            $locked->invalidateCalculation();
        });

        return redirect()->route('hris.payroll.wo-bonuses.index', $period)->with('status', 'Catatan WO karyawan dihapus.');
    }

    public function destroyTeam(PayrollPeriod $period, int $team, PayrollWorkOrderBonuses $bonuses): RedirectResponse
    {
        DB::transaction(function () use ($period, $team, $bonuses) {
            $locked = $period->lockForBonusEdit();
            abort_unless($bonuses->teamRows($locked)->where('id', $team)->delete() === 1, 404);
            $locked->invalidateCalculation();
        });

        return redirect()->route('hris.payroll.wo-bonuses.index', $period)->with('status', 'Catatan WO tim lama dihapus.');
    }

    private function data(Request $request): array
    {
        $entry = $request->validate([
            'employee_id' => ['required', 'integer'],
            'wo_count' => ['required', 'integer', 'between:0,100000'],
        ], attributes: ['employee_id' => 'karyawan', 'wo_count' => 'total WO']);

        return array_map('intval', $entry) + $this->schemeData($request);
    }

    private function schemeData(Request $request): array
    {
        $toNumber = fn ($value) => is_string($value) && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $value) ? str_replace('.', '', $value) : $value;
        $useBase = $request->input('use_tier_base');
        $bonusMode = $request->input('bonus_mode');
        $baseEnabled = in_array($useBase, [1, '1', true], true);
        $feeTiered = $bonusMode === 'tier';
        $needsTiers = $baseEnabled || $feeTiered;
        $tiers = $request->input('tiers');
        $request->merge([
            'vendor_rate' => $toNumber($request->input('vendor_rate')),
            'flat_fee' => $bonusMode === 'flat' ? $toNumber($request->input('flat_fee')) : null,
            'tiers' => is_array($tiers) && $needsTiers ? array_values(array_map(fn ($tier) => is_array($tier) ? [
                'min' => $tier['min'] ?? null,
                'base' => $baseEnabled ? $toNumber($tier['base'] ?? null) : null,
                'fee' => $feeTiered ? $toNumber($tier['fee'] ?? null) : null,
            ] : $tier, $tiers)) : ($needsTiers ? $tiers : []),
        ]);
        $data = $request->validate([
            'vendor_rate' => ['nullable', 'integer', 'between:0,100000000'],
            'use_tier_base' => ['required', 'boolean'],
            'bonus_mode' => ['required', 'in:tier,flat,none'],
            'flat_fee' => [$bonusMode === 'flat' ? 'required' : 'nullable', 'integer', 'between:0,10000000'],
            'tiers' => [$needsTiers ? 'required' : 'array', 'array', 'max:'.PayrollWorkOrderBonuses::MAX_TIERS],
            'tiers.0.min' => $needsTiers ? ['required', 'integer', 'in:0'] : [],
            'tiers.*' => ['required', 'array:min,base,fee'],
            'tiers.*.min' => ['required', 'integer', 'between:0,100000'],
            'tiers.*.base' => [$baseEnabled ? 'required' : 'nullable', 'integer', 'between:0,100000000'],
            'tiers.*.fee' => [$feeTiered ? 'required' : 'nullable', 'integer', 'between:0,10000000'],
        ], attributes: [
            'vendor_rate' => 'harga vendor per WO',
            'flat_fee' => 'tarif bonus per WO', 'tiers' => 'tier', 'tiers.*.min' => 'ambang WO',
            'tiers.*.base' => 'gaji pokok tier', 'tiers.*.fee' => 'tarif bonus tier',
        ]);

        $validatedTiers = $data['tiers'] ?? [];
        $previous = -1;
        foreach ($validatedTiers as $index => $tier) {
            if ((int) $tier['min'] <= $previous) {
                throw ValidationException::withMessages(['tiers.'.$index.'.min' => 'Ambang WO harus lebih besar dari tier sebelumnya.']);
            }
            $previous = (int) $tier['min'];
        }

        return [
            'vendor_rate' => $data['vendor_rate'] === null ? null : (int) $data['vendor_rate'],
            'use_tier_base' => $baseEnabled,
            'bonus_mode' => $bonusMode,
            'flat_fee' => $data['flat_fee'] === null ? null : (int) $data['flat_fee'],
            'tiers' => array_map(fn (array $tier) => [
                'min' => (int) $tier['min'],
                'base' => $baseEnabled ? (int) $tier['base'] : null,
                'fee' => $feeTiered ? (int) $tier['fee'] : null,
            ], $validatedTiers),
        ];
    }
}
