<?php

namespace App\Http\Controllers;

use App\Models\PayrollRule;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** BPJS and PPh 21 rates, kept as dated versions. */
class PayrollRuleController extends Controller
{
    private const PERCENT = ['required', 'numeric', 'min:0', 'max:100'];

    private const RUPIAH = ['required', 'integer', 'min:0', 'max:9999999999'];

    public function index(): View
    {
        $today = CarbonImmutable::today();
        $march = $today->setDate($today->year, 3, 1);
        $bpjs = PayrollRule::inForce('bpjs', $today);

        return view('hris::payroll.rules', [
            'current' => ['bpjs' => $bpjs, 'pph21' => PayrollRule::inForce('pph21', $today)],
            'versions' => PayrollRule::where('is_active', true)->orderByDesc('effective_from')->get()->groupBy('rule_type'),
            'isCapOutdated' => $bpjs && $bpjs->effective_from->lt($march->gt($today) ? $march->subYear() : $march),
        ]);
    }

    public function create(Request $request, string $type): View
    {
        $latest = PayrollRule::find($request->integer('version')) ?? PayrollRule::where('rule_type', $type)->where('is_active', true)->orderByDesc('effective_from')->first();
        $editing = $request->has('version') && $latest?->rule_type === $type && ! $latest->isUsed();

        return view('hris::payroll.rule-form', [
            'type' => $type,
            'values' => ($latest?->rule_type === $type ? $latest->parameters : []) + config("payroll.{$type}"),
            'effectiveFrom' => match (true) {
                $editing => $latest->effective_from->toDateString(),
                $latest === null => today()->startOfYear()->toDateString(),
                default => today()->startOfMonth()->toDateString(),
            },
            'source' => $latest?->source_reference ?? config("payroll.{$type}_source"),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $data = $request->validate(['effective_from' => ['required', 'date_format:Y-m-d'], 'source_reference' => ['nullable', 'string', 'max:255'], ...$this->rules($type)]);
        $version = PayrollRule::where('rule_type', $type)->whereDate('effective_from', $data['effective_from'])->first()
            ?? new PayrollRule(['rule_type' => $type, 'effective_from' => $data['effective_from'], 'is_active' => true]);
        if ($version->isUsed()) {
            return back()->withInput()->withErrors(['effective_from' => 'Gaji pada masa berlaku ini sudah disetujui. Pilih tanggal setelah periode terakhir yang disetujui.']);
        }
        $parameters = array_map(fn ($value) => is_numeric($value) ? $value + 0 : $value, array_diff_key($data, array_flip(['effective_from', 'source_reference'])));
        $version->fill([
            'code' => Str::upper($type).'-'.$data['effective_from'], 'parameters' => $parameters, 'source_reference' => $data['source_reference'] ?? null,
            'name' => PayrollRule::TYPES[$type].' mulai '.CarbonImmutable::parse($data['effective_from'])->translatedFormat('j F Y'),
        ])->save();

        return redirect()->route('hris.payroll-rules.index')->with('status', $version->name.' disimpan.');
    }

    /** @return array<string, list<mixed>> */
    private function rules(string $type): array
    {
        return $type === 'bpjs' ? [
            'health_employer' => self::PERCENT, 'health_employee' => self::PERCENT, 'health_cap' => self::RUPIAH,
            'health_floor' => ['nullable', 'integer', 'min:0', 'lte:health_cap'],
            'jht_employer' => self::PERCENT, 'jht_employee' => self::PERCENT,
            'jp_employer' => self::PERCENT, 'jp_employee' => self::PERCENT, 'jp_cap' => self::RUPIAH, 'jp_max_age' => ['required', 'integer', 'min:50', 'max:70'],
            'jkk_employer' => ['required', Rule::in(array_keys(config('payroll.jkk_groups')))], 'jkm_employer' => self::PERCENT,
            'scope' => ['required', Rule::in(array_keys(PayrollRule::SCOPES))],
        ] : [
            'ptkp_self' => self::RUPIAH, 'ptkp_married' => self::RUPIAH, 'ptkp_dependent' => self::RUPIAH,
            'job_expense_rate' => self::PERCENT, 'job_expense_cap' => self::RUPIAH,
            'scope' => ['required', Rule::in(array_keys(PayrollRule::SCOPES))], 'bearer' => ['required', Rule::in(array_keys(PayrollRule::TAX_BEARERS))],
        ];
    }
}
