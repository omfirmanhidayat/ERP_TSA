<?php

namespace App\Services;

use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly closing of IKR, Maintenance, and Dismantle contracts: reconciling finished orders against the ISP,
 * SLA figures, the invoice each billing model produces, technician fees, and contract profitability.
 */
class ProjectClosing
{
    /** @var array<string, string> */
    public const RESULTS = ['valid' => 'Valid', 'reject' => 'Reject ISP', 'pending' => 'Pending', 'missing_isp' => 'Tidak ada di ISP', 'missing_ours' => 'Tidak ada di tracker'];

    /** @var array<string, string> */
    public const DOCUMENTS = ['invoice' => 'Invoice', 'tax' => 'Faktur pajak', 'recon' => 'BA rekonsiliasi', 'recap' => 'Rekap WO / tiket', 'sla' => 'Laporan SLA', 'bast' => 'BAST / BA pekerjaan', 'devices' => 'BA pengembalian perangkat'];

    /** @var array<string, string> */
    public const INVOICE_STATUSES = ['draft' => 'Draf', 'sent' => 'Terkirim', 'paid' => 'Lunas', 'cancelled' => 'Batal'];

    /** Columns an ISP status export may use. */
    public const ISP_COLUMNS = [
        'reference' => ['no order', 'nomor order', 'order id', 'no tiket', 'nomor tiket', 'ticket id', 'no wo', 'nomor wo', 'id layanan', 'service id', 'sid'],
        'status' => ['status', 'status isp', 'hasil', 'keterangan status'],
    ];

    /** Customer snapshot columns. */
    public const CUSTOMER_COLUMNS = [
        'service_id' => ['id layanan', 'service id', 'sid', 'no internet', 'nomor layanan'],
        'customer' => ['pelanggan', 'nama pelanggan', 'customer', 'nama'],
        'area' => ['area', 'wilayah', 'cluster', 'odp'],
        'package' => ['paket', 'package', 'layanan'],
    ];

    public static function ispResult(string $status): string
    {
        $status = mb_strtolower(trim($status));

        return match (true) {
            preg_match('/reject|tolak|batal|cancel|gagal/', $status) === 1 => 'reject',
            preg_match('/valid|ok|complete|selesai|done|close|approved|setuju|ps\b|aktif/', $status) === 1 => 'valid',
            default => 'pending',
        };
    }

    /** The last reconciliation period that ends on the contract's cut-off day, for a new reconciliation. */
    public static function suggestedPeriod(Project $project): array
    {
        $today = CarbonImmutable::today();
        $cutoff = $project->cutoff_day;
        if (! $cutoff) {
            $start = $today->subMonthNoOverflow()->startOfMonth();

            return [$start->toDateString(), $start->endOfMonth()->toDateString()];
        }
        $end = $today->day > $cutoff ? $today->setDay(min($cutoff, $today->daysInMonth)) : $today->subMonthNoOverflow()->setDay(min($cutoff, $today->subMonthNoOverflow()->daysInMonth));
        $start = $end->subMonthNoOverflow()->addDay();

        return [$start->toDateString(), $end->toDateString()];
    }

    /**
     * Orders that a new reconciliation should hold: finished in the period, plus earlier finished ones that no
     * agreed reconciliation has settled yet (carry-over).
     *
     * @return Collection<int, object>
     */
    public function candidates(Project $project, string $start, string $end): Collection
    {
        $settled = DB::table('project_recon_lines as l')->join('project_recons as r', 'r.id', '=', 'l.project_recon_id')
            ->where('r.project_id', $project->id)->where('r.status', 'agreed')->whereIn('l.result', ['valid', 'reject'])
            ->whereNotNull('l.project_field_order_id')->pluck('l.project_field_order_id');

        return DB::table('project_field_orders as o')->leftJoin('project_rates as r', 'r.id', '=', 'o.project_rate_id')
            ->where('o.project_id', $project->id)->where('o.status', 'done')->where('o.type', '!=', 'preventive')
            ->where(fn ($query) => $query->where('o.scope', '!=', 'network')->orWhereNull('o.scope'))
            ->where('o.completed_on', '<=', $end)
            ->where(fn ($query) => $query->where('o.completed_on', '>=', $start)->orWhereNotIn('o.id', $settled))
            ->whereNotIn('o.id', $settled)->orderBy('o.completed_on')->orderBy('o.id')
            ->get(['o.*', 'r.price', 'r.failed_price', 'r.penalty_amount', 'r.device_penalty', 'r.kind as rate_kind']);
    }

