<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetBranch;
use App\Models\AssetItem;
use App\Models\AssetTransaction;
use App\Models\Employee;
use App\Services\AssetLedger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Goods in, goods out, hand-overs to employees, adjustments and losses. */
class AssetTransactionController extends Controller
{
    public function __construct(private readonly AssetLedger $ledger) {}

    public function index(Request $request, string $type): View
    {
        Gate::authorize('asset.view');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : CarbonImmutable::today()->startOfMonth();

        return view('asset::transactions.index', [
            'type' => $type, 'month' => $month,
            'transactions' => AssetTransaction::with(['branch', 'destination', 'employee', 'author'])->withCount('lines')->where('type', $type)
                ->whereBetween('transacted_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])->latest('transacted_on')->latest('id')->get(),
            'holders' => $type === 'assignment' ? Asset::with(['item', 'holder.unit'])->where('status', 'assigned')->get()->groupBy('assigned_employee_id')->sortByDesc(fn ($assets) => $assets->count()) : collect(),
        ]);
    }

    public function create(Request $request, string $type): View
    {
        Gate::authorize('asset.manage');
        $reasons = AssetLedger::TYPES[$type][2];
        $reason = array_key_exists((string) $request->query('reason'), $reasons) ? $request->query('reason') : array_key_first($reasons);
        $assetRequest = $request->filled('request') ? DB::table('asset_requests')->where('status', 'approved')->find($request->integer('request')) : null;
        $branches = AssetBranch::where('is_active', true)->orderByDesc('is_warehouse')->orderBy('name')->get();
        $branchId = $request->integer('branch') ?: ($branches->firstWhere('is_warehouse', true) ?? $branches->first())?->id;

        return view('asset::transactions.form', [
            'type' => $type, 'reason' => $reason, 'reasons' => $reasons, 'branches' => $branches, 'branchId' => $branchId, 'assetRequest' => $assetRequest,
            'requestEmployee' => $assetRequest ? Employee::find($assetRequest->employee_id) : null,
            'requestItem' => $assetRequest ? AssetItem::find($assetRequest->asset_item_id) : null,
            'assets' => $type === 'in' && in_array($reason, AssetLedger::NEW_UNITS, true) ? collect()
                : $this->ledger->eligible($type, $reason, $branchId)->get()->sortByDesc(fn (Asset $asset) => $assetRequest && $asset->asset_item_id === $assetRequest->asset_item_id)->values(),
            'items' => AssetItem::with('category')->where('is_active', true)->orderBy('name')->get(),
            'employees' => Employee::where('employment_status', 'active')->orderBy('full_name')->get(['id', 'employee_number', 'full_name']),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        Gate::authorize('asset.manage');
        $data = $this->validated($request, $type);
        $transaction = $this->ledger->record($type, $data, $request->user());

        return redirect()->route('asset.transactions.show', $transaction)->with('status', AssetLedger::TYPES[$type][0].' '.$transaction->number.' dicatat.');
    }

    public function show(AssetTransaction $transaction): View
    {
        Gate::authorize('asset.view');

        return view('asset::transactions.show', ['transaction' => $transaction->load([
            'lines.asset.item', 'branch', 'destination', 'employee.unit', 'author',
        ])]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $type): array
    {
        $reason = (string) $request->input('reason');
        $new = $type === 'in' && in_array($reason, AssetLedger::NEW_UNITS, true);
        $branch = ['required', 'integer', Rule::exists('asset_branches', 'id')->where('is_active', true)];
        $condition = ['required', Rule::in(array_keys(Asset::CONDITIONS))];
        $rules = [
            'reason' => ['required', Rule::in(array_keys(AssetLedger::TYPES[$type][2]))],
            'transacted_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:80'], 'counterparty' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:2000'],
        ];
        $rules = [...$rules, ...($new ? [
            'asset_branch_id' => $branch, 'asset_item_id' => ['required', 'integer', Rule::exists('asset_items', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'], 'unit_cost' => ['required', 'integer', 'min:0', 'max:99999999999'],
            'serial_numbers' => ['nullable', 'string', 'max:5000'], 'warranty_until' => ['nullable', 'date_format:Y-m-d'], 'condition' => $condition,
        ] : ['asset_ids' => ['required', 'array', 'min:1', 'max:200'], 'asset_ids.*' => ['integer', 'distinct', Rule::exists('assets', 'id')]])];
        $rules = [...$rules, ...match ("{$type}.{$reason}") {
            'in.transfer_in', 'adjustment.found' => ['asset_branch_id' => $branch, 'condition' => $condition],
            'in.service_return', 'in.loan_return', 'adjustment.condition' => ['condition' => $condition],
            'out.transfer' => ['asset_branch_id' => $branch, 'destination_branch_id' => [...$branch, 'different:asset_branch_id']],
            'out.service', 'out.loan' => ['counterparty' => ['required', 'string', 'max:255']],
            'out.sale' => ['counterparty' => ['required', 'string', 'max:255'], 'total_value' => ['required', 'integer', 'min:0', 'max:99999999999']],
            'out.disposal' => ['notes' => ['required', 'string', 'min:5', 'max:2000']],
            'assignment.assign' => [
                'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('employment_status', 'active')], 'condition' => $condition,
                'asset_request_id' => ['nullable', 'integer', Rule::exists('asset_requests', 'id')->where('status', 'approved')],
            ],
            'assignment.return' => ['asset_branch_id' => $branch, 'condition' => $condition],
            'adjustment.value' => ['values' => ['required', 'array'], 'values.*' => ['nullable', 'integer', 'min:0', 'max:99999999999']],
            'adjustment.location' => ['destination_branch_id' => $branch],
            default => $type === 'lost' ? [
                'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')], 'notes' => ['required', 'string', 'min:10', 'max:2000'],
                'total_value' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            ] : [],
        }];
        $rules += ['asset_branch_id' => ['nullable', 'integer', Rule::exists('asset_branches', 'id')]];

        return $request->validate($rules, [
            'asset_ids.required' => 'Pilih minimal satu aset.', 'destination_branch_id.different' => 'Cabang tujuan harus berbeda dari cabang asal.',
            'notes.required' => $type === 'lost' ? 'Tulis kronologi kejadiannya.' : 'Tulis alasan penghapusan.', 'counterparty.required' => match ($reason) {
                'service' => 'Isi nama bengkel atau vendor perbaikan.', 'loan' => 'Isi nama peminjam.', default => 'Isi nama pembeli.',
            },
        ]);
    }
}
