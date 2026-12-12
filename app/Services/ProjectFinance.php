<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Money around a project that Accounting owns: invoices raised from payment terms, subcontractor bills, the
 * disbursement of approved fund requests, and costs grouped by RAB category. Project keeps only the link to each
 * Accounting document or journal and reads the amounts, posting state, and payments back from Accounting.
 */
class ProjectFinance
{
    public const FUND_STATUSES = ['submitted' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'disbursed' => 'Dicairkan'];

    public const SUBCONTRACT_STATUSES = ['active' => 'Berjalan', 'closed' => 'Selesai'];

    public function __construct(private readonly ModuleConnections $connections) {}

    public function linked(): bool
    {
        return $this->connections->linked('accounting', 'project');
    }

    /**
     * Accounting documents linked to a payment term or subcontract, with what is still owed on each.
     *
     * @return Collection<int, object>
     */
    public function documents(Project $project, string $column): Collection
    {
        return DB::table('accounting_documents')->where('project_id', $project->id)->whereNotNull($column)
            ->orderBy('date')->orderBy('id')
            ->get(['id', 'kind', 'number', 'date', 'due_date', 'amount', 'tax', 'paid', 'posted_at', $column])
            ->each(function (object $document): void {
                $document->total = (int) $document->amount + (int) $document->tax;
                $document->balance = $document->total - (int) $document->paid;
                $document->state = match (true) {
                    $document->posted_at === null => 'Draf',
                    $document->balance <= 0 => 'Lunas',
                    $document->paid > 0 => 'Dibayar sebagian',
                    default => 'Terbuka',
                };
            });
    }

    /** @return Collection<int, object> */
    public function subcontracts(Project $project, bool $withBills): Collection
    {
        $bills = $withBills ? $this->documents($project, 'project_subcontract_id')->groupBy('project_subcontract_id') : collect();

        return DB::table('project_subcontracts')->where('project_id', $project->id)->orderByRaw("status = 'closed'")->orderBy('signed_on')->orderBy('id')->get()
            ->each(function (object $subcontract) use ($bills): void {
                $rows = $bills->get($subcontract->id, collect());
                $subcontract->bills = $rows;
                $subcontract->billed = (int) $rows->sum('amount');
                $subcontract->paid = (int) $rows->sum('paid');
                $subcontract->outstanding = (int) $rows->where('posted_at', '!==', null)->sum('balance');
                $subcontract->retention = (int) round($subcontract->value * (float) $subcontract->retention_percent / 100);
            });
    }

    /**
     * Expense journals of the project per RAB category. An account belongs to the category whose RAB rows use it most;
     * accounts no RAB row uses fall back to the category's default account code, then to "Biaya lain".
     *
     * @return Collection<int, array{key: string, label: string, planned: int, actual: int}>
     */
    public function costByCategory(Project $project): Collection
    {
        $items = DB::table('project_rab_items')->where('project_id', $project->id)->get(['category', 'account_id', 'quantity_milli', 'unit_price']);
        $planned = $items->groupBy('category')->map(fn (Collection $rows) => $rows->sum(fn (object $row) => ProjectRab::subtotal((int) $row->quantity_milli, (int) $row->unit_price)));
        $accountCategory = $items->whereNotNull('account_id')->groupBy('account_id')
            ->map(fn (Collection $rows) => $rows->countBy('category')->sortDesc()->keys()->first());
        $defaultCategory = array_flip(ProjectRab::DEFAULT_ACCOUNTS);

        $actual = DB::table('accounting_journals as j')->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')->where('j.project_id', $project->id)->where('a.type', 'expense')
            ->groupBy('a.id', 'a.code')->selectRaw('a.id, a.code, SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) as amount')->get()
            ->groupBy(fn (object $account) => $accountCategory[$account->id] ?? $defaultCategory[$account->code] ?? 'other')
            ->map(fn (Collection $accounts) => (int) $accounts->sum('amount'));

        return collect(ProjectRab::CATEGORIES)
            ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'planned' => (int) ($planned[$key] ?? 0), 'actual' => (int) ($actual[$key] ?? 0)])
            ->filter(fn (array $row) => $row['planned'] !== 0 || $row['actual'] !== 0)->values();
    }

    /** Next fund request number of a project, such as DANA-0007. */
    public function nextFundNumber(Project $project): string
    {
        $last = DB::table('project_fund_requests')->where('project_id', $project->id)->where('number', 'like', 'DANA-%')
            ->pluck('number')->map(fn (string $number) => (int) substr($number, 5))->max() ?? 0;

        return 'DANA-'.str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, bool>  $access
     * @return array<string, mixed>
     */
    public function tabData(Request $request, Project $project, string $tab, array $access): array
    {
        $user = $request->user();
        $linked = $this->linked();

        return match ($tab) {
            'contract' => [
                'termInvoices' => $access['finance'] ? $this->documents($project, 'project_payment_term_id')->keyBy('project_payment_term_id') : null,
                'subcontracts' => $this->subcontracts($project, $access['finance']),
                'canInvoice' => $linked && $user->can('accounting.documents.edit'),
            ],
            'finance' => ['costCategories' => $this->costByCategory($project)],
            'funds' => $this->fundData($request, $project, $linked),
            default => [],
        };
    }

    /** @return array<string, mixed> */
    private function fundData(Request $request, Project $project, bool $linked): array
    {
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(self::FUND_STATUSES))]])['status'] ?? null;
        $base = DB::table('project_fund_requests')->where('project_id', $project->id);
        $canDisburse = $linked && $request->user()->can('accounting.cash.edit');

        return [
            'fundStatus' => $status,
            'fundTotals' => (clone $base)->groupBy('status')->selectRaw('status, COUNT(*) as total, SUM(amount) as amount')->get()->keyBy('status'),
            'fundRequests' => DB::table('project_fund_requests as f')->where('f.project_id', $project->id)->leftJoin('users as r', 'r.id', '=', 'f.requested_by')->leftJoin('users as d', 'd.id', '=', 'f.decided_by')
                ->when($status, fn ($query) => $query->where('f.status', $status))
                ->orderByRaw("f.status = 'submitted' DESC")->orderByDesc('f.requested_on')->orderByDesc('f.id')
                ->select('f.*', 'r.name as requester', 'd.name as decider')->paginate(20)->withQueryString(),
            'canDisburse' => $canDisburse,
            'cashAccounts' => $canDisburse ? DB::table('accounting_accounts')->where('is_cash', true)->orderBy('code')->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (object $account) => [$account->id => $account->code.' · '.$account->name])->all() : [],
            'debitAccounts' => $canDisburse ? DB::table('accounting_accounts')->where('is_cash', false)->where('is_control', false)->whereIn('type', ['expense', 'asset'])
                ->orderBy('code')->get(['id', 'code', 'name'])->mapWithKeys(fn (object $account) => [$account->id => $account->code.' · '.$account->name])->all() : [],
            'defaultDebitAccounts' => $canDisburse ? DB::table('accounting_accounts')->whereIn('code', ProjectRab::DEFAULT_ACCOUNTS)->pluck('id', 'code')->all() : [],
        ];
    }
}
