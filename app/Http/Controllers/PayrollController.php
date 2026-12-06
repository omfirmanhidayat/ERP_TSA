<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Services\PayrollProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayrollController extends Controller
{
    public function index(): View
    {
        Gate::authorize('hris.payroll.view');
        $latest = PayrollPeriod::orderByDesc('ends_on')->first();

        return view('hris::payroll.index', [
            'periods' => PayrollPeriod::withCount('items')->withSum('items', 'gross_amount')->withSum('items', 'net_amount')->withSum('items', 'employer_contributions')
                ->orderByDesc('ends_on')->get(),
            'nextMonth' => $latest ? $latest->ends_on->addDay()->startOfMonth() : CarbonImmutable::today()->startOfMonth(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'payment_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $starts = CarbonImmutable::parse($data['month'].'-01');
        $ends = $starts->endOfMonth()->startOfDay();
        if (PayrollPeriod::whereDate('starts_on', '<=', $ends->toDateString())->whereDate('ends_on', '>=', $starts->toDateString())->exists()) {
            return back()->withInput()->withErrors(['month' => 'Periode '.$starts->translatedFormat('F Y').' sudah ada.']);
        }
        $period = PayrollPeriod::create([
            'period_code' => $data['month'], 'starts_on' => $starts, 'ends_on' => $ends, 'payment_date' => $data['payment_date'] ?? null, 'status' => 'draft',
        ]);

        return redirect()->route('hris.payroll.show', $period);
    }

    public function show(PayrollPeriod $period, PayrollProcessor $processor): View
    {
        Gate::authorize('hris.payroll.view');
        $items = $period->items()->with(['employee', 'lines'])->get()->sortBy('employee.employee_number')->values();

        return view('hris::payroll.show', [
            'period' => $period->load(['processor', 'approver', 'payer']),
            'items' => $items,
            'issues' => $period->isOpen() ? $processor->readiness($period) : [],
            'employerCosts' => $items->flatMap->lines->where('component_type', 'employer')->groupBy('label')->map->sum('amount'),
        ]);
    }

    public function calculate(PayrollPeriod $period, Request $request, PayrollProcessor $processor): RedirectResponse
    {
        $count = $processor->calculate($period, $request->user());

        return redirect()->route('hris.payroll.show', $period)->with('status', "Gaji {$count} karyawan dihitung. Periksa dulu sebelum disetujui.");
    }

    public function approve(PayrollPeriod $period, Request $request, PayrollProcessor $processor): RedirectResponse
    {
        $processor->approve($period, $request->user());

        return back()->with('status', 'Gaji '.$period->title().' disetujui dan dikunci.');
    }

    public function reopen(PayrollPeriod $period, PayrollProcessor $processor): RedirectResponse
    {
        $processor->reopen($period);

        return back()->with('status', 'Periode dibuka kembali dan bisa dihitung ulang.');
    }

    public function markPaid(PayrollPeriod $period, Request $request, PayrollProcessor $processor): RedirectResponse
    {
        $data = $request->validate(['payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], ['payment_date.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.']);
        $processor->markPaid($period, CarbonImmutable::parse($data['payment_date']), $request->user());

        return back()->with('status', 'Gaji '.$period->title().' ditandai sudah dibayar. Slip gaji sekarang terlihat oleh karyawan.');
    }

    public function destroy(PayrollPeriod $period): RedirectResponse
    {
        abort_unless($period->isOpen(), 409, 'Periode yang sudah disetujui tidak bisa dihapus.');
        $period->delete();

        return redirect()->route('hris.payroll.index')->with('status', 'Periode '.$period->title().' dihapus.');
    }

    /** Transfer list with bank accounts and the breakdown per employee. */
    public function export(PayrollPeriod $period): BinaryFileResponse
    {
        Gate::authorize('hris.payroll.view');
        $sum = fn (PayrollItem $item, array $codes) => $item->lines->whereIn('code', $codes)->where('component_type', 'deduction')->sum('amount');
        $bpjs = ['BPJS_HEALTH_EMPLOYEE', 'JHT_EMPLOYEE', 'JP_EMPLOYEE'];
        $rows = $period->items()->with(['employee', 'lines'])->get()->sortBy('employee.employee_number')->map(fn (PayrollItem $item) => [
            $item->employee->employee_number, $item->employee->full_name, $item->employee->bank_name, $item->employee->bank_account_number, $item->employee->bank_account_name,
            $item->gross_amount, $sum($item, $bpjs), $item->income_tax, $item->employee_deductions - $sum($item, $bpjs) - $item->income_tax,
            $item->net_amount, $item->employer_contributions, $item->employer_income_tax,
        ])->values()->all();

        return Excel::download(new TableExport('Gaji '.$period->ends_on->format('m-Y'), [
            'NIP', 'Nama', 'Bank', 'No. rekening', 'Atas nama', 'Gaji kotor', 'BPJS karyawan', 'PPh 21 dipotong', 'Potongan lain', 'Dibayarkan', 'BPJS perusahaan', 'PPh 21 ditanggung perusahaan',
        ], $rows), 'gaji-'.$period->ends_on->format('Y-m').'.xlsx');
    }

    /** One payslip: HR sees every one, employees only their own once it has been paid. */
    public function payslip(Request $request, PayrollItem $item): View
    {
        $isOwner = $request->user()->employee?->id === $item->employee_id;
        abort_unless($request->user()->can('hris.payroll.view') || ($isOwner && $item->period->status === 'paid'), 403);

        return view('hris::payroll.payslip', ['item' => $item->load(['employee', 'lines', 'period']), 'isOwner' => $isOwner]);
    }

    public function mine(Request $request): View
    {
        $employee = $request->user()->employee ?? abort(403, 'Akun ini belum terhubung dengan data karyawan.');

        return view('hris::payroll.mine', ['items' => self::paidItems($employee->id)]);
    }

    /** @return Collection<int, PayrollItem> */
    public static function paidItems(int $employeeId): Collection
    {
        return PayrollItem::where('employee_id', $employeeId)->whereHas('period', fn ($query) => $query->where('status', 'paid'))
            ->with('period')->get()->sortByDesc('period.ends_on')->values();
    }
}
