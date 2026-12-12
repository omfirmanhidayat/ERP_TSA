<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes a project with everything the Project module recorded for it.
 *
 * Other modules own their records: a project that Accounting, Aset, Inventory or Payroll still points to is
 * not deleted, so their books never lose or change a figure. Such a project can be cancelled instead.
 */
class ProjectRemoval
{
    /**
     * Records in other modules that name a project, as table => what the user sees.
     *
     * @var array<string, string>
     */
    public const LINKS = [
        'accounting_journals' => 'jurnal Accounting',
        'accounting_documents' => 'dokumen Accounting',
        'accounting_budgets' => 'anggaran Accounting',
        'assets' => 'aset',
        'asset_transactions' => 'transaksi aset',
        'asset_transaction_lines' => 'baris transaksi aset',
        'inventory_movements' => 'transaksi stok Inventory',
        'inventory_requests' => 'permintaan barang',
        'inventory_purchase_orders' => 'purchase order',
        'payroll_project_wo_entries' => 'Bonus WO di payroll',
        'payroll_project_wo_schemes' => 'skema Bonus WO',
        'project_bonus_schemes' => 'skema bonus project',
    ];

    /** Project-owned rows whose files live on the local disk. */
    private const FILES = [
        'project_work_orders' => 'file_path',
        'project_contracts' => 'file_path',
        'project_documents' => 'file_path',
        'project_daily_reports' => 'photo_path',
    ];

    /**
     * What other modules still hold for the project, e.g. ['jurnal Accounting' => 3].
     *
     * @return array<string, int>
     */
    public function links(Project $project): array
    {
        $found = [];
        foreach (self::LINKS as $table => $label) {
            if (Schema::hasTable($table) && ($count = DB::table($table)->where('project_id', $project->id)->count()) > 0) {
                $found[$label] = $count;
            }
        }

        return $found;
    }

    /** Deletes the project, its child rows, and their files. Call only when links() is empty. */
    public function delete(Project $project): void
    {
        $files = collect(self::FILES)->flatMap(fn (string $column, string $table) => DB::table($table)->where('project_id', $project->id)->whereNotNull($column)->pluck($column))->all();

        DB::transaction(function () use ($project) {
            $opnames = DB::table('project_opnames')->where('project_id', $project->id)->pluck('id');
            DB::table('project_opname_lines')->whereIn('project_opname_id', $opnames)->delete();
            foreach (['project_daily_reports', 'project_work_items', 'project_work_orders'] as $table) {
                DB::table($table)->where('project_id', $project->id)->delete();
            }
            $project->delete();
        });

        Storage::disk('local')->delete($files);
        foreach (['project-documents', 'project-progress', 'project-contracts', 'project-work-orders'] as $folder) {
            Storage::disk('local')->deleteDirectory($folder.'/'.$project->id);
        }
    }
}
