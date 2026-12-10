<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Asset\AssetRequestController;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetTransactionLine;
use App\Services\AssetAccess;
use App\Services\AssetLedger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The asset pages of the app, for Warehouse, Finance and admins. Recording transactions stays on the web. */
class MobileAssetController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('asset.overview'), 403, 'Akun ini tidak punya akses Overview aset.');
        $requestRows = AssetAccess::requestRows($request->user());
        $assets = Asset::with(['item.category', 'branch'])->get();
        $held = $assets->whereIn('status', Asset::HELD);

        return response()->json([
            'total' => $held->count(),
            'book_value' => self::rupiah($held->sum(fn (Asset $asset) => $asset->bookValue())),
            'cost' => self::rupiah($held->sum('acquisition_cost')),
            'statuses' => collect(Asset::STATUSES)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'count' => $assets->where('status', $key)->count()])->values(),
            'branches' => AssetBranch::where('is_active', true)->orderByDesc('is_warehouse')->orderBy('name')->get()->map(fn (AssetBranch $branch) => [
                'id' => $branch->id, 'name' => $branch->name, 'warehouse' => (bool) $branch->is_warehouse,
                'held' => $held->where('asset_branch_id', $branch->id)->count(),
                'available' => $assets->where('asset_branch_id', $branch->id)->where('status', 'available')->count(),
            ]),
            'available' => $assets->where('status', 'available')->groupBy('asset_item_id')->map(fn ($units) => [
                'item' => $units->first()->item->name, 'category' => $units->first()->item->category->name, 'count' => $units->count(),
                'min_stock' => (int) $units->first()->item->min_stock,
                'branches' => $units->groupBy(fn (Asset $asset) => $asset->branch->name)->map->count()->sortDesc()->map(fn (int $count, string $name) => $name.' '.$count)->values()->implode(', '),
            ])->sortBy('item')->values(),
            'requests' => [
                'pending' => (clone $requestRows)->where('status', 'pending')->count(),
                'waiting' => (clone $requestRows)->where('status', 'approved')->count(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('asset.view'), 403, 'Akun ini tidak punya akses aset.');
        $search = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $assets = Asset::with(['item.category', 'branch', 'holder'])
            ->when($status === 'held', fn ($query) => $query->whereIn('status', Asset::HELD))
            ->when(array_key_exists($status, Asset::STATUSES), fn ($query) => $query->where('status', $status))
            ->when($request->integer('branch'), fn ($query, int $branch) => $query->where('asset_branch_id', $branch))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('asset_tag', 'like', "%{$search}%")->orWhere('serial_number', 'like', "%{$search}%")
                ->orWhereHas('item', fn ($item) => $item->where('name', 'like', "%{$search}%")->orWhere('brand', 'like', "%{$search}%")->orWhere('model', 'like', "%{$search}%"))
                ->orWhereHas('holder', fn ($holder) => $holder->where('full_name', 'like', "%{$search}%"))))
            ->orderBy('asset_tag')->paginate(30);

        return response()->json([
            'data' => $assets->getCollection()->map(fn (Asset $asset) => $this->summary($asset)),
            'next_page' => $assets->hasMorePages() ? $assets->currentPage() + 1 : null,
            'total' => $assets->total(),
        ]);
    }

    public function show(Request $request, Asset $asset): JsonResponse
    {
        abort_unless($request->user()->can('asset.view'), 403, 'Akun ini tidak punya akses aset.');
        $asset->load(['item.category', 'branch', 'holder', 'destination']);
        $typeLabels = collect(AssetLedger::TYPES)->map(fn (array $type) => $type[0]);

        return response()->json(['data' => $this->summary($asset) + [
            'facts' => array_values(array_filter([
                ['Kategori', $asset->item->category->name],
                ['Merek / model', trim($asset->item->brand.' '.$asset->item->model) ?: null],
                ['Nomor seri', $asset->serial_number],
                ['Kondisi', Asset::CONDITIONS[$asset->condition] ?? null],
                ['Cabang', $asset->branch->name],
                ['Tujuan mutasi', $asset->destination?->name],
                ['Dipakai oleh', $asset->holder ? $asset->holder->full_name.' ('.$asset->holder->employee_number.')' : null],
                ['Diperoleh', $asset->acquired_on?->translatedFormat('j M Y')],
                ['Harga perolehan', self::rupiah($asset->acquisition_cost)],
                ['Akumulasi penyusutan', self::rupiah($asset->accumulated_depreciation)],
                ['Nilai buku', self::rupiah($asset->bookValue())],
                ['Garansi sampai', $asset->warranty_until?->translatedFormat('j M Y')],
                ['Pemasok', $asset->supplier],
                ['Catatan', $asset->notes],
            ], fn (array $fact) => filled($fact[1]))),
            'history' => AssetTransactionLine::with('transaction')->where('asset_id', $asset->id)
                ->whereHas('transaction', fn ($query) => $query->whereIn('type', AssetAccess::visibleTransactions($request->user())))->latest('id')->limit(12)->get()
                ->map(fn (AssetTransactionLine $line) => [
                    'number' => $line->transaction->number, 'date' => $line->transaction->transacted_on->translatedFormat('j M Y'),
                    'type' => $typeLabels[$line->transaction->type] ?? $line->transaction->type,
                    'reason' => AssetLedger::TYPES[$line->transaction->type][2][$line->transaction->reason] ?? null,
                ]),
        ]]);
    }

    public function requests(Request $request): JsonResponse
    {
        abort_unless(AssetAccess::seesRequests($request->user()), 403, 'Akun ini tidak punya akses permintaan aset.');
        $rows = AssetAccess::requestRows($request->user())->join('employees', 'employees.id', '=', 'asset_requests.employee_id')->join('asset_items', 'asset_items.id', '=', 'asset_requests.asset_item_id')
            ->select('asset_requests.*', 'employees.full_name', 'employees.employee_number', 'asset_items.name as item')
            ->orderByRaw("CASE asset_requests.status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->orderByDesc('asset_requests.created_at')->limit(60)->get();
        $available = Asset::where('status', 'available')->selectRaw('asset_item_id, COUNT(*) as total')->groupBy('asset_item_id')->pluck('total', 'asset_item_id');

        return response()->json(['data' => $rows->map(fn (object $row) => [
            'id' => $row->id, 'number' => $row->request_number, 'employee' => $row->full_name, 'employee_number' => $row->employee_number,
            'item' => $row->item_name ?: $row->item, 'quantity' => (int) $row->quantity, 'reason' => $row->reason, 'status' => $row->status,
            'status_label' => AssetRequestController::STATUSES[$row->status] ?? $row->status, 'available' => (int) ($available[$row->asset_item_id] ?? 0),
            'needed_by' => $row->needed_by ? CarbonImmutable::parse($row->needed_by)->translatedFormat('j M Y') : null,
            'submitted' => CarbonImmutable::parse($row->created_at)->translatedFormat('j M Y'),
        ])]);
    }

    /** @return array<string, mixed> */
    private function summary(Asset $asset): array
    {
        return [
            'id' => $asset->id, 'tag' => $asset->asset_tag, 'name' => $asset->item->name, 'category' => $asset->item->category->name,
            'status' => $asset->status, 'status_label' => Asset::STATUSES[$asset->status] ?? $asset->status,
            'branch' => $asset->branch->name, 'holder' => $asset->holder?->full_name, 'book_value' => self::rupiah($asset->bookValue()),
        ];
    }

    private static function rupiah(float|int $value): string
    {
        return 'Rp '.number_format($value, 0, ',', '.');
    }
}