    /**
     * What one finished order earns and loses: the rate (or the failed rate for a dismantle with nothing
     * retrieved), a penalty when it missed its SLA, and a penalty per device lost or not pulled without proof
     * of a failed visit.
     *
     * @return array{amount: int, penalty: int, note: ?string}
     */
    public function price(object $order): array
    {
        $amount = (int) ($order->price ?? 0);
        $penalty = 0;
        $notes = [];
        if ($order->due_at && $order->completed_at && $order->completed_at > $order->due_at && $order->penalty_amount) {
            $penalty += (int) $order->penalty_amount;
            $notes[] = 'lewat SLA';
        }
        if ($order->type === 'dismantle') {
            $devices = DB::table('project_order_devices')->where('project_field_order_id', $order->id)->pluck('status');
            if ($devices->isNotEmpty() && ! $devices->contains('retrieved') && $order->failed_price !== null) {
                $amount = (int) $order->failed_price;
                $notes[] = 'tarif gagal ditarik';
            }
            $proof = DB::table('project_order_events')->where('project_field_order_id', $order->id)->where('action', 'failed_visit')->exists();
            $missing = $devices->filter(fn (string $status) => in_array($status, ['lost', 'failed', 'pending'], true))->count();
            if ($missing && $order->device_penalty && ! $proof) {
                $penalty += $missing * (int) $order->device_penalty;
                $notes[] = $missing.' perangkat tidak kembali';
            }
        }

        return ['amount' => $amount, 'penalty' => min($penalty, $amount), 'note' => $notes ? implode(', ', $notes) : null];
    }

    /**
     * Builds the lines of a reconciliation from the candidates and, when given, the ISP's status rows.
     *
     * @param  list<array{reference: string, status: string}>|null  $ispRows
     * @return list<array<string, mixed>>
     */
    public function lines(Project $project, string $start, string $end, ?array $ispRows): array
    {
        $orders = $this->candidates($project, $start, $end);
        $isp = collect($ispRows ?? [])->filter(fn (array $row) => $row['reference'] !== '')
            ->keyBy(fn (array $row) => mb_strtolower($row['reference']));
        $matched = [];
        $lines = [];
        foreach ($orders as $order) {
            $keys = array_filter([$order->external_ref, $order->service_id, $order->number], fn ($key) => $key !== null && $key !== '');
            $row = null;
            foreach ($keys as $key) {
                if ($isp->has(mb_strtolower($key))) {
                    $row = $isp->get(mb_strtolower($key));
                    $matched[mb_strtolower($key)] = true;
                    break;
                }
            }
            $result = $ispRows === null ? 'valid' : ($row ? self::ispResult($row['status']) : 'missing_isp');
            $price = $this->price($order);
            $lines[] = ['project_field_order_id' => $order->id, 'reference' => $order->external_ref ?? $order->service_id ?? $order->number,
                'isp_status' => $row ? mb_substr($row['status'], 0, 20) : null, 'result' => $result,
                'amount' => $price['amount'], 'penalty' => $price['penalty'], 'note' => $price['note']];
        }
        foreach ($isp as $key => $row) {
            if (! isset($matched[$key])) {
                $lines[] = ['project_field_order_id' => null, 'reference' => mb_substr($row['reference'], 0, 60), 'isp_status' => mb_substr($row['status'], 0, 20),
                    'result' => 'missing_ours', 'amount' => 0, 'penalty' => 0, 'note' => 'Ada di data ISP, tidak ada di tracker'];
            }
        }

        return $lines;
    }

