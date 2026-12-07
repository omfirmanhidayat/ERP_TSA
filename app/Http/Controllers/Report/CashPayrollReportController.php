<?php

namespace App\Http\Controllers\Report;

use App\Exports\TableExport;
use App\Exports\WorkbookExport;
use App\Http\Controllers\CashAdvanceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\HrisEmployeeController;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Laporan > Kasbon & payroll: advances asked for in the month, and the pay of the period that ends in it. */
class CashPayrollReportController extends Controller
{
    use FiltersEmployees;

    public function index(Request $request): View
    {
        $month = HrisEmployeeController::month($request);
        $advances = $this->advances($request, $month);
        $items = $this->payrollItems($request, $month);

        return view('report::cash-payroll', [
            'month' => $month, 'advances' => $advances, 'items' => $items,
            'periods' => $this->periods($month),
            'stats' => $this->statsFrom($advances, $items),
            ...$this->filterOptions(),
        ]);
    }

    /**
     * The month's cash advances and payroll totals for the Overview, with the payroll periods ending in it.
     *
     * @return array{stats: array<string, float|int>, periods: \Illuminate\Database\Eloquent\Collection<int, PayrollPeriod>}
     */
    public function summary(Request $request, CarbonImmutable $month): array
    {
        return ['stats' => $this->statsFrom($this->advances($request, $month), $this->payrollItems($request, $month)), 'periods' => $this->periods($month)];
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, PayrollPeriod> */
    private function periods(CarbonImmutable $month): \Illuminate\Database\Eloquent\Collection
    {
        return PayrollPeriod::whereBetween('ends_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])->orderBy('ends_on')->get();
    }

    /**
     * @param  Collection<int, object>  $advances
     * @param  Collection<int, PayrollItem>  $items
     * @return array<string, float|int>
     */
    private function statsFrom(Collection $advances, Collection $items): array
    {
        $approved = $advances->where('status', 'approved');

        return [
            'advances' => $approved->sum('amount'), 'advance_count' => $approved->count(), 'pending' => $advances->where('status', 'pending')->count(),
            'deducted' => $items->sum('cash_advance'),
            'outstanding' => (float) DB::table('cash_advance_repayments')->join('cash_advance_requests', 'cash_advance_requests.id', '=', 'cash_advance_repayments.cash_advance_request_id')
                ->where('cash_advance_requests.status', 'approved')->where('cash_advance_repayments.status', 'planned')->sum('cash_advance_repayments.amount'),
            'gross' => $items->sum('gross_amount'), 'net' => $items->sum('net_amount'), 'tax' => $items->sum('income_tax'), 'people' => $items->count(),
        ];
    }

    public function export(Request $request): BinaryFileResponse
    {
        $month = HrisEmployeeController::month($request);
        $advances = $this->advances($request, $month)->map(fn (object $row) => [
            $row->request_number, CarbonImmutable::parse($row->created_at)->format('d/m/Y'), $row->employee_number, $row->full_name, $row->position_name ?? $row->job_title ?? '',
            (float) $row->amount, (float) $row->admin_fee, (float) ($row->disbursed_amount > 0 ? $row->disbursed_amount : $row->amount), (int) $row->repayment_installments,
            (float) $row->repaid, (float) $row->left, CashAdvanceController::STATUSES[$row->status] ?? $row->status, $row->reason,
        ])->all();
        $payroll = $this->payrollItems($request, $month)->map(fn (PayrollItem $item) => [
            $item->period->period_code, $item->employee->employee_number, $item->employee->full_name, $item->employee->position?->name ?? $item->employee->job_title ?? '',
            $item->gross_amount, $item->employee_deductions, $item->income_tax, $item->cash_advance, $item->net_amount, $item->employer_contributions,
            PayrollPeriod::STATUSES[$item->period->status] ?? $item->period->status,
        ])->all();

        return Excel::download(new WorkbookExport([
            new TableExport('Kasbon', ['No. kasbon', 'Diajukan', 'NIP', 'Nama', 'Jabatan', 'Jumlah', 'Biaya admin', 'Dicairkan', 'Angsuran', 'Sudah dipotong', 'Sisa', 'Status', 'Alasan'], $advances),
            new TableExport('Payroll', ['Periode', 'NIP', 'Nama', 'Jabatan', 'Gaji kotor', 'Potongan karyawan', 'PPh 21', 'Potongan kasbon', 'Gaji bersih', 'Iuran perusahaan', 'Status periode'], $payroll),
        ]), 'laporan-kasbon-payroll-'.$month->format('Y-m').'.xlsx');
    }

    /** @return Collection<int, object> */
    private function advances(Request $request, CarbonImmutable $month): Collection
    {
        $sum = fn (string $status) => DB::table('cash_advance_repayments')->whereColumn('cash_advance_request_id', 'cash_advance_requests.id')->where('status', $status)->selectRaw('COALESCE(SUM(amount), 0)');
        $query = DB::table('cash_advance_requests')->join('employees', 'employees.id', '=', 'cash_advance_requests.employee_id')
            ->leftJoin('positions', 'positions.id', '=', 'employees.position_id')
            ->select('cash_advance_requests.*', 'employees.employee_number', 'employees.full_name', 'employees.job_title', 'positions.name as position_name')
            ->selectSub($sum('paid'), 'repaid')->selectSub($sum('planned'), 'left')
            ->whereBetween('cash_advance_requests.created_at', [$month->startOfMonth(), $month->endOfMonth()])
            ->when(array_key_exists((string) $request->query('status'), CashAdvanceController::STATUSES), fn (Builder $inner) => $inner->where('cash_advance_requests.status', $request->query('status')));

        return $this->filterEmployees($query, $request)->orderByDesc('cash_advance_requests.created_at')->get();
    }

    /** @return Collection<int, PayrollItem> */
    private function payrollItems(Request $request, CarbonImmutable $month): Collection
    {
        $query = PayrollItem::query()->select('payroll_items.*')->join('employees', 'employees.id', '=', 'payroll_items.employee_id')
            ->whereHas('period', fn (EloquentBuilder $period) => $period->whereBetween('ends_on', [$month->toDateString(), $month->endOfMonth()->toDateString()]))
            ->with(['period', 'employee.position', 'employee.unit'])
            ->withSum(['lines as cash_advance' => fn (EloquentBuilder $line) => $line->where('code', 'CASH_ADVANCE')], 'amount');

        return $this->filterEmployees($query, $request)->orderBy('employees.full_name')->get()
            ->each(fn (PayrollItem $item) => $item->cash_advance = (float) $item->cash_advance);
    }
}
