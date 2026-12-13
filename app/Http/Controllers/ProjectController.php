<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectClient;
use App\Models\ProjectType;
use App\Models\WorkSite;
use App\Services\InventoryAccess;
use App\Services\ModuleConnections;
use App\Services\ModuleRegistry;
use App\Services\ProjectFieldWork;
use App\Services\ProjectFinance;
use App\Services\ProjectFtth;
use App\Services\ProjectOperations;
use App\Services\ProjectQuality;
use App\Services\ProjectRemoval;
use App\Services\ProjectReports;
use App\Services\ProjectSchedule;
use App\Services\ProjectStages;
use App\Services\ProjectTemplates;
use App\Services\ProjectWorkflow;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProjectController extends Controller
{
    private const NET_DEBIT = 'CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)';

    public function index(Request $request): View
    {
        $counts = Project::query()->toBase()->selectRaw('status, COUNT(*) as count')->groupBy('status')->pluck('count', 'status');
        $listing = $this->listing($request);
        $access = $listing['access'];
        $today = today();
        $agenda = DB::table('project_milestones as s')->join('projects as p', 'p.id', '=', 's.project_id')
            ->whereIn('p.status', Project::OPEN)->whereNull('s.completed_on')
            ->whereBetween('s.due_on', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])
            ->orderBy('s.due_on')->orderBy('s.id')->limit(5)
            ->get(['s.project_id', 's.name', 's.kind', 's.due_on', 'p.name as project_name']);
        $team = $access['employees'] ? Employee::where('employment_status', 'active')->whereHas('projects', fn ($projects) => $projects->open())->count() : null;
        $assets = $access['assets'] ? Asset::whereIn('status', ['available', 'assigned'])->whereHas('project', fn ($projects) => $projects->open())->count() : null;
        $budget = $access['finance'] ? Project::sum('budget') : null;
        $expense = $access['finance'] ? (int) $this->journalLines()->whereNotNull('j.project_id')->where('a.type', 'expense')->sum(DB::raw(self::NET_DEBIT)) : null;

        return view('project::portfolio', [
            ...$listing,
            'title' => 'Overview Project',
            'recent' => true,
            ...compact('counts', 'today', 'agenda', 'team', 'assets', 'budget', 'expense'),
            'attention' => app(ProjectStages::class)->attention($request->user()),
        ]);
    }

    public function projects(Request $request): View
    {
        return view('project::portfolio', [...$this->listing($request), 'title' => 'Daftar Project', 'recent' => false, 'report' => false]);
    }

    public function report(Request $request, ModuleRegistry $modules, ProjectReports $reports): View
    {
        abort_unless($modules->isActive('project'), 403);
        $listing = $this->listing($request);

        return view('project::portfolio', [
            ...$listing, 'title' => 'Laporan Project', 'recent' => false, 'report' => true,
            'metrics' => $reports->portfolio($listing['projects']->getCollection(), $listing['access']['finance']),
        ]);
    }

    public function guide(): View
    {
        return view('project::guide');
    }

    private function listing(Request $request): array
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(Project::STATUSES))],
            'project_id' => Project::referenceRules($request->user(), openOnly: false),
            'project_client_id' => ['nullable', 'integer', 'exists:project_clients,id'],
            'project_type_id' => ['nullable', 'integer', 'exists:project_types,id'],
        ]);
        $access = $this->sourceAccess($request);
        $projects = Project::with(['clientRecord:id,code,name', 'projectType:id,code,name', 'workSite:id,name', 'workSites:id,code,name'])
            ->when($filters['project_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when($filters['project_client_id'] ?? null, fn ($query, $id) => $query->where('project_client_id', $id))
            ->when($filters['project_type_id'] ?? null, fn ($query, $id) => $query->where('project_type_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $term = '%'.$search.'%';
                $query->where(fn ($project) => $project->where('code', 'like', $term)->orWhere('name', 'like', $term)
                    ->orWhereHas('clientRecord', fn ($client) => $client->where('name', 'like', $term)->orWhere('code', 'like', $term))
                    ->orWhere(fn ($legacy) => $legacy->whereNull('project_client_id')->where('client', 'like', $term)));
            })
            ->when($access['employees'], fn ($query) => $query->withCount(['employees as team_count' => fn ($employees) => $employees->where('employment_status', 'active')]))
            ->when($access['assets'], fn ($query) => $query->withCount(['assets as asset_count' => fn ($assets) => $assets->whereIn('status', ['available', 'assigned'])]))
            ->when($access['finance'], fn ($query) => $query->addSelect(['expense' => $this->journalLines()->selectRaw('COALESCE(SUM('.self::NET_DEBIT.'), 0)')
                ->whereColumn('j.project_id', 'projects.id')->where('a.type', 'expense')]))
            ->orderByDesc('starts_on')->orderByDesc('id')->paginate(20)->withQueryString();

        return compact('projects', 'filters', 'access') + [
            'clientFilters' => ProjectClient::orderBy('code')->orderBy('name')->get(['id', 'code', 'name'])->pluck('label', 'id'),
            'typeFilters' => ProjectType::orderBy('code')->get(['id', 'code', 'name'])->pluck('label', 'id'),
        ];
    }

    public function show(Request $request, Project $project, ProjectSchedule $schedule, ProjectFieldWork $field, ProjectQuality $quality, ProjectFinance $finance, ProjectReports $reports, ProjectFtth $ftth, ProjectOperations $operations): View
    {
        $project->load(['clientRecord', 'projectType', 'workSite', 'workSites', 'pic:id,full_name,employee_number']);
        $access = $this->sourceAccess($request);
        $tabs = ['overview' => 'Overview', 'milestones' => 'Milestone', 'timeline' => 'Timeline', 'gantt' => 'Gantt Chart', 'calendar' => 'Kalender', 'work' => 'Pekerjaan', 'field' => 'Lapangan', 'quality' => 'Kualitas & BAST'];
        if ($access['employees']) {
            $tabs['employees'] = 'Tim';
        }
        if ($access['assets']) {
            $tabs['assets'] = 'Aset';
        }
        if ($access['materials'] || $access['finance']) {
            $tabs['inventory'] = 'Material';
        }
        if ($access['finance']) {
            $tabs['finance'] = 'Keuangan';
        }
        if ($request->user()->can('project.documents.view')) {
            $tabs['contract'] = 'Kontrak & SPK';
        }
        if ($ftth->applies($project)) {
            $tabs['ftth'] = 'FTTH';
        }
        if ($request->user()->can('project.funds.view')) {
            $tabs['funds'] = 'Dana';
        }
        if ($request->user()->can('project.reports.view')) {
            $tabs['report'] = 'Laporan';
        }
        $tabs += $operations->tabs($project, $request->user());
        $workflow = ProjectWorkflow::of($project);
        $stages = collect(ProjectWorkflow::visibleStages($project))
            ->map(fn (array $stage) => [$stage[0], collect($stage[1])->filter(fn (string $key) => isset($tabs[$key]))
                ->mapWithKeys(fn (string $key) => [$key => ProjectWorkflow::tabLabel($workflow, $key, $tabs[$key])])->all()])
            ->filter(fn (array $stage) => $stage[1] !== []);
        $tabs = $stages->flatMap(fn (array $stage) => $stage[1])->all();
        $tab = $request->string('tab')->toString();
        $tab = $tab === 'spk' ? 'contract' : $tab;
        $tab = isset($tabs[$tab]) ? $tab : 'overview';
        $stage = $stages->search(fn (array $group) => isset($group[1][$tab]));
        $milestones = $schedule->rows($project)->where('kind', 'milestone');
        $milestoneCount = (clone $milestones)->count();
        $done = (clone $milestones)->whereNotNull('completed_on')->count();
        $activeEmployees = $project->employees()->where('employment_status', 'active');
        $activeAssets = $project->assets()->whereIn('status', ['available', 'assigned']);
        $data = [
            'stages' => $stages, 'stage' => $stage, 'workflow' => $workflow,
            'project' => $project, 'tabs' => $tabs, 'tab' => $tab, 'access' => $access,
            'teamCount' => $access['employees'] ? $activeEmployees->count() : null,
            'assetCount' => $access['assets'] ? $activeAssets->count() : null,
            'progress' => $milestoneCount ? (int) round(100 * $done / $milestoneCount) : 0,
            'done' => $done, 'milestoneCount' => $milestoneCount,
        ];

        if ($access['finance']) {
            $lines = $this->journalLines()->where('j.project_id', $project->id);
            $cashMovements = (clone $lines)->where('a.is_cash', true)->whereIn('j.cash_flow', ['operating', 'investing'])
                ->selectRaw('-SUM('.self::NET_DEBIT.') as outflow')->groupBy('j.id');

            $data += [
                'expense' => (int) (clone $lines)->where('a.type', 'expense')->sum(DB::raw(self::NET_DEBIT)),
                'cashOut' => (int) DB::query()->fromSub($cashMovements, 'cash_movements')->where('outflow', '>', 0)->sum('outflow'),
            ];
            if ($tab === 'finance') {
                $data['journals'] = DB::table('accounting_journals as j')->where('j.project_id', $project->id)
                    ->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
                    ->groupBy('j.id', 'j.date', 'j.description', 'j.source')->orderByDesc('j.date')->orderByDesc('j.id')
                    ->selectRaw('j.id, j.date, j.description, j.source, SUM(l.debit) as total')->paginate(20)->withQueryString();
                $data['budgets'] = DB::table('accounting_budgets as b')->join('accounting_accounts as a', 'a.id', '=', 'b.account_id')
                    ->where('b.project_id', $project->id)->orderByDesc('b.month')->limit(20)->get(['b.month', 'b.amount', 'a.code', 'a.name']);
            }
            if ($tab === 'inventory') {
                $data['movements'] = (clone $lines)->where('a.report_group', 'inventory')
                    ->select('j.date', 'j.description', 'a.code', 'a.name', 'l.debit', 'l.credit')
                    ->orderByDesc('j.date')->orderByDesc('j.id')->paginate(20)->withQueryString();
            }
        }
        if ($tab === 'milestones' || $tab === 'overview') {
            $data['milestones'] = $milestones->orderBy('due_on')->orderBy('id')->paginate($tab === 'overview' ? 5 : 20)->withQueryString();
        }
        if ($tab === 'employees') {
            $data['employees'] = $project->employees()->orderBy('full_name')->paginate(20)->withQueryString();
            $data['teams'] = $this->teams($project);
            $data['teamAreas'] = DB::table('project_areas')->where('project_id', $project->id)->orderBy('code')->get(['id', 'code', 'name'])->mapWithKeys(fn (object $area) => [$area->id => $area->code.' · '.$area->name])->all();
            $data['projectEmployees'] = $project->employees()->where('employment_status', 'active')->orderBy('full_name')
                ->get(['employees.id', 'full_name', 'employee_number'])->mapWithKeys(fn (Employee $employee) => [$employee->id => $employee->full_name.' · '.$employee->employee_number])->all();
            $data['employeeChoices'] = $request->user()->can('hris.employee.manage') && in_array($project->status, Project::OPEN, true)
                ? Employee::where('employment_status', 'active')->whereNotIn('id', $project->employees()->select('employees.id'))->orderBy('full_name')
                    ->get(['id', 'full_name', 'employee_number'])->mapWithKeys(fn (Employee $employee) => [$employee->id => $employee->employee_number.' · '.$employee->full_name])->all()
                : [];
        }
        if ($tab === 'assets') {
            $data['assets'] = $project->assets()->with('item')->orderBy('asset_tag')->paginate(20)->withQueryString();
            $data['assetChoices'] = $request->user()->can('asset.projects.manage') && in_array($project->status, Project::OPEN, true)
                ? Asset::query()->whereNull('project_id')->whereIn('status', ['available', 'assigned'])->with('item:id,name')->orderBy('asset_tag')
                    ->get(['id', 'asset_tag', 'asset_item_id'])->mapWithKeys(fn (Asset $asset) => [$asset->id => $asset->asset_tag.' · '.$asset->item->name])->all()
                : [];
        }

        $data += match ($tab) {
            'timeline' => $schedule->timeline($project),
            'gantt' => $schedule->gantt($request, $project),
            'calendar' => $schedule->calendar($request, $project),
            'contract' => [
                'orders' => DB::table('project_work_orders')->where('project_id', $project->id)->where('kind', 'spk')
                    ->orderByDesc('issued_on')->orderByDesc('id')->paginate(20)->withQueryString(),
                'purchaseOrders' => DB::table('project_work_orders')->where('project_id', $project->id)->where('kind', 'po')
                    ->orderByDesc('issued_on')->orderByDesc('id')->paginate(20, ['*'], 'po_page')->withQueryString(),
                'contracts' => DB::table('project_contracts')->where('project_id', $project->id)->orderBy('signed_on')->orderBy('id')->get(),
                'terms' => DB::table('project_payment_terms')->where('project_id', $project->id)->orderByRaw('planned_on IS NULL')->orderBy('planned_on')->orderBy('id')->get(),
                'rates' => DB::table('project_rates')->where('project_id', $project->id)->orderByDesc('is_active')->orderBy('code')->get(),
            ],
            default => [],
        };
        if ($tab === 'timeline') {
            $data['templateRows'] = $project->project_type_id ? DB::table('project_type_milestones')->where('project_type_id', $project->project_type_id)->count() : 0;
        }
        if ($tab === 'overview' && $access['employees']) {
            $data['teamSummary'] = $this->teams($project);
        }
        $data += $field->tabData($request, $project, $tab, $access);
        $data += $quality->tabData($request, $project, $tab, $access);
        $data += $finance->tabData($request, $project, $tab, $access);
        $data += $reports->tabData($request, $project, $tab, $access);
        $data += $ftth->tabData($project, $tab, $access);
        if ($tab === 'overview' && $workflow !== 'nro') {
            $data['opsSummary'] = $operations->overview($project, $request->user());
        }
        if (isset(ProjectOperations::TABS[$tab]) || ($tab === 'inventory' && $workflow !== 'nro')) {
            $data += $operations->tabData($request, $project, $tab);
        }
        if ($tab === 'overview') {
            $data['stageCards'] = collect(app(ProjectStages::class)->forProject($project, $request->user(), $data['fieldSummary'], $data['approvedProgress'] ?? null, $access['materials']))
                ->filter(fn (array $card) => $stages->has($card['key']))
                ->map(fn (array $card) => ['tab' => array_key_first($stages[$card['key']][1])] + $card)->values()->all();
        }

        return view('project::show', $data);
    }

    /**
     * Field crews with their foreman and members.
     *
     * @return Collection<int, object>
     */
    private function teams(Project $project): Collection
    {
        $teams = DB::table('project_teams as t')->leftJoin('employees as l', 'l.id', '=', 't.leader_employee_id')
            ->leftJoin('project_areas as a', 'a.id', '=', 't.project_area_id')->where('t.project_id', $project->id)->orderBy('t.name')
            ->get(['t.id', 't.name', 't.leader_employee_id', 't.project_area_id', 'l.full_name as leader_name', 'a.code as area_code']);
        $members = DB::table('project_team_members as m')->join('employees as e', 'e.id', '=', 'm.employee_id')
            ->whereIn('m.project_team_id', $teams->pluck('id'))->orderBy('e.full_name')
            ->get(['m.project_team_id', 'e.id', 'e.full_name', 'e.employee_number'])->groupBy('project_team_id');

        return $teams->each(fn (object $team) => $team->members = $members->get($team->id, collect()));
    }

    private function journalLines(): Builder
    {
        return DB::table('accounting_journals as j')->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id');
    }

    private function sourceAccess(Request $request): array
    {
        $connections = app(ModuleConnections::class);

        return [
            'employees' => $request->user()->can('hris.employee.view') && $connections->linked('hris', 'project'),
            'assets' => $request->user()->can('asset.view') && $connections->linked('asset', 'project'),
            'finance' => $request->user()->can('accounting.view') && $request->user()->can('project.amounts.view') && $connections->linked('accounting', 'project'),
            'materials' => InventoryAccess::can($request->user(), 'inventory.view') && $connections->linked('inventory', 'project'),
        ];
    }

    public function create(): View
    {
        return $this->form(new Project(['status' => 'planning', 'starts_on' => today()]));
    }

    public function edit(Project $project): View
    {
        return $this->form($project);
    }

    private function form(Project $project): View
    {
        $selectedWorkSites = $this->currentWorkSiteIds($project);
        $available = fn (string $model, array $currentIds) => $model::query()
            ->where(fn ($options) => $options->where('is_active', true)->when($currentIds !== [], fn ($query) => $query->orWhereIn('id', $currentIds)));
        $inactive = fn (object $item) => $item->is_active ? '' : ' (Nonaktif)';
        $clients = $available(ProjectClient::class, array_filter([$project->project_client_id]))->orderBy('code')->orderBy('name')->get(['id', 'code', 'name', 'is_active'])
            ->mapWithKeys(fn (ProjectClient $client) => [$client->id => $client->label.$inactive($client)]);
        $types = $available(ProjectType::class, array_filter([$project->project_type_id]))->orderBy('code')->get(['id', 'code', 'name', 'category', 'is_active'])
            ->mapWithKeys(fn (ProjectType $type) => [$type->id => $type->label.' · '.strtok(ProjectWorkflow::TYPES[$type->category] ?? ProjectWorkflow::TYPES[ProjectWorkflow::DEFAULT], ' ').$inactive($type)]);
        $workSites = $available(WorkSite::class, $selectedWorkSites)->orderBy('name')->get(['id', 'code', 'name', 'is_active']);
        $picChoices = app(ModuleConnections::class)->linked('hris', 'project')
            ? Employee::query()->where(fn ($employees) => $employees->where('employment_status', 'active')
                ->when($project->pic_employee_id, fn ($query, $id) => $query->orWhere('id', $id)))
                ->orderBy('full_name')->get(['id', 'full_name', 'employee_number'])
                ->mapWithKeys(fn (Employee $employee) => [$employee->id => $employee->full_name.' · '.$employee->employee_number])->all()
            : null;
        $templateTypes = DB::table('project_type_milestones')->distinct()->pluck('project_type_id')->map(fn ($id) => (int) $id)->all();
        $typeWorkflows = ProjectType::whereIn('id', $types->keys())->pluck('category', 'id')
            ->map(fn (?string $category) => isset(ProjectWorkflow::TYPES[$category]) ? $category : ProjectWorkflow::DEFAULT)->all();
        $workflow = ProjectWorkflow::of($project);
        $layouts = collect(ProjectWorkflow::TYPES)->map(fn (string $label, string $key) => ProjectWorkflow::layout($key))->all();

        return view('project::form', compact('project', 'clients', 'types', 'typeWorkflows', 'workflow', 'layouts', 'workSites', 'selectedWorkSites', 'picChoices', 'templateTypes'));
    }

    public function store(Request $request, ProjectTemplates $templates): RedirectResponse
    {
        [$data, $workSiteIds] = $this->validated($request);
        $useTemplate = $request->boolean('use_template');
        $added = 0;
        $project = DB::transaction(function () use ($data, $workSiteIds, $useTemplate, $templates, &$added) {
            $project = Project::create($data);
            $project->workSites()->sync($workSiteIds);
            if ($useTemplate) {
                $added = $templates->apply($project);
            }

            return $project;
        });

        return redirect()->route('project.show', $project)
            ->with('status', $added ? 'Project ditambahkan dengan '.$added.' jadwal dari template.' : 'Project ditambahkan.');
    }

    public function applyTemplate(Project $project, ProjectTemplates $templates): RedirectResponse
    {
        $added = $templates->apply($project);

        return redirect()->route('project.show', [$project, 'tab' => 'timeline'])
            ->with('status', $added ? $added.' jadwal dari template ditambahkan.' : 'Semua jadwal template sudah ada di project ini.');
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        [$data, $workSiteIds] = $this->validated($request, $project);
        DB::transaction(function () use ($project, $data, $workSiteIds) {
            $project->update($data);
            $project->workSites()->sync($workSiteIds);
        });

        return redirect()->route('project.show', $project)->with('status', 'Project diperbarui.');
    }

    public function destroy(Request $request, Project $project, ProjectRemoval $removal): RedirectResponse
    {
        $request->validate(['confirm_code' => ['required', Rule::in([$project->code])]], ['confirm_code.in' => 'Ketik kode project persis seperti tertulis untuk menghapus.'], ['confirm_code' => 'Kode project']);
        if ($links = $removal->links($project)) {
            throw ValidationException::withMessages(['confirm_code' => 'Project masih dipakai modul lain: '
                .collect($links)->map(fn (int $count, string $label) => $count.' '.$label)->implode(', ')
                .'. Ubah statusnya menjadi Dibatalkan, atau lepaskan dulu tautannya di modul tersebut.']);
        }
        $removal->delete($project);

        return redirect()->route('project.projects')->with('status', 'Project '.$project->code.' dihapus beserta seluruh datanya.');
    }

    /** @return array{0: array<string, mixed>, 1: list<int>} */
    private function validated(Request $request, ?Project $project = null): array
    {
        foreach (['budget', 'contract_value'] as $moneyField) {
            $amount = $request->input($moneyField);
            if (is_string($amount) && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $amount)) {
                $request->merge([$moneyField => str_replace('.', '', $amount)]);
            }
        }
        $picRules = ['prohibited'];
        if (app(ModuleConnections::class)->linked('hris', 'project')) {
            $currentPic = $project?->pic_employee_id;
            $picRules = ['nullable', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')
                ->where(fn ($choices) => $choices->where('employment_status', 'active')->when($currentPic, fn ($query) => $query->orWhere('id', $currentPic)))];
        }
        $code = Rule::unique('projects', 'code');
        if ($project) {
            $code->ignore($project);
        }

        $currentSiteIds = $this->currentWorkSiteIds($project);
        $reference = fn (string $table, array $currentIds) => ['nullable', 'integer', Rule::exists($table, 'id')
            ->where(fn ($choices) => $choices->where('is_active', true)->when($currentIds !== [], fn ($query) => $query->orWhereIn('id', $currentIds)))];

        $data = $request->validate([
            'code' => ['required', 'string', 'alpha_dash:ascii', 'max:30', $code],
            'name' => ['required', 'string', 'max:150'],
            'project_client_id' => $reference('project_clients', array_filter([$project?->project_client_id])),
            'project_type_id' => $reference('project_types', array_filter([$project?->project_type_id])),
            'work_site_id' => $reference('work_sites', $currentSiteIds),
            'work_site_ids' => ['nullable', 'array'],
            'work_site_ids.*' => ['integer', 'distinct', Rule::exists('work_sites', 'id')
                ->where(fn ($choices) => $choices->where('is_active', true)->when($currentSiteIds !== [], fn ($query) => $query->orWhereIn('id', $currentSiteIds)))],
            'status' => ['required', Rule::in(array_keys(Project::STATUSES))],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'description' => ['nullable', 'string', 'max:3000'],
            'budget' => $request->user()->can('accounting.view') && $request->user()->can('project.amounts.view') ? ['sometimes', 'required', 'integer', 'min:0', 'max:999999999999'] : ['prohibited'],
            'contract_value' => $request->user()->can('project.documents.view') && $request->user()->can('project.amounts.view') ? ['nullable', 'integer', 'min:0', 'max:999999999999'] : ['prohibited'],
            'pic_employee_id' => $picRules,
            'workflow' => ['nullable', Rule::in(array_keys(ProjectWorkflow::TYPES))],
            'parts' => ['nullable', 'array', 'max:200'],
            'parts.*' => ['string', 'max:80'],
        ], [], ['workflow' => 'Alur project', 'project_client_id' => 'Client', 'project_type_id' => 'Jenis Project', 'work_site_id' => 'Lokasi Kerja', 'work_site_ids' => 'Lokasi Project', 'work_site_ids.*' => 'Lokasi Project', 'contract_value' => 'Nilai kontrak', 'pic_employee_id' => 'PIC']);

        $typeId = array_key_exists('project_type_id', $data) ? $data['project_type_id'] : $project?->project_type_id;
        $typeWorkflow = $typeId ? ProjectType::whereKey($typeId)->value('category') : null;
        $typeWorkflow = isset(ProjectWorkflow::TYPES[$typeWorkflow]) ? $typeWorkflow : ($typeId ? ProjectWorkflow::DEFAULT : null);
        $workflow = $data['workflow'] ?? $typeWorkflow ?? ($project ? ProjectWorkflow::of($project) : ProjectWorkflow::DEFAULT);
        if ($typeWorkflow && $typeWorkflow !== $workflow) {
            throw ValidationException::withMessages(['project_type_id' => 'Jenis Project ini memakai alur '.ProjectWorkflow::TYPES[$typeWorkflow].'. Pilih jenis dengan alur '.ProjectWorkflow::TYPES[$workflow].' atau kosongkan.']);
        }
        $data['workflow'] = $workflow;
        if ($request->has('parts_submitted')) {
            $data['hidden_parts'] = array_values(array_diff(ProjectWorkflow::partKeys($workflow), $data['parts'] ?? []));
        }
        unset($data['parts']);

        if (isset($data['project_client_id'])) {
            $data['client'] = mb_substr(ProjectClient::findOrFail($data['project_client_id'])->name, 0, 120);
        } elseif (array_key_exists('project_client_id', $data) && $project?->project_client_id !== null) {
            $data['client'] = null;
        }

        $hasMultiInput = array_key_exists('work_site_ids', $data) || $request->has('work_sites_submitted');
        $hasSingleInput = array_key_exists('work_site_id', $data);
        if ($hasMultiInput) {
            $workSiteIds = array_values(array_unique(array_map('intval', $data['work_site_ids'] ?? [])));
        } elseif ($hasSingleInput) {
            $workSiteIds = $data['work_site_id'] ? [(int) $data['work_site_id']] : [];
        } else {
            $workSiteIds = $currentSiteIds;
        }

        unset($data['work_site_ids']);
        if ($workSiteIds !== []) {
            $data['work_site_id'] = $workSiteIds[0];
            $siteNames = WorkSite::whereIn('id', $workSiteIds)->orderBy('name')->pluck('name')->implode(', ');
            $data['location'] = mb_substr($siteNames, 0, 500);
        } elseif ($hasMultiInput || $hasSingleInput) {
            $data['work_site_id'] = null;
            if ($currentSiteIds !== []) {
                $data['location'] = null;
            }
        }

        return [$data, $workSiteIds];
    }

    /** @return list<int> */
    private function currentWorkSiteIds(?Project $project): array
    {
        if (! $project || ! $project->exists) {
            return [];
        }

        $ids = $project->workSites()->pluck('work_sites.id')->map(fn ($id) => (int) $id)->all();
        if ($ids === [] && $project->work_site_id) {
            $ids = [(int) $project->work_site_id];
        }

        return $ids;
    }

    public function milestone(Request $request, Project $project, ProjectSchedule $schedule): RedirectResponse
    {
        $data = $schedule->validated($request);
        DB::table('project_milestones')->insert($data + ['project_id' => $project->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', ProjectSchedule::KINDS[$data['kind']].' ditambahkan.');
    }

    public function editMilestone(Project $project, int $milestone, ProjectSchedule $schedule): View
    {
        $entry = $schedule->rows($project)->find($milestone);
        abort_unless($entry, 404);

        return view('project::schedule-edit', compact('project', 'entry'));
    }

    public function updateMilestone(Request $request, Project $project, int $milestone, ProjectSchedule $schedule): RedirectResponse
    {
        $entry = $schedule->rows($project)->where('id', $milestone);
        abort_unless($entry->exists(), 404);
        $entry->update($schedule->validated($request) + ['updated_at' => now()]);

        return redirect()->route('project.show', [$project, 'tab' => 'timeline'])->with('status', 'Jadwal project diperbarui.');
    }

    public function complete(Request $request, Project $project, int $milestone): RedirectResponse
    {
        $data = $request->validate(['done' => ['required', 'boolean']]);
        $row = DB::table('project_milestones')->where('project_id', $project->id)->where('id', $milestone);
        abort_unless($row->exists(), 404);
        $row->when($data['done'], fn (Builder $query) => $query->whereNull('completed_on'))
            ->update(['completed_on' => $data['done'] ? today()->toDateString() : null, 'updated_at' => now()]);

        return back()->with('status', 'Status jadwal diperbarui.');
    }

    public function assignEmployee(Request $request, Project $project): RedirectResponse
    {
        abort_unless($this->sourceAccess($request)['employees'], 403);
        $data = $request->validate(['employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')->where('employment_status', 'active')]]);
        DB::transaction(function () use ($project, $data) {
            Project::lockOpen($project->id);
            $project->employees()->syncWithoutDetaching([$data['employee_id']]);
        });

        return back()->with('status', 'Karyawan ditugaskan ke project.');
    }

    public function releaseEmployee(Request $request, Project $project, Employee $employee): RedirectResponse
    {
        abort_unless($this->sourceAccess($request)['employees'], 403);
        DB::transaction(function () use ($project, $employee) {
            Project::query()->whereKey($project)->lockForUpdate()->firstOrFail();
            $project->employees()->detach($employee->id);
            $teams = DB::table('project_teams')->where('project_id', $project->id)->pluck('id');
            DB::table('project_team_members')->whereIn('project_team_id', $teams)->where('employee_id', $employee->id)->delete();
            DB::table('project_teams')->whereIn('id', $teams)->where('leader_employee_id', $employee->id)->update(['leader_employee_id' => null, 'updated_at' => now()]);
        });

        return back()->with('status', 'Penugasan karyawan dilepas.');
    }

    public function assignAsset(Request $request, Project $project): RedirectResponse
    {
        abort_unless($this->sourceAccess($request)['assets'], 403);
        $data = $request->validate(['asset_id' => ['required', 'integer', 'exists:assets,id']]);
        DB::transaction(function () use ($project, $data) {
            Project::lockOpen($project->id);
            $asset = Asset::query()->lockForUpdate()->findOrFail($data['asset_id']);
            if ($asset->project_id || ! in_array($asset->status, ['available', 'assigned'], true)) {
                throw ValidationException::withMessages(['asset_id' => 'Pilih aset yang tersedia dan belum ditautkan ke project lain.']);
            }
            $asset->update(['project_id' => $project->id]);
        });

        return back()->with('status', 'Aset ditautkan ke project.');
    }

    public function releaseAsset(Request $request, Project $project, Asset $asset): RedirectResponse
    {
        abort_unless($this->sourceAccess($request)['assets'], 403);
        abort_unless($project->assets()->whereKey($asset)->update(['project_id' => null]), 404);

        return back()->with('status', 'Aset dilepas dari project.');
    }
}