    /**
     * SLA figures of the tickets reported in a period.
     *
     * @return array{tickets: int, closed: int, mttr_hours: ?float, response_percent: ?float, resolution_percent: ?float, repeat: int, penalty: int, late: int}
     */
    public function sla(Project $project, string $start, string $end): array
    {
        $tickets = DB::table('project_field_orders as o')->leftJoin('project_rates as r', 'r.id', '=', 'o.project_rate_id')
            ->where('o.project_id', $project->id)->where('o.type', 'maintenance')->whereNotNull('o.reported_at')
            ->whereBetween('o.reported_at', [$start.' 00:00:00', $end.' 23:59:59'])->where('o.status', '!=', 'cancelled')
            ->get(['o.id', 'o.service_id', 'o.reported_at', 'o.responded_at', 'o.completed_at', 'o.due_at', 'o.status', 'r.response_hours', 'r.penalty_amount']);
        $closed = $tickets->whereNotNull('completed_at');
        $hours = fn (?string $from, ?string $to) => $from && $to ? CarbonImmutable::parse($from)->diffInMinutes(CarbonImmutable::parse($to)) / 60 : null;
        $responded = $tickets->filter(fn (object $ticket) => $ticket->response_hours && $ticket->responded_at);
        $late = $closed->filter(fn (object $ticket) => $ticket->due_at && $ticket->completed_at > $ticket->due_at);
        $repeat = DB::table('project_field_orders')->where('project_id', $project->id)->where('type', 'maintenance')->whereNotNull('service_id')
            ->whereBetween('reported_at', [CarbonImmutable::parse($start)->subDays(30)->toDateString().' 00:00:00', $end.' 23:59:59'])
            ->groupBy('service_id')->havingRaw('COUNT(*) > 1')->pluck('service_id')->count();

        return [
            'tickets' => $tickets->count(), 'closed' => $closed->count(),
            'mttr_hours' => $closed->isEmpty() ? null : round($closed->avg(fn (object $ticket) => $hours($ticket->reported_at, $ticket->completed_at)), 1),
            'response_percent' => $responded->isEmpty() ? null : round(100 * $responded->filter(fn (object $ticket) => $hours($ticket->reported_at, $ticket->responded_at) <= $ticket->response_hours)->count() / $responded->count(), 1),
            'resolution_percent' => $closed->filter(fn (object $ticket) => $ticket->due_at)->isEmpty() ? null
                : round(100 * ($closed->filter(fn (object $ticket) => $ticket->due_at)->count() - $late->count()) / $closed->filter(fn (object $ticket) => $ticket->due_at)->count(), 1),
            'repeat' => $repeat, 'late' => $late->count(), 'penalty' => (int) $late->sum(fn (object $ticket) => (int) $ticket->penalty_amount),
        ];
    }

    /** Active customers of the snapshot whose month holds the period's end. */
    public function activeCustomers(Project $project, string $end): ?int
    {
        $month = CarbonImmutable::parse($end)->startOfMonth()->toDateString();
        $count = DB::table('project_customer_snapshots')->where('project_id', $project->id)->where('period', '<=', $month)->orderByDesc('period')->value('active_count');

        return $count === null ? null : (int) $count;
    }

