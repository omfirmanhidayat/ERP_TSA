<?php

namespace App\Http\Controllers\Asset;

use App\Exports\TableExport;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetCategory;
use App\Models\AssetTransactionLine;
use App\Models\Project;
use App\Services\AmountVisibility;
use App\Services\AssetAccess;
use App\Services\AssetLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The asset register: every unit, where it is, who holds it and what it is worth. */
class AssetController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('asset.view');

        return view('asset::assets.index', [
            'assets' => $this->filtered($request)->paginate(30)->withQueryString(),
            'branches' => AssetBranch::orderBy('name')->get(),
            'categories' => AssetCategory::orderBy('name')->get(),
        ]);
    }

    public function show(Asset $asset, AssetLedger $ledger): View
    {
        Gate::authorize('asset.view');
        $asset->load(['item.category', 'branch', 'holder', 'destination']);
        $schedule = [];
        if ($asset->depreciation_method !== 'none') {
            $previous = 0.0;
            for ($year = $asset->acquired_on->year, $last = $asset->acquired_on->addMonths($asset->useful_life_months - 1)->year; $year <= $last; $year++) {
                $end = $asset->acquired_on->setDate($year, 12, 31)->min($asset->acquired_on->addMonths($asset->useful_life_months - 1)->endOfMonth()->startOfDay());
                $total = $ledger->expectedAccumulated($asset, $end);
                $schedule[] = ['year' => $year, 'amount' => $total - $previous, 'book' => $asset->acquisition_cost - $total];
                $previous = $total;
            }
        }

        return view('asset::assets.show', [
            'asset' => $asset, 'schedule' => $schedule,
            'history' => AssetTransactionLine::with(['transaction.author', 'transaction.employee'])->where('asset_id', $asset->id)
                ->whereHas('transaction', fn (Builder $query) => $query->whereIn('type', AssetAccess::visibleTransactions(auth()->user())))->latest('id')->get(),
            'depreciated' => AssetTransactionLine::where('asset_id', $asset->id)->whereHas('transaction', fn (Builder $query) => $query->where('type', 'depreciation'))->count(),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        Gate::authorize('asset.export');
        $amounts = AmountVisibility::visible('asset');
        $rows = $this->filtered($request)->get()->map(fn (Asset $asset) => [
            $asset->asset_tag, $asset->item->name, $asset->item->category->name, trim($asset->item->brand.' '.$asset->item->model), $asset->serial_number ?? '',
            $asset->branch->name, $asset->statusLabel(), Asset::CONDITIONS[$asset->condition] ?? $asset->condition, $asset->holder?->full_name ?? '',
            $asset->acquired_on->format('d/m/Y'), ...($amounts ? [$asset->acquisition_cost, $asset->accumulated_depreciation, $asset->bookValue()] : []), $asset->warranty_until?->format('d/m/Y') ?? '',
        ])->all();

        return Excel::download(new TableExport('Aset', [
            'Nomor aset', 'Barang', 'Kategori', 'Merek dan model', 'Nomor seri', 'Cabang', 'Status', 'Kondisi', 'Pemakai',
            'Tanggal perolehan', ...($amounts ? ['Harga perolehan', 'Akumulasi penyusutan', 'Nilai buku'] : []), 'Garansi sampai',
        ], $rows), 'aset-'.today()->format('Y-m-d').'.xlsx');
    }

    /** @return Builder<Asset> */
    private function filtered(Request $request): Builder
    {
        $project = $request->validate(['project_id' => Project::referenceRules($request->user(), openOnly: false, from: 'asset')])['project_id'] ?? null;

        return Asset::with(['item.category', 'branch', 'holder'])
            ->when($project, fn (Builder $query, $id) => $query->where('project_id', $id))
            ->when($request->filled('branch'), fn (Builder $query) => $query->where('asset_branch_id', $request->integer('branch')))
            ->when($request->filled('category'), fn (Builder $query) => $query->whereHas('item', fn (Builder $item) => $item->where('asset_category_id', $request->integer('category'))))
            ->when(array_key_exists((string) $request->query('status'), Asset::STATUSES), fn (Builder $query) => $query->where('status', $request->query('status')))
            ->when($request->query('status') === 'held', fn (Builder $query) => $query->whereIn('status', Asset::HELD))
            ->when($request->filled('item'), fn (Builder $query) => $query->where('asset_item_id', $request->integer('item')))
            ->when($request->filled('q'), fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('asset_tag', 'like', '%'.$request->query('q').'%')
                ->orWhere('serial_number', 'like', '%'.$request->query('q').'%')
                ->orWhereHas('item', fn (Builder $item) => $item->where('name', 'like', '%'.$request->query('q').'%'))
                ->orWhereHas('holder', fn (Builder $holder) => $holder->where('full_name', 'like', '%'.$request->query('q').'%'))))
            ->orderBy('asset_tag');
    }
}
