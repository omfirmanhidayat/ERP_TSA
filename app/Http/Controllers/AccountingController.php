<?php

namespace App\Http\Controllers;

use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Services\AccountingAccess;
use App\Services\AccountingAssetBridge;
use App\Services\AccountingAssetDisposal;
use App\Services\AccountingEntryTemplates;
use App\Services\AccountingLedger;
use App\Services\AccountingOverview;
use App\Services\AccountingReportAccounts;
use App\Services\AccountingStatements;
use App\Services\ModuleConnections;
use App\Services\ProjectRequirements;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountingController extends Controller
{
    public const SECTIONS = [
        'ledger' => ['General Ledger', 'receipt'],
        'payables' => ['Accounts Payable', 'arrow-out'],
        'receivables' => ['Accounts Receivable', 'arrow-in'],
        'invoicing' => ['Invoicing', 'edit'],
        'cash-bank' => ['Cash & Bank', 'bank'],
        'petty-cash' => ['Petty Cash', 'wallet'],
        'tax' => ['Tax', 'scale'],
        'budgeting' => ['Budgeting', 'wallet'],
        'income-cost' => ['Pendapatan & HPP', 'receipt'],
        'inventory' => ['Persediaan', 'box'],
        'fixed-assets' => ['Aset Tetap & Penyusutan', 'bank'],
        'asset-disposal' => ['Asset Disposal', 'arrow-out'],
        'accruals' => ['Akrual, Prabayar & PPh', 'scale'],
        'debt-equity' => ['Pinjaman & Ekuitas', 'wallet'],
        'reports' => ['Financial Reports', 'report'],
    ];

    public const JOURNAL_MAX_LINES = 30;

    public const LEDGER_TABS = ['journal' => 'Jurnal Buku Besar', 'trial' => 'Neraca Saldo', 'accounts' => 'Daftar Akun'];

    public const ASSET_TABS = ['register' => 'Register Aset', 'acquisitions' => 'Perolehan', 'depreciation' => 'Penyusutan', 'journals' => 'Jurnal Aset'];

    public const CREATE_FORMS = [
        'ledger' => ['Catat jurnal umum', 'accounting.ledger.edit'],
        'payables' => ['Catat tagihan supplier', 'accounting.documents.edit'],
        'invoicing' => ['Buat invoice pelanggan', 'accounting.documents.edit'],
        'cash-bank' => ['Catat transaksi kas & bank', 'accounting.cash.edit'],
        'petty-cash' => ['Catat transaksi Petty Cash', 'accounting.petty_cash.edit'],
        'income-cost' => ['Catat pendapatan & HPP', 'accounting.adjustments.edit'],
        'inventory' => ['Catat transaksi persediaan', 'accounting.adjustments.edit'],
        'accruals' => ['Catat akrual, prabayar & PPh', 'accounting.adjustments.edit'],
        'debt-equity' => ['Catat pinjaman & ekuitas', 'accounting.adjustments.edit'],
    ];

    public function overview(AccountingOverview $overview): View
    {
        return view('accounting::overview', $overview->build(CarbonImmutable::today()));
    }

    public function index(Request $request, AccountingLedger $ledger, string $section): View
    {
        abort_unless(AccountingAccess::canView($request->user(), $section), 403);
        $defaultFrom = ($section === 'fixed-assets' ? today()->startOfYear() : today()->startOfMonth())->toDateString();
        $defaultTo = ($section === 'fixed-assets' ? today()->endOfMonth() : today())->toDateString();
        $period = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.($request->input('from') ?: $defaultFrom)],
            'account' => ['nullable', 'integer', 'exists:accounting_accounts,id'],
            'project_id' => Project::referenceRules($request->user(), openOnly: false, from: 'accounting'),
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $from = $period['from'] ?? $defaultFrom;
        $to = $period['to'] ?? max($from, $defaultTo);
        $account = $period['account'] ?? null;
        $search = $period['search'] ?? null;
        $requestedTab = $request->query('tab');
        $ledgerTab = in_array($requestedTab, array_keys(self::LEDGER_TABS), true) ? $requestedTab : 'journal';
        $assetTab = in_array($requestedTab, array_keys(self::ASSET_TABS), true) ? $requestedTab : 'register';

        return view('accounting::index', [
            'section' => $section, 'from' => $from, 'to' => $to, 'selectedAccount' => $account, 'search' => $search,
            'asOf' => today()->toDateString(), 'ledgerTab' => $ledgerTab, 'assetTab' => $assetTab, 'selectedProject' => $period['project_id'] ?? null,
            'title' => self::SECTIONS[$section][0] ?? 'Overview',
            ...$this->formOptions(),
            'assetData' => $section === 'fixed-assets' && $assetTab !== 'journals' && $request->user()->can('asset.view') && app(AccountingAssetBridge::class)->enabled()
                ? app(AccountingAssetBridge::class)->page($from, $to, $assetTab, $search) : null,
            'data' => $ledger->page($section, $from, $to, $account, $search, $period['project_id'] ?? null),
        ]);
    }

    public function create(Request $request, string $section): View
    {
        [$title, $permission] = self::CREATE_FORMS[$section];
        Gate::authorize($permission);

        return view('accounting::create', [
            'section' => $section, 'title' => $title,
            'filters' => $request->only(['from', 'to', 'account', 'search', 'project_id']),
            'prefill' => in_array($section, ['invoicing', 'payables'], true) ? $this->projectPrefill($request, $section) : [],
            ...$this->formOptions(),
        ]);
    }

    /**
     * Values carried from a project payment term (invoice) or subcontract (bill), so the document is linked to it.
     *
     * @return array<string, int|string>
     */
    private function projectPrefill(Request $request, string $section): array
    {
        if (! app(ModuleConnections::class)->linked('accounting', 'project')) {
            return [];
        }
        $input = $request->validate(['term' => ['nullable', 'integer', 'min:1'], 'subcontract' => ['nullable', 'integer', 'min:1']]);
        if ($section === 'invoicing' && isset($input['term'])) {
            $term = DB::table('project_payment_terms as t')->join('projects as p', 'p.id', '=', 't.project_id')->leftJoin('project_clients as c', 'c.id', '=', 'p.project_client_id')
                ->where('t.id', $input['term'])->first(['t.*', 'p.code', 'p.name as project_name', 'p.contract_value', 'p.client', 'c.name as client_name']);
            if (! $term) {
                return [];
            }
            $gross = (int) round((int) $term->contract_value * (float) $term->percent / 100);
            $retention = (int) round($gross * (float) $term->retention_percent / 100);

            return array_filter([
                'project_payment_term_id' => $term->id, 'project_id' => $term->project_id, 'party' => $term->client_name ?? $term->client,
                'reference' => $term->code, 'amount' => $gross - $retention,
                'description' => $term->name.' · '.$term->project_name.($retention > 0 ? ' (retensi '.rtrim(rtrim(number_format((float) $term->retention_percent, 2, ',', '.'), '0'), ',').'% ditahan)' : ''),
            ], fn ($value) => $value !== null && $value !== '');
        }
        if ($section === 'payables' && isset($input['subcontract'])) {
            $subcontract = DB::table('project_subcontracts as s')->join('projects as p', 'p.id', '=', 's.project_id')->where('s.id', $input['subcontract'])->first(['s.*', 'p.code']);

            return $subcontract ? [
                'project_subcontract_id' => $subcontract->id, 'project_id' => $subcontract->project_id, 'party' => $subcontract->vendor,
                'reference' => $subcontract->number, 'description' => $subcontract->scope.' · '.$subcontract->code,
            ] : [];
        }

        return [];
    }

    /**
     * A document raised from a project term or subcontract must belong to that project, and a term is invoiced once.
     *
     * @param  array<string, mixed>  $data
     */
    private function validateProjectLink(array $data): void
    {
        foreach (['project_payment_term_id' => 'project_payment_terms', 'project_subcontract_id' => 'project_subcontracts'] as $field => $table) {
            if (empty($data[$field])) {
                continue;
            }
            if (! app(ModuleConnections::class)->linked('accounting', 'project')
                || ! DB::table($table)->where('id', $data[$field])->where('project_id', $data['project_id'] ?? 0)->exists()) {
                throw ValidationException::withMessages(['project_id' => 'Dokumen ini dibuat dari project lain. Pilih project yang sama atau buat ulang dari halaman project.']);
            }
        }
        if (! empty($data['project_payment_term_id']) && DB::table('accounting_documents')->where('project_payment_term_id', $data['project_payment_term_id'])->exists()) {
            throw ValidationException::withMessages(['number' => 'Termin ini sudah memiliki invoice.']);
        }
    }

    private function formOptions(): array
    {
        return [
            'accounts' => DB::table('accounting_accounts')->orderBy('code')->get(),
            'units' => OrganizationalUnit::where('unit_type', 'division')->orderBy('name')->pluck('name', 'id'),
        ];
    }

    public function printDocument(int $id): View
    {
        $document = DB::table('accounting_documents')->find($id);
        abort_unless($document && $document->posted_at, 404);
        abort_unless(AccountingAccess::canViewDocument(auth()->user(), $document->kind), 403);

        return view('accounting::print-document', ['document' => $document]);
    }

    public function guide(): View
    {
        return view('accounting::guide');
    }

    public function reports(Request $request, AccountingStatements $statements): View
    {
        abort_unless(AccountingAccess::canView($request->user(), 'reports'), 403);
        $filters = $request->validate([
            'start_month' => ['nullable', 'required_with:end_month', 'date_format:Y-m'],
            'end_month' => ['nullable', 'required_with:start_month', 'date_format:Y-m', 'after_or_equal:start_month'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'statement' => ['nullable', Rule::in(array_keys(AccountingStatements::TITLES))],
            'zeros' => ['nullable', 'boolean'],
        ]);
        $statement = $filters['statement'] ?? 'balance';
        $from = isset($filters['start_month'])
            ? CarbonImmutable::parse($filters['start_month'].'-01')
            : CarbonImmutable::parse($filters['from'] ?? today()->startOfYear());
        $to = isset($filters['end_month'])
            ? CarbonImmutable::parse($filters['end_month'].'-01')->endOfMonth()
            : CarbonImmutable::parse($filters['to'] ?? today());
        if ($from->greaterThan($to) || $to->startOfMonth()->greaterThan($from->startOfMonth()->addMonths(11))) {
            throw ValidationException::withMessages(['end_month' => 'Pilih rentang laporan antara 1 dan 12 bulan.']);
        }

        $zeros = $request->boolean('zeros');

        return view('accounting::reports', [
            ...$statements->build($from, $to, $statement, $zeros),
            'from' => $from, 'to' => $to, 'statement' => $statement, 'zeros' => $zeros,
        ]);
    }

    public function account(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash:ascii', 'max:20', 'unique:accounting_accounts'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(AccountingLedger::TYPES))],
            'is_cash' => ['nullable', 'boolean'],
            'is_petty_cash' => ['nullable', 'boolean'],
            'report_group' => ['nullable', Rule::in(array_keys(AccountingReportAccounts::GROUPS))],
        ]);
        $isPettyCash = $request->boolean('is_petty_cash');
        $isCash = $request->boolean('is_cash') || $isPettyCash;
        if ($isCash && $data['type'] !== 'asset') {
            return back()->withErrors(['is_cash' => 'Akun kas, bank, atau petty cash harus bertipe aset.'])->withInput();
        }
        if (! empty($data['report_group'])) {
            $this->validateReportGroup($data['type'], $isCash, $data['report_group']);
        }
        $data['is_cash'] = $isCash;
        $data['is_petty_cash'] = $isPettyCash;
        DB::table('accounting_accounts')->insert($data);

        return back()->with('status', 'Akun ditambahkan.');
    }

    public function updateAccountGroup(Request $request, int $id): RedirectResponse
    {
        $account = DB::table('accounting_accounts')->find($id);
        abort_unless($account, 404);
        $data = $request->validate([
            'report_group' => ['required', Rule::in(array_keys(AccountingReportAccounts::GROUPS))],
        ]);
        $this->validateReportGroup($account->type, (bool) $account->is_cash, $data['report_group']);
        DB::table('accounting_accounts')->where('id', $id)->update($data);

        return back()->with('status', 'Kelompok laporan akun diperbarui.');
    }

    public function disposals(Request $request, AccountingAssetBridge $bridge, AccountingAssetDisposal $disposal): View
    {
        abort_unless($bridge->enabled() && AccountingAccess::canView($request->user(), 'asset-disposal'), 403);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.($request->input('from') ?: today()->startOfYear()->toDateString())],
            'reason' => ['nullable', Rule::in(array_keys(AccountingAssetDisposal::REASONS))],
        ]);
        $from = $filters['from'] ?? today()->startOfYear()->toDateString();
        $to = $filters['to'] ?? max($from, today()->toDateString());
        $reason = $filters['reason'] ?? null;

        return view('accounting::disposals', [
            'from' => $from, 'to' => $to, 'reason' => $reason, 'disposals' => $disposal->page($from, $to, $reason),
        ]);
    }

    public function showDisposal(AccountingAssetBridge $bridge, AccountingAssetDisposal $disposal, int $id): View
    {
        abort_unless($bridge->enabled() && AccountingAccess::canView(auth()->user(), 'asset-disposal'), 403);

        return view('accounting::disposal', [
            'source' => $disposal->details($id), 'posting' => $disposal->posted($id),
            'proceedsAccounts' => $disposal->proceedsAccounts(),
        ]);
    }

    public function postDisposal(Request $request, AccountingAssetBridge $bridge, AccountingAssetDisposal $disposal, int $id): RedirectResponse
    {
        abort_unless($bridge->enabled(), 403);
        $data = $request->validate(['proceeds_account' => ['nullable', 'integer', 'exists:accounting_accounts,id']]);
        $disposal->post($id, $data['proceeds_account'] ?? null, $request->user()->id);

        return redirect()->route('accounting.assets.disposals.show', $id)->with('status', 'Pelepasan aset dicatat di Accounting.');
    }

    public function postAsset(Request $request, AccountingAssetBridge $assets, int $id): RedirectResponse
    {
        abort_unless($assets->enabled(), 403);
        $data = $request->validate([
            'existing_line' => ['nullable', 'integer', 'exists:accounting_lines,id'],
            'debit_account' => ['required_without:existing_line', Rule::prohibitedIf($request->filled('existing_line')), 'integer', 'exists:accounting_accounts,id'],
            'credit_account' => ['required_without:existing_line', Rule::prohibitedIf($request->filled('existing_line')), 'integer', 'different:debit_account', 'exists:accounting_accounts,id'],
        ]);
        $assets->post($id, $data, $request->user()->id);

        return back()->with('status', 'Transaksi Modul Aset terhubung ke jurnal Accounting.');
    }

    public function reverseAsset(Request $request, AccountingAssetBridge $assets, int $id): RedirectResponse
    {
        abort_unless($assets->enabled(), 403);
        $assets->undoDepreciation($id, $request->user()->id);

        return back()->with('status', 'Jurnal pembalik Accounting diposting.');
    }

    public function template(Request $request, AccountingLedger $ledger, string $section): RedirectResponse
    {
        if ($section === 'fixed-assets') {
            abort_unless($request->user()->can('asset.view'), 403);
        }
        $presets = AccountingEntryTemplates::PRESETS[$section];
        $this->normalizeMoney($request, 'amount');
        $data = $request->validate([
            ...$this->journalRules(),
            'preset' => ['required', Rule::in(array_keys($presets))],
            'debit_account' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'credit_account' => ['required', 'integer', 'different:debit_account', 'exists:accounting_accounts,id'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ]);
        [, $debitGroups, $creditGroups, $data['cash_flow']] = $presets[$data['preset']];
        $amount = (int) $data['amount'];

        DB::transaction(function () use ($ledger, $section, $data, $debitGroups, $creditGroups, $amount, $request) {
            $accounts = DB::table('accounting_accounts')->whereIn('id', [$data['debit_account'], $data['credit_account']])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach (['debit_account' => $debitGroups, 'credit_account' => $creditGroups] as $field => $groups) {
                $account = $accounts->get($data[$field]);
                if (! $account || ! AccountingEntryTemplates::choices([$account], $groups)) {
                    throw ValidationException::withMessages([$field => 'Pilih akun yang sesuai dengan jenis transaksi.']);
                }
            }
            $ledger->post($data, [
                [(int) $data['debit_account'], $amount, 0],
                [(int) $data['credit_account'], 0, $amount],
            ], $section, $request->user()->id);
        });

        return back()->with('status', 'Transaksi diposting dan masuk laporan sesuai tanggal jurnal.');
    }

    private function validateReportGroup(string $type, bool $cash, string $group): void
    {
        if (! isset(AccountingReportAccounts::groupsFor($type, $cash)[$group])) {
            throw ValidationException::withMessages(['report_group' => 'Kelompok laporan harus sesuai dengan jenis akun dan status kas/bank.']);
        }
    }

    public function journal(Request $request, AccountingLedger $ledger): RedirectResponse
    {
        $input = $request->input('lines');
        if (is_array($input) && count($input) <= self::JOURNAL_MAX_LINES) {
            $request->merge(['lines' => array_map(function (mixed $line) {
                if (is_array($line)) {
                    foreach (array_intersect(['debit', 'credit'], array_keys($line)) as $field) {
                        $line[$field] = $this->rupiah($line[$field]);
                    }
                }

                return $line;
            }, $input)]);
        }
        $data = $request->validate([
            ...$this->journalRules(),
            'lines' => ['required', 'array', 'min:2', 'max:'.self::JOURNAL_MAX_LINES],
            'lines.*' => ['required', 'array:account,debit,credit'],
            'lines.*.account' => ['nullable', 'required_with:lines.*.debit,lines.*.credit', 'integer', 'exists:accounting_accounts,id'],
            'lines.*.debit' => ['nullable', 'integer', 'min:1', 'max:999999999999'],
            'lines.*.credit' => ['nullable', 'integer', 'min:1', 'max:999999999999'],
        ]);
        $lines = collect($data['lines'])->filter(fn (array $line) => ! empty($line['account']))
            ->map(fn (array $line) => [(int) $line['account'], (int) ($line['debit'] ?? 0), (int) ($line['credit'] ?? 0)])->values()->all();

        DB::transaction(fn () => $ledger->post($data, $lines, 'manual', $request->user()->id));

        return back()->with('status', 'Jurnal diposting.');
    }

    public function document(Request $request, AccountingLedger $ledger): RedirectResponse
    {
        $this->normalizeMoney($request, 'amount', 'tax');
        $data = $request->validate([
            'kind' => ['required', Rule::in(['bill', 'invoice'])],
            'number' => ['required', 'string', 'max:50', Rule::unique('accounting_documents')->where('kind', (string) $request->input('kind'))],
            'party' => ['required', 'string', 'max:150'],
            'reference' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:date'],
            'project_id' => app(ProjectRequirements::class)->rules('accounting_document'),
            'account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'unit_id' => $this->unitRules(),
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'tax' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'project_payment_term_id' => ['nullable', 'integer', 'prohibited_unless:kind,invoice'],
            'project_subcontract_id' => ['nullable', 'integer', 'prohibited_unless:kind,bill'],
        ]);
        $this->validateProjectLink($data);
        $ledger->documentAccount($data);
        DB::transaction(function () use ($data) {
            $project = isset($data['project_id']) ? Project::lockOpen((int) $data['project_id']) : null;
            DB::table('accounting_documents')->insert(array_replace($data, [
                'tax' => $data['tax'] ?? 0, 'is_simulation' => $project?->is_demo ?? false, 'created_at' => now(), 'updated_at' => now(),
            ]));
        });

        return back()->with('status', 'Draf disimpan. Periksa dokumen sebelum posting.');
    }

    public function postDocument(Request $request, AccountingLedger $ledger, int $id): RedirectResponse
    {
        $ledger->postDocument($id, $request->user()->id);

        return back()->with('status', 'Dokumen diposting ke buku besar.');
    }

    public function settle(Request $request, AccountingLedger $ledger, int $id): RedirectResponse
    {
        $this->normalizeMoney($request, 'amount');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'account_id' => ['required', 'integer', Rule::exists('accounting_accounts', 'id')->where('is_cash', true)],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ]);
        $ledger->settle($id, $data, $request->user()->id);

        return back()->with('status', 'Pelunasan dicatat dan jurnal kas diposting.');
    }

    public function cash(Request $request, AccountingLedger $ledger): RedirectResponse
    {
        $this->normalizeMoney($request, 'amount');
        $data = $request->validate([
            ...$this->journalRules(),
            'kind' => ['required', Rule::in(['receipt', 'payment', 'transfer'])],
            'bank' => ['required', 'integer', Rule::exists('accounting_accounts', 'id')->where('is_cash', true)],
            'offset' => ['required', 'integer', 'different:bank', 'exists:accounting_accounts,id'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ]);
        $ledger->cash($data, $request->user()->id);

        return back()->with('status', 'Transaksi kas diposting.');
    }

    public function pettyCash(Request $request, AccountingLedger $ledger): RedirectResponse
    {
        $this->normalizeMoney($request, 'amount');
        $data = $request->validate([
            ...$this->journalRules(),
            'kind' => ['required', Rule::in(['expense', 'topup', 'return'])],
            'petty_cash_account' => ['required', 'integer', Rule::exists('accounting_accounts', 'id')->where('is_petty_cash', true)],
            'offset' => ['required', 'integer', 'different:petty_cash_account', 'exists:accounting_accounts,id'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ], [], ['petty_cash_account' => 'Akun Petty Cash', 'offset' => 'Akun lawan']);
        $ledger->pettyCash($data, $request->user()->id);

        return back()->with('status', 'Transaksi Petty Cash diposting.');
    }

    public function reconcile(Request $request, AccountingLedger $ledger, int $id): RedirectResponse
    {
        $this->normalizeMoney($request, 'statement_amount');
        $data = $request->validate([
            'cleared_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'statement_reference' => ['required', 'string', 'max:100'],
            'statement_amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
        ]);
        $ledger->reconcile($id, $data, $request->user()->id);

        return back()->with('status', 'Mutasi dicocokkan dengan rekening koran.');
    }

    public function budget(Request $request, AccountingLedger $ledger): RedirectResponse
    {
        $this->normalizeMoney($request, 'amount');
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'project_id' => app(ProjectRequirements::class)->rules('accounting_budget'),
            'account_id' => ['required', 'integer', Rule::exists('accounting_accounts', 'id')->whereIn('type', ['expense', 'revenue'])],
            'unit_id' => $this->unitRules(),
            'amount' => ['required', 'integer', 'min:0', 'max:999999999999'],
        ]);
        $ledger->budget($data);

        return back()->with('status', 'Anggaran disimpan.');
    }

    private function normalizeMoney(Request $request, string ...$fields): void
    {
        foreach ($fields as $field) {
            if ($request->has($field)) {
                $request->merge([$field => $this->rupiah($request->input($field))]);
            }
        }
    }

    private function rupiah(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $value)
            ? str_replace('.', '', $value)
            : $value;
    }

    private function unitRules(): array
    {
        return ['nullable', 'integer', Rule::exists('organizational_units', 'id')->where('unit_type', 'division')];
    }

    private function journalRules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:255'],
            'project_id' => app(ProjectRequirements::class)->rules('accounting_entry'),
            'unit_id' => $this->unitRules(),
            'cash_flow' => ['nullable', Rule::in(array_keys(AccountingLedger::FLOWS))],
        ];
    }
}
