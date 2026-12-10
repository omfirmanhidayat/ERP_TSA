<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetCategory;
use App\Models\AssetItem;
use App\Models\AssetTransaction;
use App\Services\AssetAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Where the assets are, what they are worth, and what needs attention. */
class AssetDashboardController extends Controller
{
    public function __invoke(): View
    {
        Gate::authorize('asset.overview');
        $user = auth()->user();
        $requestRows = AssetAccess::requestRows($user);
        $today = CarbonImmutable::today();
        $assets = Asset::with(['item.category', 'branch'])->get();
        $held = $assets->whereIn('status', Asset::HELD);
        $statuses = collect(Asset::STATUSES)->map(fn (string $label, string $key) => $assets->where('status', $key)->count());

        $branches = AssetBranch::where('is_active', true)->orderByDesc('is_warehouse')->orderBy('name')->get()->map(fn (AssetBranch $branch) => (object) [
            'branch' => $branch,
            'counts' => collect(Asset::STATUSES)->map(fn (string $label, string $key) => $assets->where('asset_branch_id', $branch->id)->where('status', $key)->count()),
            'book' => $held->where('asset_branch_id', $branch->id)->sum(fn (Asset $asset) => $asset->bookValue()),
        ]);
        $categories = AssetCategory::orderBy('name')->get()->map(fn (AssetCategory $category) => (object) [
            'category' => $category,
            'count' => $held->filter(fn (Asset $asset) => $asset->item->asset_category_id === $category->id)->count(),
            'book' => $held->filter(fn (Asset $asset) => $asset->item->asset_category_id === $category->id)->sum(fn (Asset $asset) => $asset->bookValue()),
        ])->filter(fn (object $row) => $row->count > 0)->sortByDesc('book')->values();

        $months = collect(range(11, 0))->map(fn (int $back) => $today->startOfMonth()->subMonths($back));
        $depreciation = AssetTransaction::where('type', 'depreciation')->whereIn('period_code', $months->map->format('Y-m'))->pluck('total_value', 'period_code');
        $lostLines = DB::table('asset_transaction_lines')->join('asset_transactions', 'asset_transactions.id', '=', 'asset_transaction_lines.asset_transaction_id')
            ->where('asset_transactions.type', 'lost')->whereYear('transacted_on', $today->year);
        $available = Asset::where('status', 'available')->selectRaw('asset_item_id, COUNT(*) as total')->groupBy('asset_item_id')->pluck('total', 'asset_item_id');

        return view('asset::dashboard', [
            'today' => $today, 'statuses' => $statuses, 'total' => $held->count(),
            'cost' => $held->sum('acquisition_cost'), 'book' => $held->sum(fn (Asset $asset) => $asset->bookValue()),
            'branches' => $branches, 'categories' => $categories,
            'depreciation' => $months->map(fn (CarbonImmutable $month) => (object) ['label' => $month->translatedFormat('M'), 'year' => $month->format('Y'), 'amount' => (float) ($depreciation[$month->format('Y-m')] ?? 0)]),
            'lost' => ['count' => (clone $lostLines)->count(), 'value' => (float) (clone $lostLines)->sum('value_before')],
            'requests' => [
                'pending' => (clone $requestRows)->where('status', 'pending')->count(),
                'waiting' => (clone $requestRows)->where('status', 'approved')->count(),
            ],
            'availableItems' => $assets->where('status', 'available')->groupBy('asset_item_id')->map(fn ($units) => (object) [
                'item' => $units->first()->item, 'units' => $units->sortBy('asset_tag')->values(),
                'branches' => $units->groupBy(fn (Asset $asset) => $asset->branch->name)->map->count()->sortDesc(),
            ])->sortBy(fn (object $row) => $row->item->category->name.$row->item->name)->values(),
            'recent' => AssetTransaction::with(['branch', 'employee'])->whereIn('type', [
                ...AssetAccess::visibleTransactions($user), ...(AssetAccess::depreciation($user) ? ['depreciation'] : []),
            ])->withCount('lines')->latest('id')->limit(7)->get(),
            'warranties' => $held->filter(fn (Asset $asset) => $asset->warranty_until?->betweenIncluded($today, $today->addDays(60)))->sortBy('warranty_until')->take(5)->values(),
            'repairs' => $assets->where('status', 'maintenance')->take(5)->values(),
            'shortages' => AssetItem::where('is_active', true)->where('min_stock', '>', 0)->orderBy('name')->get()
                ->map(fn (AssetItem $item) => (object) ['item' => $item, 'available' => (int) ($available[$item->id] ?? 0)])
                ->filter(fn (object $row) => $row->available < $row->item->min_stock)->values(),
        ]);
    }
}