    /**
     * The invoice a billing model produces for an agreed reconciliation.
     *
     * @return array{quantity: int, gross: int, penalty: int, net: int, lines: list<array{label: string, quantity: int, amount: int}>}
     */
    public function invoiceFor(Project $project, object $recon): array
    {
        $model = ProjectOrders::billingModel($project);
        if ($model === 'flat_active') {
            $count = (int) ($recon->active_count ?? 0);
            $gross = $count * (int) $project->flat_rate;
            $penalty = min($gross, $this->sla($project, $recon->period_start, $recon->period_end)['penalty']);

            return ['quantity' => $count, 'gross' => $gross, 'penalty' => $penalty, 'net' => $gross - $penalty,
                'lines' => [['label' => 'Pelanggan aktif × Rp'.number_format((int) $project->flat_rate, 0, ',', '.'), 'quantity' => $count, 'amount' => $gross]]];
        }
        $valid = DB::table('project_recon_lines as l')->leftJoin('project_field_orders as o', 'o.id', '=', 'l.project_field_order_id')
            ->leftJoin('project_rates as r', 'r.id', '=', 'o.project_rate_id')->where('l.project_recon_id', $recon->id)->where('l.result', 'valid')
            ->get(['l.amount', 'l.penalty', 'r.name as rate_name']);
        $gross = (int) $valid->sum('amount');
        $penalty = (int) $valid->sum('penalty');

        return ['quantity' => $valid->count(), 'gross' => $gross, 'penalty' => $penalty, 'net' => $gross - $penalty,
            'lines' => $valid->groupBy(fn (object $line) => $line->rate_name ?? 'Tanpa tarif')
                ->map(fn (Collection $rows, string $label) => ['label' => $label, 'quantity' => $rows->count(), 'amount' => (int) $rows->sum('amount')])->values()->all()];
    }

    public function nextNumber(Project $project, string $table, string $prefix): string
    {
        $count = DB::table($table)->where('project_id', $project->id)->count() + 1;
        do {
            $number = $prefix.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $count++;
        } while (DB::table($table)->where('project_id', $project->id)->where('number', $number)->exists());

        return $number;
    }

    /**
     * Valid and rejected work per technician in a period, from agreed reconciliations when there are any,
     * otherwise from orders closed in the period.
     *
     * @return Collection<int, object>
     */
    public function fees(Project $project, string $start, string $end): Collection
    {
        $recons = DB::table('project_recons')->where('project_id', $project->id)->where('status', 'agreed')
            ->where('period_end', '>=', $start)->where('period_end', '<=', $end)->pluck('id');
        if ($recons->isNotEmpty()) {
            $rows = DB::table('project_recon_lines as l')->join('project_field_orders as o', 'o.id', '=', 'l.project_field_order_id')
                ->whereIn('l.project_recon_id', $recons)->whereNotNull('o.employee_id')->whereIn('l.result', ['valid', 'reject'])
                ->groupBy('o.employee_id')->selectRaw("o.employee_id, SUM(CASE WHEN l.result = 'valid' THEN 1 ELSE 0 END) as valid, SUM(CASE WHEN l.result = 'reject' THEN 1 ELSE 0 END) as rejected_isp")
                ->get()->keyBy('employee_id');
        } else {
            $rows = DB::table('project_field_orders')->where('project_id', $project->id)->where('status', 'done')->whereNotNull('employee_id')
                ->whereBetween('completed_on', [$start, $end])->groupBy('employee_id')
                ->selectRaw('employee_id, COUNT(*) as valid, 0 as rejected_isp')->get()->keyBy('employee_id');
        }
        $qcRejects = DB::table('project_order_events as e')->join('project_field_orders as o', 'o.id', '=', 'e.project_field_order_id')
            ->where('o.project_id', $project->id)->where('e.action', 'rejected')->whereNotNull('o.employee_id')
            ->whereBetween('e.created_at', [$start.' 00:00:00', $end.' 23:59:59'])->groupBy('o.employee_id')
            ->selectRaw('o.employee_id, COUNT(*) as total')->pluck('total', 'employee_id');
        $ids = $rows->keys()->merge($qcRejects->keys())->unique();
        $names = DB::table('employees')->whereIn('id', $ids)->pluck('full_name', 'id');
        $deduction = $project->reject_deduction ?? 1;

        return $ids->map(function ($id) use ($rows, $qcRejects, $names, $deduction) {
            $valid = (int) ($rows[$id]->valid ?? 0);
            $rejects = (int) ($rows[$id]->rejected_isp ?? 0) + (int) ($qcRejects[$id] ?? 0);

            return (object) ['employee_id' => (int) $id, 'name' => $names[$id] ?? '—', 'valid' => $valid, 'rejects' => $rejects, 'net' => max(0, $valid - $rejects * $deduction)];
        })->sortByDesc('valid')->values();
    }

