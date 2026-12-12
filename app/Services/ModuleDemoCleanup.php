<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModuleDemoCleanup
{
    public const MODULES = ['hris' => 'HRIS', 'asset' => 'Aset', 'accounting' => 'Accounting', 'project' => 'Project'];

    private const PROJECT_DEPENDENCIES = ['assets', 'asset_transactions', 'asset_transaction_lines', 'accounting_documents', 'accounting_journals', 'accounting_budgets', 'project_work_orders', 'project_contracts', 'project_documents', 'project_field_orders', 'project_fund_requests', 'project_subcontracts', 'project_network_points', 'project_daily_reports', 'project_bonus_schemes', 'payroll_project_wo_schemes', 'payroll_project_wo_entries'];

    public function __construct(private readonly DemoDataCleaner $hris) {}

    public function previews(): array
    {
        [$assets, , $requests, $assetTotal] = $this->assetSelection();
        $projects = $this->projectSelection();
        $counts = [
            'hris' => $this->hris->preview(),
            'asset' => [$assetTotal, $assets->count() + $requests->count()],
            'accounting' => AccountingSimulation::cleanupCounts(),
            'project' => [DB::table('projects')->where('is_demo', true)->count(), $projects->count()],
        ];

        return collect(self::MODULES)->map(fn (string $label, string $module) => [
            'label' => $label,
            'eligible' => $counts[$module][1],
            'blocked' => max(0, $counts[$module][0] - $counts[$module][1]),
        ])->all();
    }

    public function clear(string $module): int
    {
        try {
            return match ($module) {
                'hris' => array_sum($this->hris->clear(protectLinkedData: true)),
                'asset' => $this->clearAssets(),
                'accounting' => AccountingSimulation::clear(),
                'project' => DB::transaction(fn () => DB::table('projects')->whereIn('id', $this->projectSelection(lock: true))->delete()),
            };
        } catch (QueryException $error) {
            if (! str_starts_with((string) $error->getCode(), '23')) {
                throw $error;
            }

            throw ValidationException::withMessages(['confirmation' => 'Ada data dummy yang masih terhubung dengan data lain. Muat ulang daftar sebelum mencoba lagi.']);
        }
    }

    private function projectSelection(bool $lock = false): Collection
    {
        $projects = DB::table('projects')->where('is_demo', true);
        foreach (self::PROJECT_DEPENDENCIES as $table) {
            $projects->whereNotExists(fn ($source) => $source->from($table)->whereColumn($table.'.project_id', 'projects.id'));
        }

        return $projects->when($lock, fn ($query) => $query->lockForUpdate())->pluck('id');
    }

    private function clearAssets(): int
    {
        return DB::transaction(function () {
            [$assets, $transactions, $requests] = $this->assetSelection(lock: true);
            DB::table('asset_transactions')->whereIn('id', $transactions)->delete();
            DB::table('approval_requests')->where('request_type', 'asset')->whereIn('request_id', $requests)->delete();

            return DB::table('assets')->whereIn('id', $assets)->delete()
                + DB::table('asset_requests')->whereIn('id', $requests)->delete();
        });
    }

    private function assetSelection(bool $lock = false): array
    {
        $assets = DB::table('assets')->where('is_demo', true)->when($lock, fn ($query) => $query->lockForUpdate())->pluck('id');
        $requests = DB::table('asset_requests')->where('is_demo', true)->when($lock, fn ($query) => $query->lockForUpdate())->pluck('id');
        $total = $assets->count() + $requests->count();
        $actualProjects = DB::table('projects')->where('is_demo', false)->select('id');
        $assets = $assets->diff(DB::table('assets')->whereIn('id', $assets)->whereIn('project_id', $actualProjects)->pluck('id'));
        $linkedAssetLines = DB::table('accounting_asset_links')->select('asset_transaction_line_id');
        $linkedTransactions = DB::table('accounting_asset_disposals')->select('asset_transaction_id');
        $lines = DB::table('asset_transaction_lines');
        $transactions = DB::table('asset_transactions')->where('is_demo', true)
            ->whereIn('id', (clone $lines)->whereIn('asset_id', $assets)->select('asset_transaction_id'))
            ->where(fn ($query) => $query->whereNull('asset_request_id')->orWhereIn('asset_request_id', $requests))
            ->whereNotIn('id', $linkedTransactions)
            ->whereNotIn('id', (clone $lines)->whereIn('id', $linkedAssetLines)->select('asset_transaction_id'))
            ->whereNotIn('id', (clone $lines)->whereIn('project_id', $actualProjects)->select('asset_transaction_id'))
            ->where(fn ($query) => $query->whereNull('project_id')->orWhereNotIn('project_id', $actualProjects))
            ->when($lock, fn ($query) => $query->lockForUpdate())->pluck('id');

        // A movement document is indivisible. Protect all units in a document that must stay.
        do {
            $assetCount = $assets->count();
            $transactions = $transactions->diff((clone $lines)->whereIn('asset_transaction_id', $transactions)
                ->whereNotIn('asset_id', $assets)->distinct()->pluck('asset_transaction_id'));
            $assets = $assets->diff((clone $lines)->whereIn('asset_id', $assets)
                ->whereNotIn('asset_transaction_id', $transactions)->distinct()->pluck('asset_id'));
        } while ($assetCount !== $assets->count());

        $requests = $requests->diff(DB::table('asset_transactions')->whereIn('asset_request_id', $requests)
            ->whereNotIn('id', $transactions)->distinct()->pluck('asset_request_id'));

        return [$assets, $transactions, $requests, $total];
    }
}
