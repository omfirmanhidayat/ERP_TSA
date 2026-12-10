<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Models\Employee;
use App\Services\CashAdvancePolicy;
use App\Services\EmployeeRequestAccess;
use App\Services\EmployeeRequests;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Cash advances for HR and finance: the list, the print-out, the export, and the rules. */
class CashAdvanceController extends Controller
{
    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    public function __construct(private readonly EmployeeRequests $requests, private readonly CashAdvancePolicy $policy, private readonly EmployeeRequestAccess $access) {}

    public function index(Request $request): View
    {
        abort_unless(EmployeeRequestAccess::canView($request->user(), 'cash_advance'), 403);
        $month = $this->month($request);
        $rows = $this->rows($request, $month)->get()->each(fn (object $row) => $this->describe($row));
        $approved = $rows->where('status', 'approved');

        return view('hris::cash-advances.index', [
            'rows' => $rows, 'month' => $month, 'settings' => $this->policy->settings(),
            'totals' => [
                'count' => $approved->count(), 'amount' => $approved->sum('amount'), 'fee' => $approved->sum('admin_fee'),
                'disbursed' => $approved->sum(fn (object $row) => $row->disbursed_amount > 0 ? $row->disbursed_amount : $row->amount),
                'owed' => $approved->sum('left'), 'pending' => $rows->where('status', 'pending')->count(),
            ],
            'employees' => $this->access->recordableEmployees($request->user(), 'cash_advance')->orderBy('full_name')->get(['id', 'employee_number', 'full_name']),
        ]);
    }

    /** What one employee may borrow now, for the form that HR fills in with them. */
    public function quote(Request $request, Employee $employee): JsonResponse
    {
        abort_unless($this->access->recordableEmployees($request->user(), 'cash_advance')->whereKey($employee->id)->exists(), 403);

        return response()->json($this->policy->quote($employee));
    }

    /** HR records an advance with the employee at their desk: the employee reads the terms and signs on screen. */
    public function store(Request $request): RedirectResponse
    {
        $scope = $this->access->recordableEmployees($request->user(), 'cash_advance');
        abort_unless($scope->exists(), 403);
        $employee = $scope->find($request->validate(['employee_id' => ['required', 'integer']])['employee_id']) ?? abort(403);
        $status = $this->requests->submit($request, 'cash_advance', $employee);

        return redirect()->route('hris.cash-advances.index')->with('status', $status === 'approved' ? 'Kasbon langsung disetujui sesuai aturan otomatis.' : 'Kasbon dikirim untuk disetujui.');
    }

