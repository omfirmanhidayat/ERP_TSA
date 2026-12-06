<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeePayrollComponent;
use App\Models\PayrollComponent;
use App\Models\PayrollPeriod;
use App\Models\TaxOpeningBalance;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Pay components and what each employee gets for them. */
class PayrollComponentController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $employees = Employee::where('employment_status', 'active')->with('unit')->orderBy('employee_number')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('full_name', 'like', "%{$search}%")->orWhere('employee_number', 'like', "%{$search}%")))->get();
        $amounts = EmployeePayrollComponent::inForce($employees->pluck('id'), CarbonImmutable::today());

        return view('hris::payroll.components', [
            'tab' => $request->query('tab') === 'components' ? 'components' : 'employees',
            'employees' => $request->boolean('unset') ? $employees->reject(fn (Employee $employee) => $amounts->has($employee->id)) : $employees,
            'amounts' => $amounts,
            'unsetCount' => $employees->reject(fn (Employee $employee) => $amounts->has($employee->id))->count(),
            'components' => PayrollComponent::orderBy('component_type', 'desc')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->component($request);
        $code = $base = Str::upper(Str::limit(Str::slug($data['name'], '_'), 32, '')) ?: 'KOMPONEN';
        for ($number = 2; PayrollComponent::where('code', $code)->exists(); $number++) {
            $code = "{$base}_{$number}";
        }
        PayrollComponent::create($data + ['code' => $code, 'is_active' => true]);

        return redirect()->route('hris.payroll-components.index', ['tab' => 'components'])->with('status', "Komponen {$data['name']} ditambahkan.");
    }

    public function update(Request $request, PayrollComponent $component): RedirectResponse
    {
        abort_if(in_array($component->code, PayrollComponent::AUTOMATIC, true), 409, 'Komponen ini dihitung otomatis dan tidak bisa diubah.');
        $component->update($this->component($request) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('hris.payroll-components.index', ['tab' => 'components'])->with('status', "Komponen {$component->name} disimpan.");
    }

    /** A new amount starts on a date; earlier amounts stay as history. */
    public function assign(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'payroll_component_id' => ['required', Rule::exists('payroll_components', 'id')->where('is_active', true)->whereNotIn('code', PayrollComponent::AUTOMATIC)],
            'amount' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ]);
        if ($this->isLocked($employee, $data['effective_from'])) {
            return back()->withInput()->withErrors(['effective_from' => 'Gaji pada tanggal itu sudah disetujui. Pilih tanggal setelah periode terakhir yang disetujui.']);
        }
        $row = EmployeePayrollComponent::where('employee_id', $employee->id)->where('payroll_component_id', $data['payroll_component_id'])->whereDate('effective_from', $data['effective_from'])->first()
            ?? new EmployeePayrollComponent(['employee_id' => $employee->id]);
        $row->fill($data)->save();

        return $this->toSalary($employee, 'Komponen gaji disimpan.');
    }

    public function unassign(Employee $employee, EmployeePayrollComponent $amount): RedirectResponse
    {
        abort_unless($amount->employee_id === $employee->id, 404);
        if ($this->isLocked($employee, $amount->effective_from->toDateString())) {
            return back()->withErrors(['amount' => 'Nilai ini sudah dipakai pada gaji yang disetujui. Untuk menghentikannya, isi nilai baru 0 dengan tanggal berlaku berikutnya.']);
        }
        $amount->delete();

        return $this->toSalary($employee, 'Nilai dihapus.');
    }

    /** Marks the ticked employees as having passed probation on a date, or as not passed yet. */
    public function probation(Request $request): RedirectResponse
    {
        $clears = $request->input('action') === 'clear';
        $data = $request->validate([
            'employee_ids' => ['required', 'array'],
            'employee_ids.*' => ['integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'probation_ends_on' => [Rule::requiredIf(! $clears), 'nullable', 'date_format:Y-m-d'],
        ], ['employee_ids.required' => 'Centang dulu karyawannya.', 'probation_ends_on.required' => 'Isi tanggal lulus probation.']);
        $employees = Employee::whereIn('id', $data['employee_ids'])->get();
        $date = $clears ? null : CarbonImmutable::parse($data['probation_ends_on']);

        $early = $date ? $employees->filter(fn (Employee $employee) => $employee->join_date->gt($date)) : collect();
        if ($early->isNotEmpty()) {
            return back()->withInput()->withErrors(['probation_ends_on' => 'Tanggal ini sebelum tanggal bergabung '.$early->pluck('full_name')->join(', ', ' dan ').'.']);
        }
        Employee::whereIn('id', $employees->pluck('id'))->update(['probation_ends_on' => $date?->toDateString(), 'updated_at' => now()]);

        return back()->with('status', $clears
            ? $employees->count().' karyawan ditandai belum lulus probation.'
            : 'Tanggal lulus probation '.$employees->count().' karyawan disimpan: '.$date->translatedFormat('j F Y').'. Hitung ulang periode yang masih terbuka.');
    }

    /** Income and tax before payroll ran in this system, needed for the yearly tax calculation. */
    public function openingBalance(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2024', 'max:2100'], 'through_month' => ['required', 'integer', 'min:1', 'max:12'],
            'taxable_gross' => ['required', 'integer', 'min:0'], 'pension_contribution' => ['required', 'integer', 'min:0'], 'tax_withheld' => ['required', 'integer', 'min:0'],
        ]);
        TaxOpeningBalance::updateOrCreate(['employee_id' => $employee->id, 'year' => $data['year']], $data);

        return $this->toSalary($employee, 'Saldo awal pajak disimpan. Hitung ulang periode yang masih terbuka.');
    }

    private function toSalary(Employee $employee, string $message): RedirectResponse
    {
        return redirect()->route('hris.employees.show', ['employee' => $employee, 'tab' => 'salary'])->with('status', $message);
    }

    /** The employee already has approved pay for the month of this date or a later one. */
    private function isLocked(Employee $employee, string $date): bool
    {
        return PayrollPeriod::whereIn('status', ['approved', 'paid'])->whereDate('ends_on', '>=', $date)
            ->whereHas('items', fn ($query) => $query->where('employee_id', $employee->id))->exists();
    }

    /** @return array<string, mixed> */
    private function component(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'component_type' => ['required', Rule::in(array_keys(PayrollComponent::TYPES))],
            'calculation_type' => ['required', Rule::in(array_keys(PayrollComponent::CALCULATIONS))],
        ]);
        $earning = $data['component_type'] === 'earning';

        return $data + ['taxable' => $earning && $request->boolean('taxable'), 'bpjs_basis' => $earning && $request->boolean('bpjs_basis')];
    }
}
