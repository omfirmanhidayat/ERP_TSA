<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectRab
{
    public const CATEGORIES = [
        'material' => 'Material',
        'labor' => 'Tenaga kerja',
        'equipment' => 'Peralatan dan sewa',
        'transport' => 'Transportasi dan mobilisasi',
        'subcontract' => 'Subkontraktor dan jasa',
        'other' => 'Biaya lain',
    ];

    public const DEFAULT_ACCOUNTS = [
        'material' => '5112',
        'labor' => '6112',
        'equipment' => '6120',
        'transport' => '6117',
        'subcontract' => '5110',
        'other' => '6100',
    ];

    public const MAX_ROWS = 50;

    public function items(Project $project): Collection
    {
        return DB::table('project_rab_items')->where('project_id', $project->id)->orderBy('id')->get()
            ->each(fn (object $row) => $row->subtotal = self::subtotal((int) $row->quantity_milli, (int) $row->unit_price));
    }

    public static function subtotal(int $quantityMilli, int $price): int
    {
        return intdiv($quantityMilli * $price + 500, 1000);
    }

    public function save(Project $project, array $rows, int $revision): void
    {
        DB::transaction(function () use ($project, $rows, $revision) {
            $locked = Project::query()->whereKey($project)->lockForUpdate()->firstOrFail();
            if ((int) $locked->rab_revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'RAB telah diubah. Muat ulang halaman sebelum menyimpan lagi.']);
            }

            DB::table('project_rab_items')->where('project_id', $project->id)->delete();
            DB::table('project_rab_items')->insert(array_map(fn (array $row) => [
                'project_id' => $project->id, 'account_id' => $row['account_id'] ?? null, 'inventory_item_id' => $row['inventory_item_id'] ?? null, 'category' => $row['category'],
                'description' => $row['description'], 'unit' => $row['unit'], 'quantity_milli' => $row['quantity_milli'], 'unit_price' => $row['unit_price'],
            ], $rows));
            $locked->increment('rab_revision');
        });
    }

    public function expenseAccounts(): Builder
    {
        return DB::table('accounting_accounts')->where('type', 'expense')->where('is_control', false)->orderBy('code');
    }

    public function comparison(Project $project, Collection $items, string $asOf): Collection
    {
        $plannedByAccount = $items->groupBy(fn (object $item) => $item->account_id ?? 'unmapped')
            ->map(fn (Collection $rows) => $rows->sum('subtotal'));
        $actualByAccount = DB::table('accounting_journals as j')
            ->join('accounting_lines as l', 'l.journal_id', '=', 'j.id')
            ->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.project_id', $project->id)->where('j.date', '<=', $asOf)->where('a.type', 'expense')
            ->groupBy('l.account_id')->selectRaw('l.account_id, SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) as amount')
            ->pluck('amount', 'account_id');
        $ids = $plannedByAccount->keys()->reject(fn (int|string $id) => $id === 'unmapped')->merge($actualByAccount->keys())->unique();

        $rows = DB::table('accounting_accounts')->whereIn('id', $ids)->orderBy('code')->get(['id', 'code', 'name'])
            ->map(fn (object $account) => [
                'label' => $account->code.' · '.$account->name,
                'planned' => (int) ($plannedByAccount[$account->id] ?? 0),
                'actual' => (int) ($actualByAccount[$account->id] ?? 0),
            ]);

        if ($plannedByAccount->has('unmapped')) {
            $rows->push(['label' => 'RAB tanpa akun', 'planned' => $plannedByAccount['unmapped'], 'actual' => null]);
        }

        return $rows;
    }
}
