<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetItem;
use App\Models\Employee;
use App\Services\AssetAccess;
use App\Services\EmployeeRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Employees ask for equipment, the warehouse approves and hands it over. */
class AssetRequestController extends Controller
{
    public const STATUSES = ['pending' => 'Menunggu persetujuan', 'approved' => 'Siap diserahkan', 'fulfilled' => 'Sudah diserahkan', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    public function __construct(private readonly EmployeeRequests $requests) {}

    public function index(Request $request): View
    {
        abort_unless(AssetAccess::seesRequests($request->user()), 403);
        $requests = AssetAccess::requestRows($request->user());
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? $request->query('status') : null;
        $decidable = $this->requests->pendingFor($request->user())->where('type', 'asset')->keyBy(fn (object $item) => $item->request->id);
        $available = Asset::where('status', 'available')->selectRaw('asset_item_id, COUNT(*) as total')->groupBy('asset_item_id')->pluck('total', 'asset_item_id');

        return view('asset::requests.index', [
            'status' => $status, 'decidable' => $decidable, 'available' => $available,
            'counts' => (clone $requests)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'rows' => $requests->join('employees', 'employees.id', '=', 'asset_requests.employee_id')->join('asset_items', 'asset_items.id', '=', 'asset_requests.asset_item_id')
                ->select('asset_requests.*', 'employees.full_name', 'employees.employee_number', 'asset_items.name as item_name_current', 'asset_items.code as item_code')
                ->when($status, fn ($query) => $query->where('asset_requests.status', $status))
                ->orderByRaw("CASE asset_requests.status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")->orderByDesc('asset_requests.created_at')->limit(200)->get()
                ->each(function (object $row): void {
                    $employee = Employee::withTrashed()->with('manager.manager')->find($row->employee_id);
                    $row->trail = $this->requests->progress('asset', $row->id, $employee)['trail'];
                }),
        ]);
    }

    /** The employee's own equipment and requests. */
    public function mine(Request $request): View
    {
        abort_unless(AssetAccess::own($request->user()), 403);
        $employee = $request->user()->employee ?? abort(403, 'Akun ini belum terhubung dengan data karyawan.');

        return view('asset::requests.mine', [
            'employee' => $employee,
            'assets' => Asset::with(['item', 'branch'])->where('assigned_employee_id', $employee->id)->where('status', 'assigned')->orderBy('assigned_at')->get(),
            'history' => $this->requests->history($employee)->where('type', 'asset')->values(),
            'items' => AssetItem::with('category')->where('is_active', true)->where('is_requestable', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $employee = $request->user()->employee ?? abort(403, 'Akun ini belum terhubung dengan data karyawan.');
        $status = $this->requests->submit($request, 'asset', $employee);

        return redirect()->route('asset.mine')->with('status', $status === 'approved' ? 'Permintaan langsung disetujui. Gudang akan menyerahkan barangnya.' : 'Permintaan dikirim ke gudang untuk disetujui.');
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('asset.mine.request');
        $employee = $request->user()->employee ?? abort(403);
        $this->requests->cancel('asset', $id, $employee);

        return redirect()->route('asset.mine')->with('status', 'Permintaan dibatalkan.');
    }
}