    /**
     * Revenue and cost of the contract per month, with cost per ticket and tickets per 1,000 customers.
     *
     * @return Collection<int, object>
     */
    public function profitability(Project $project, int $months = 6): Collection
    {
        $first = CarbonImmutable::today()->startOfMonth()->subMonths($months - 1);
        $month = fn (string $column) => DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$column})" : "DATE_FORMAT({$column}, '%Y-%m')";
        $revenue = DB::table('project_invoices')->where('project_id', $project->id)->where('status', '!=', 'cancelled')
            ->where('issued_on', '>=', $first)->groupByRaw($month('issued_on'))->selectRaw($month('issued_on').' as month, SUM(net) as total')->pluck('total', 'month');
        $material = DB::table('inventory_movements')->where('project_id', $project->id)->where('movement_date', '>=', $first)
            ->whereIn('transaction_type', ['issue', 'return_field'])->groupByRaw($month('movement_date'))
            ->selectRaw($month('movement_date')." as month, SUM(CASE WHEN transaction_type = 'issue' THEN total_cost ELSE -total_cost END) as total")->pluck('total', 'month');
        $funds = DB::table('project_fund_requests')->where('project_id', $project->id)->whereIn('status', ['approved', 'disbursed'])
            ->where('requested_on', '>=', $first)->groupByRaw($month('requested_on'))->selectRaw($month('requested_on').' as month, SUM(amount) as total')->pluck('total', 'month');
        $tickets = DB::table('project_field_orders')->where('project_id', $project->id)->where('status', 'done')->where('completed_on', '>=', $first)
            ->groupByRaw($month('completed_on'))->selectRaw($month('completed_on').' as month, COUNT(*) as total')->pluck('total', 'month');

        return collect(range(0, $months - 1))->map(function (int $offset) use ($first, $project, $revenue, $material, $funds, $tickets) {
            $start = $first->addMonths($offset);
            $key = $start->format('Y-m');
            $fees = $this->fees($project, $start->toDateString(), $start->endOfMonth()->toDateString());
            $feeCost = (int) $fees->sum(fn (object $row) => $this->feeFor($project, $row->net));
            $cost = $feeCost + (int) round((float) ($material[$key] ?? 0)) + (int) ($funds[$key] ?? 0);
            $done = (int) ($tickets[$key] ?? 0);
            $customers = $this->activeCustomers($project, $start->endOfMonth()->toDateString());

            return (object) [
                'month' => $start, 'revenue' => (int) ($revenue[$key] ?? 0), 'fees' => $feeCost, 'material' => (int) round((float) ($material[$key] ?? 0)),
                'operational' => (int) ($funds[$key] ?? 0), 'cost' => $cost, 'margin' => (int) ($revenue[$key] ?? 0) - $cost, 'orders' => $done,
                'cost_per_order' => $done ? (int) round($cost / $done) : null, 'customers' => $customers,
                'per_thousand' => $customers ? round(1000 * $done / $customers, 1) : null,
            ];
        });
    }

    /** Bonus a technician earns for a number of valid orders under the project's HRIS Bonus WO scheme. */
    public function feeFor(Project $project, int $count): int
    {
        static $rules = [];
        $rules[$project->id] ??= json_decode((string) DB::table('payroll_project_wo_schemes')->where('project_id', $project->id)->value('rules'), true) ?: null;
        if (! $rules[$project->id] || $count < 1) {
            return 0;
        }

        return (int) PayrollWorkOrderBonuses::calculateEmployee(array_merge(['bonus_mode' => 'tier', 'flat_fee' => null, 'use_tier_base' => false, 'tiers' => [], 'vendor_rate' => null],
            $rules[$project->id], ['wo_count' => $count]))['amount'];
    }

    public static function guard(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
