<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetItem;
use App\Models\AssetTransaction;
use App\Models\Employee;
use App\Services\AssetAccess;
use App\Services\AssetLedger;
use App\Services\ProjectRequirements;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Goods in, goods out, hand-overs to employees, adjustments and losses. */
class AssetTransactionController extends Controller
{
    public function __construct(private readonly AssetLedger $ledger) {}

    public function index(Request $request, string $type): View
    {
        abort_unless(AssetAccess::transaction($request->user(), $type), 403);
        $search = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : CarbonImmutable::today()->startOfMonth();

        $assigned = $type === 'assignment'
            ? Asset::with(['item', 'holder.unit'])->where('status', 'assigned')->orderBy('asset_tag')->get()
            : collect();

        return view('asset::transactions.index', [
            'type' => $type, 'month' => $month,
            'transactions' => AssetTransaction::with(['branch', 'destination', 'employee', 'author'])->withCount('lines')->where('type', $type)
                ->when(filled($search), fn ($query) => $query->where(fn ($fields) => $fields
                    ->where('number', 'like', '%'.$search.'%')->orWhere('reference', 'like', '%'.$search.'%')
                    ->orWhere('counterparty', 'like', '%'.$search.'%')
                    ->orWhereHas('employee', fn ($employee) => $employee->where('full_name', 'like', '%'.$search.'%')->orWhere('employee_number', 'like', '%'.$search.'%'))))
                ->whereBetween('transacted_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])->latest('transacted_on')->latest('id')->get(),
            'holders' => $assigned->filter(fn (Asset $asset) => $asset->holder !== null)->groupBy('assigned_employee_id')->sortByDesc(fn ($assets) => $assets->count()),
            'unassignedCount' => $assigned->whereNull('holder')->count(),
            'search' => $search,
        ]);
    }

    public function create(Request $request, string $type): View
    {
        abort_unless(AssetAccess::transaction($request->user(), $type, write: true), 403);
        $reasons = AssetLedger::TYPES[$type][2];
        $reason = array_key_exists((string) $request->query('reason'), $reasons) ? $request->query('reason') : array_key_first($reasons);
        $assigning = $type === 'assignment' && $reason === 'assign';
        $returning = $type === 'assignment' && $reason === 'return';
        $assetRequest = $assigning && $request->filled('request') ? AssetAccess::requestRows($request->user())->where('status', 'approved')->find($request->integer('request')) : null;
        if ($assigning && $request->filled('request') && ! $assetRequest) {
            abort(404, 'Permintaan aset ini sudah tidak menunggu penyerahan.');
        }

        $branches = AssetBranch::where('is_active', true)->orderByDesc('is_warehouse')->orderBy('name')->get();
        $warehouse = ($branches->firstWhere('is_warehouse', true) ?? $branches->first())?->id;
        $suggestedBranch = $assetRequest?->asset_item_id
            ? Asset::where('asset_item_id', $assetRequest->asset_item_id)->where('status', 'available')
                ->whereIn('asset_branch_id', $branches->modelKeys())->select('asset_branch_id')
                ->groupBy('asset_branch_id')->havingRaw('COUNT(*) >= ?', [$assetRequest->quantity])->orderBy('asset_branch_id')->value('asset_branch_id')
            : null;
        $branchId = $request->integer('branch') ?: ($suggestedBranch ?? $warehouse);

        $holder = $returning ? $request->query('holder') : null;
        $holderId = is_string($holder) && ctype_digit($holder) ? (int) $holder : null;
        $assets = $type === 'in' && in_array($reason, AssetLedger::NEW_UNITS, true) ? collect()
            : $this->ledger->eligible($type, $reason, $branchId)
                ->when($assetRequest?->asset_item_id, fn (Builder $query, int $item) => $query->where('asset_item_id', $item))
                ->when($holderId, fn (Builder $query, int $id) => $query->where('assigned_employee_id', $id))
                ->when($holder === 'unassigned', fn (Builder $query) => $query->whereNull('assigned_employee_id'))
                ->get();

        $itemGroups = $assigning
            ? $assets->groupBy('asset_item_id')
                ->map(fn ($group) => [
                    'item' => $group->first()->item,
                    'count' => $group->count(),
                    'asset_ids' => $group->pluck('id')->all(),
                ])
                ->sortBy(fn ($group) => $group['item']->name)
                ->values()
            : collect();

        return view('asset::transactions.form', [
            'type' => $type, 'reason' => $reason, 'reasons' => $reasons, 'branches' => $branches, 'branchId' => $branchId, 'assetRequest' => $assetRequest,
            'requestEmployee' => $assetRequest ? Employee::find($assetRequest->employee_id) : null,
            'requestItem' => $assetRequest ? AssetItem::find($assetRequest->asset_item_id) : null,
            'assets' => $assets, 'itemGroups' => $itemGroups, 'holderFilter' => $holderId ?? ($holder === 'unassigned' ? $holder : null),
            'returnHolders' => $returning ? Employee::whereIn('id', Asset::where('status', 'assigned')->select('assigned_employee_id'))
                ->orderBy('full_name')->get(['id', 'employee_number', 'full_name']) : collect(),
            'items' => AssetItem::with('category')->where('is_active', true)->orderBy('name')->get(),
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(['id', 'employee_number', 'full_name']),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        abort_unless(AssetAccess::transaction($request->user(), $type, write: true), 403);
        $data = $this->validated($request, $type);
        $transaction = $this->ledger->record($type, $data, $request->user());

        return redirect()->route('asset.transactions.show', $transaction)->with('status', AssetLedger::TYPES[$type][0].' '.$transaction->number.' dicatat.');
    }

    public function show(AssetTransaction $transaction): View
    {
        abort_unless(AssetAccess::transaction(auth()->user(), $transaction->type), 403);

        return view('asset::transactions.show', ['transaction' => $transaction->load([
            'lines.asset.item', 'branch', 'destination', 'employee.unit', 'author',
            ...($transaction->type === 'assignment' && $transaction->reason === 'return' ? ['lines.employeeBefore.unit'] : []),
        ])]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $type): array
    {
        $reason = (string) $request->input('reason');
        $new = $type === 'in' && in_array($reason, AssetLedger::NEW_UNITS, true);
        $hasQtyFallback = "{$type}.{$reason}" === 'assignment.assign'
            && empty($request->input('asset_ids'))
            && is_array($request->input('item_quantities'));
        $branch = ['required', 'integer', Rule::exists('asset_branches', 'id')->where('is_active', true)];
        $condition = ['required', Rule::in(array_keys(Asset::CONDITIONS))];
        $rules = [
            'reason' => ['required', Rule::in(array_keys(AssetLedger::TYPES[$type][2]))],
            'project_id' => app(ProjectRequirements::class)->rules('asset_transaction'),
            'transacted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:80'], 'counterparty' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:2000'],
        ];
        $rules = [...$rules, ...($new ? [
            'asset_branch_id' => $branch, 'asset_item_id' => ['required', 'integer', Rule::exists('asset_items', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'], 'unit_cost' => ['required', 'integer', 'min:0', 'max:99999999999'],
            'serial_numbers' => ['nullable', 'string', 'max:5000'], 'warranty_until' => ['nullable', 'date_format:Y-m-d'], 'condition' => $condition,
        ] : ($hasQtyFallback ? [
            'item_quantities' => ['required', 'array'],
            'item_quantities.*' => ['nullable', 'integer', 'min:0', 'max:200'],
            'asset_ids' => ['nullable', 'array', 'max:200'],
        ] : ['asset_ids' => ['required', 'array', 'min:1', 'max:200'], 'asset_ids.*' => ['integer', 'distinct', Rule::exists('assets', 'id')]]))];
        $rules = [...$rules, ...match ("{$type}.{$reason}") {
            'in.transfer_in', 'adjustment.found' => ['asset_branch_id' => $branch, 'condition' => $condition],
            'in.service_return', 'in.loan_return', 'adjustment.condition' => ['condition' => $condition],
            'out.transfer' => ['asset_branch_id' => $branch, 'destination_branch_id' => [...$branch, 'different:asset_branch_id']],
            'out.service', 'out.loan' => ['counterparty' => ['required', 'string', 'max:255']],
            'out.sale' => ['counterparty' => ['required', 'string', 'max:255'], 'total_value' => ['required', 'integer', 'min:0', 'max:99999999999']],
            'out.disposal' => ['notes' => ['required', 'string', 'min:5', 'max:2000']],
            'assignment.assign' => [
                'asset_branch_id' => ['nullable', 'integer', Rule::exists('asset_branches', 'id')->where('is_active', true)],
                'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('employment_status', 'active')], 'condition' => $condition,
                'asset_request_id' => ['nullable', 'integer', Rule::exists('asset_requests', 'id')->where('status', 'approved')
                    ->where(fn ($query) => $query->whereIn('id', AssetAccess::requestRows($request->user())->select('id')))],
            ],
            'assignment.return' => [
                'asset_branch_id' => $branch, 'condition' => $condition,
                'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
            ],
            'adjustment.value' => ['values' => ['required', 'array'], 'values.*' => ['nullable', 'integer', 'min:0', 'max:99999999999']],
            'adjustment.location' => ['destination_branch_id' => $branch],
            default => $type === 'lost' ? [
                'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')], 'notes' => ['required', 'string', 'min:10', 'max:2000'],
                'total_value' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            ] : [],
        }];
        $rules += ['asset_branch_id' => ['nullable', 'integer', Rule::exists('asset_branches', 'id')]];

        $validated = $request->validate($rules, [
            'asset_ids.required' => 'Pilih minimal satu aset.', 'destination_branch_id.different' => 'Cabang tujuan harus berbeda dari cabang asal.',
            'notes.required' => $type === 'lost' ? 'Tulis kronologi kejadiannya.' : 'Tulis alasan penghapusan.', 'counterparty.required' => match ($reason) {
                'service' => 'Isi nama bengkel atau vendor perbaikan.', 'loan' => 'Isi nama peminjam.', default => 'Isi nama pembeli.',
            },
        ]);

        if ($hasQtyFallback) {
            $branchId = isset($validated['asset_branch_id']) ? (int) $validated['asset_branch_id'] : null;
            $resolvedIds = [];
            foreach ($validated['item_quantities'] as $itemId => $qty) {
                $wanted = (int) ($qty ?? 0);
                if ($wanted <= 0) {
                    continue;
                }
                $matching = $this->ledger->eligible('assignment', 'assign', $branchId)
                    ->where('asset_item_id', (int) $itemId)
                    ->orderBy('asset_tag')
                    ->limit($wanted)
                    ->pluck('id')
                    ->all();
                if (count($matching) < $wanted) {
                    $itemName = AssetItem::whereKey((int) $itemId)->value('name') ?? 'Aset';
                    throw ValidationException::withMessages([
                        'item_quantities' => "Stok {$itemName} tersedia hanya ".count($matching)." unit (diminta {$wanted}).",
                    ]);
                }
                array_push($resolvedIds, ...$matching);
            }
            if ($resolvedIds === []) {
                throw ValidationException::withMessages(['asset_ids' => 'Pilih minimal satu aset atau tentukan jumlahnya.']);
            }
            if (count($resolvedIds) > 200) {
                throw ValidationException::withMessages(['item_quantities' => 'Maksimal 200 unit dalam satu serah terima.']);
            }
            $validated['asset_ids'] = array_values(array_unique($resolvedIds));
        }

        return $validated;
    }
}