    /** The signed statement, once approved: for HR, finance, and the employee it belongs to. */
    public function print(Request $request, int $id): View
    {
        $row = DB::table('cash_advance_requests')->find($id) ?? abort(404);
        $employee = Employee::withTrashed()->with(['unit', 'manager.manager'])->findOrFail($row->employee_id);
        abort_unless($this->access->canViewEmployee($request->user(), 'cash_advance', $employee->id) || $request->user()->employee?->id === $employee->id, 403);
        abort_unless($row->status === 'approved', 404, 'Kasbon bisa dicetak setelah disetujui.');
        $this->describe($row);

        return view('hris::cash-advances.print', [
            'row' => $row, 'employee' => $employee, 'facts' => $this->requests->facts('cash_advance', $row),
            'trail' => $this->requests->progress('cash_advance', $row->id, $employee)['trail'],
            'repayments' => DB::table('cash_advance_repayments')->leftJoin('payroll_periods', 'payroll_periods.id', '=', 'cash_advance_repayments.payroll_period_id')
                ->where('cash_advance_request_id', $row->id)->orderBy('cash_advance_repayments.id')->get(['cash_advance_repayments.*', 'payroll_periods.period_code']),
            'signature' => $row->signature_path && Storage::disk('local')->exists($row->signature_path)
                ? 'data:'.(Storage::disk('local')->mimeType($row->signature_path) ?: 'image/png').';base64,'.base64_encode(Storage::disk('local')->get($row->signature_path)) : null,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        abort_unless(EmployeeRequestAccess::canView($request->user(), 'cash_advance'), 403);
        $month = $this->month($request);
        $rows = $this->rows($request, $month)->get()->each(fn (object $row) => $this->describe($row))->map(fn (object $row) => [
            $row->request_number, CarbonImmutable::parse($row->created_at)->format('d/m/Y'), $row->employee_number, $row->full_name, $row->unit_name ?? '',
            $row->bank_name ?? '', $row->bank_account_number ?? '', $row->bank_account_name ?? '',
            (float) $row->amount, (float) $row->admin_fee, (float) ($row->disbursed_amount > 0 ? $row->disbursed_amount : $row->amount),
            (int) $row->repayment_installments === 1 ? 'Sekaligus' : $row->repayment_installments.' kali', (float) $row->repaid, (float) $row->left,
            self::STATUSES[$row->status] ?? $row->status, $row->decided_at ? CarbonImmutable::parse($row->decided_at)->format('d/m/Y') : '', $row->reason,
        ])->values()->all();

        return Excel::download(new TableExport('Kasbon '.$month->format('m-Y'), [
            'No. kasbon', 'Tanggal', 'NIP', 'Nama', 'Unit', 'Bank', 'No. rekening', 'Atas nama',
            'Nominal', 'Biaya admin', 'Ditransfer', 'Potong gaji', 'Sudah dipotong', 'Sisa', 'Status', 'Diputuskan', 'Alasan',
        ], $rows), 'kasbon-'.$month->format('Y-m').'.xlsx');
    }

    public function settings(): View
    {
        Gate::authorize('hris.settings.manage');

        return view('hris::cash-advances.settings', ['settings' => $this->policy->settings()]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        Gate::authorize('hris.settings.manage');
        $data = $request->validate([
            'limit_basis' => ['required', Rule::in(array_keys(CashAdvancePolicy::BASES))],
            'limit_percent' => ['required', 'numeric', 'min:1', 'max:100'],
            'admin_fee_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'minimum_amount' => ['required', 'integer', 'min:0', 'max:100000000'],
            'allow_installments' => ['boolean'],
            'max_installments' => ['required_if:allow_installments,1', 'nullable', 'integer', 'min:2', 'max:24'],
            'terms' => ['required', 'string', 'min:20', 'max:5000'],
        ], ['max_installments.required_if' => 'Isi jumlah angsuran paling banyak.']);
        $data['allow_installments'] = $request->boolean('allow_installments');
        $data['max_installments'] = $data['allow_installments'] ? (int) $data['max_installments'] : 1;
        DB::table('cash_advance_settings')->where('id', $this->policy->settings()->id)->update($data + ['updated_by' => $request->user()->id, 'updated_at' => now()]);

        return redirect()->route('hris.cash-advances.settings')->with('status', 'Aturan kasbon disimpan. Berlaku untuk pengajuan berikutnya.');
    }

    private function month(Request $request): CarbonImmutable
    {
        $value = (string) $request->query('month');

        return preg_match('/^\d{4}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m', $value) : CarbonImmutable::today()->startOfMonth();
    }

    private function rows(Request $request, CarbonImmutable $month): Builder
    {
        $repaid = fn (string $status) => DB::table('cash_advance_repayments')->whereColumn('cash_advance_request_id', 'cash_advance_requests.id')->where('status', $status)->selectRaw('COALESCE(SUM(amount), 0)');
        $employeeIds = $this->access->visibleIds($request->user(), 'cash_advance');

        return DB::table('cash_advance_requests')
            ->when($employeeIds !== null, fn (Builder $query) => $query->whereIn('cash_advance_requests.employee_id', $employeeIds))
            ->join('employees', 'employees.id', '=', 'cash_advance_requests.employee_id')
            ->leftJoin('organizational_units', 'organizational_units.id', '=', 'employees.organizational_unit_id')
            ->select('cash_advance_requests.*', 'employees.employee_number', 'employees.full_name', 'employees.bank_name', 'employees.bank_account_number', 'employees.bank_account_name', 'organizational_units.name as unit_name')
            ->selectSub($repaid('paid'), 'repaid')->selectSub($repaid('planned'), 'left')
            ->selectSub(DB::table('approval_requests')->whereColumn('request_id', 'cash_advance_requests.id')->where('request_type', 'cash_advance')->select('completed_at')->limit(1), 'decided_at')
            ->whereBetween('cash_advance_requests.created_at', [$month->startOfMonth(), $month->endOfMonth()])
            ->when(array_key_exists((string) $request->query('status'), self::STATUSES), fn (Builder $query) => $query->where('cash_advance_requests.status', $request->query('status')))
            ->when($request->filled('q'), fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('employees.full_name', 'like', '%'.$request->query('q').'%')
                ->orWhere('employees.employee_number', 'like', '%'.$request->query('q').'%')->orWhere('cash_advance_requests.request_number', 'like', '%'.$request->query('q').'%')))
            ->orderByRaw("CASE WHEN cash_advance_requests.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('cash_advance_requests.created_at');
    }

    private function describe(object $row): void
    {
        $employee = Employee::withTrashed()->with('manager.manager')->find($row->employee_id);
        $row->trail = $employee ? $this->requests->progress('cash_advance', $row->id, $employee)['trail'] : [];
        $row->repaid ??= DB::table('cash_advance_repayments')->where('cash_advance_request_id', $row->id)->where('status', 'paid')->sum('amount');
        $row->left ??= DB::table('cash_advance_repayments')->where('cash_advance_request_id', $row->id)->where('status', 'planned')->sum('amount');
    }
}
