<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Services\PayrollProcessor;
use App\Services\PayrollWorkOrderBonuses;
use App\Services\PayslipAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayrollController extends Controller
{
    private const UNLOCK = 'hris.payslips.unlocked';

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

    public function show(PayrollPeriod $period, PayrollProcessor $processor, PayrollWorkOrderBonuses $bonuses): View
    {
        Gate::authorize('hris.payroll.view');
        $items = $period->items()->with(['employee', 'lines'])->get()->sortBy('employee.employee_number')->values();
        $woPayments = $bonuses->payments($period);

        return view('hris::payroll.show', [
            'period' => $period->load(['processor', 'approver', 'payer']),
            'items' => $items,
            'issues' => $period->isOpen() ? $processor->readiness($period) : [],
            'employerCosts' => $items->flatMap->lines->where('component_type', 'employer')->groupBy('label')->map->sum('amount'),
            'woSummary' => [
                'recipients' => $woPayments->count(),
                'total_bonus' => (int) $woPayments->sum('amount'),
                'tier_base_count' => $woPayments->filter(fn (object $row) => $row->base_salary !== null)->count(),
            ],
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

    public function destroy(PayrollPeriod $period, PayrollWorkOrderBonuses $bonuses): RedirectResponse
    {
        DB::transaction(function () use ($period, $bonuses) {
            $locked = PayrollPeriod::whereKey($period)->lockForUpdate()->firstOrFail();
            abort_unless($locked->isOpen(), 409, 'Periode yang sudah disetujui tidak bisa dihapus.');
            if ($bonuses->projectRows($locked)->exists() || $bonuses->entryRows($locked)->exists() || $bonuses->teamRows($locked)->exists() || $bonuses->legacyRows($locked)->exists()) {
                throw ValidationException::withMessages(['payroll' => 'Periode masih memiliki catatan bonus. Selesaikan catatan bonus terlebih dahulu.']);
            }
            $locked->delete();
        });

        return redirect()->route('hris.payroll.index')->with('status', 'Periode '.$period->title().' dihapus.');
    }

    /** Transfer list with bank accounts and the breakdown per employee. */
    public function export(PayrollPeriod $period): BinaryFileResponse
    {
        Gate::authorize('hris.payroll.view');
        abort_if($period->status === 'draft', 409, 'Hitung gaji sebelum mengunduh daftar transfer.');
        $deductionSum = fn (PayrollItem $item, array $codes) => $item->lines->whereIn('code', $codes)->where('component_type', 'deduction')->sum('amount');
        $earningSum = fn (PayrollItem $item, array $codes) => $item->lines->whereIn('code', $codes)->where('component_type', 'earning')->sum('amount');
        $bpjs = ['BPJS_HEALTH_EMPLOYEE', 'JHT_EMPLOYEE', 'JP_EMPLOYEE'];
        $rows = $period->items()->with(['employee', 'lines'])->get()->sortBy('employee.employee_number')->map(function (PayrollItem $item) use ($deductionSum, $earningSum, $bpjs): array {
            $bpjsAmount = $deductionSum($item, $bpjs);
            $cashAdvance = $deductionSum($item, ['CASH_ADVANCE']);

            return [
                $item->employee->employee_number, $item->employee->full_name, $item->employee->bank_name, $item->employee->bank_account_number, $item->employee->bank_account_name,
                $earningSum($item, ['WO_BONUS']), $item->gross_amount, $bpjsAmount, $item->income_tax, $cashAdvance,
                $item->employee_deductions - $bpjsAmount - $item->income_tax - $cashAdvance,
                $item->net_amount, $item->employer_contributions, $item->employer_income_tax,
            ];
        })->values()->all();

        return Excel::download(new TableExport('Gaji '.$period->ends_on->format('m-Y'), [
            'NIP', 'Nama', 'Bank', 'No. rekening', 'Atas nama', 'Bonus WO', 'Gaji kotor', 'BPJS karyawan', 'PPh 21 dipotong', 'Kasbon', 'Potongan lain', 'Dibayarkan', 'BPJS perusahaan', 'PPh 21 ditanggung perusahaan',
        ], $rows), 'gaji-'.$period->ends_on->format('Y-m').'.xlsx');
    }

    /** One payslip: HR sees every one, employees only their own once it has been paid. */
    public function payslip(Request $request, PayrollItem $item, PayslipAccess $access): Response|RedirectResponse
    {
        $isOwner = $request->user()->employee?->id === $item->employee_id;
        abort_unless($request->user()->can('hris.payroll.view') || ($isOwner && $item->period->status === 'paid'), 403);
        if (! $request->user()->can('hris.payroll.view') && ! $this->unlocked($request, $access)) {
            return redirect()->route('hris.me.payslips');
        }

        return response()->view('hris::payroll.payslip', ['item' => $item->load(['employee', 'lines', 'period']), 'isOwner' => $isOwner])
            ->header('Cache-Control', 'private, no-store');
    }

    public function mine(Request $request, PayslipAccess $access): Response
    {
        $employee = $request->user()->employee ?? abort(403, 'Akun ini belum terhubung dengan data karyawan.');
        $open = $this->unlocked($request, $access);

        return response()->view('hris::payroll.mine', ['open' => $open, 'items' => $open ? self::paidItems($employee->id) : collect()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function unlock(Request $request, PayslipAccess $access): RedirectResponse
    {
        $employee = $request->user()->employee ?? abort(403);
        try {
            $date = $request->validate(['birth_date' => ['required', 'date_format:Y-m-d']], [], ['birth_date' => 'tanggal lahir'])['birth_date'];
            $access->verify($employee, $date);
        } catch (ValidationException $error) {
            return redirect()->route('hris.me.payslips')->withErrors($error->errors());
        }
        $request->session()->put(self::UNLOCK, [
            'subject' => $access->subject($employee),
            'until' => now()->addMinutes(PayslipAccess::MINUTES)->timestamp,
        ]);

        return redirect()->route('hris.me.payslips');
    }

    private function unlocked(Request $request, PayslipAccess $access): bool
    {
        $employee = $request->user()->employee;
        $open = $request->session()->get(self::UNLOCK);

        return $employee && ($open['until'] ?? 0) > now()->timestamp
            && hash_equals($access->subject($employee), $open['subject'] ?? '');
    }

    /** @return Collection<int, PayrollItem> */
    public static function paidItems(int $employeeId): Collection
    {
        return PayrollItem::where('employee_id', $employeeId)->whereHas('period', fn ($query) => $query->where('status', 'paid'))
            ->with('period')->get()->sortByDesc('period.ends_on')->values();
    }
}
