<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Leave, permit, cash advance, overtime and asset requests: submitting, deciding and looking them up. Web and mobile share it. */
class EmployeeRequests
{
    public const TYPES = ['leave' => 'Cuti', 'permit' => 'Izin', 'cash_advance' => 'Kasbon', 'overtime' => 'Lembur', 'asset' => 'Permintaan aset'];

    public const TABLES = ['leave' => 'leave_requests', 'permit' => 'permit_requests', 'cash_advance' => 'cash_advance_requests', 'overtime' => 'overtime_records', 'asset' => 'asset_requests'];

    /** Overtime day type => label and the most hours allowed (PP 35/2021). */
    public const OVERTIME_DAYS = [
        'weekday' => ['Hari kerja', 4],
        'rest_day_6_day' => ['Hari istirahat, 6 hari kerja', 11],
        'rest_day_5_day' => ['Hari istirahat atau libur, 5 hari kerja', 12],
        'public_holiday_6_day' => ['Libur nasional, 6 hari kerja', 11],
        'shortest_workday_public_holiday' => ['Libur nasional di hari kerja terpendek', 9],
    ];

    private const REASON = ['required', 'string', 'min:3', 'max:2000'];

    private const ATTACHMENT = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'];

    public function __construct(
        private readonly ApprovalFlow $flow,
        private readonly PaidPermits $permits,
        private readonly CashAdvancePolicy $advances,
        private readonly Notices $notices,
        private readonly ImageCompressor $images,
    ) {}

    /** Validate and store a request, and start its approval. Returns approved when the system decided at once, otherwise pending. */
    public function submit(Request $request, string $type, Employee $employee): string
    {
        abort_if($type === 'asset' && ! $request->user()->can('asset.mine.request'), 403);
        $data = match ($type) {
            'leave' => $this->leave($request, $employee),
            'permit' => $this->permit($request, $employee),
            'cash_advance' => $this->cashAdvance($request, $employee),
            'overtime' => $this->overtime($request, $employee),
            'asset' => $this->assetRequest($request),
        };
        $by = $request->user()->id;

        return DB::transaction(function () use ($request, $type, $employee, $data, $by): string {
            if (in_array($type, ['leave', 'permit'], true)) {
                $attachment = $request->file('attachment');
                $data['attachment_path'] = $attachment ? $this->images->store($attachment, "hris/{$type}/{$employee->employee_number}") : null;
            }
            if ($type !== 'overtime') {
                $data['submitted_by'] = $by;
            }
            $id = DB::table(self::TABLES[$type])->insertGetId($data + [
                'employee_id' => $employee->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
            [$size, $startsOn] = $this->size($type, (object) $data, $employee);
            $status = $this->flow->start($type, $id, $employee, $by, $size, $startsOn);
            if ($status === 'approved') {
                $this->finish($type, $id, $status);
                $this->notices->approvedAutomatically($type, $employee);
            } else {
                $this->notices->awaitingDecision((int) DB::table('approval_requests')->where('request_type', $type)->where('request_id', $id)->value('id'), $type, $employee);
            }

            return $status;
        });
    }

    /** Record one approver's decision. Returns the request status after it. */
    public function decide(int $approvalId, User $user, string $action, ?string $comments): string
    {
        return DB::transaction(function () use ($approvalId, $user, $action, $comments): string {
            $approval = DB::table('approval_requests')->where('id', $approvalId)->lockForUpdate()->first();
            abort_unless($approval && $approval->status === 'pending', 404, 'Pengajuan tidak tersedia atau sudah diproses.');
            abort_if($approval->request_type === 'asset' && ! $user->can('asset.requests.approve'), 403);
            $employee = Employee::withTrashed()->findOrFail(DB::table(self::TABLES[$approval->request_type])->where('id', $approval->request_id)->value('employee_id'));
            $status = $this->flow->decide($approval, $employee, $user, $action, $comments);
            if ($status !== 'pending') {
                $this->finish($approval->request_type, $approval->request_id, $status);
            } else {
                $this->notices->awaitingDecision($approval->id, $approval->request_type, $employee);
            }
            $this->notices->requestDecided($approval->request_type, $employee, $status, $user);

            return $status;
        });
    }

    /**
     * Move every request of one type that is still waiting onto the flow as it is set now.
     * Requests whose layers are all covered by approvals already given are finished.
     *
     * @return array{adjusted:int, approved:int}
     */
    public function realignPending(string $type, User $by): array
    {
        $result = ['adjusted' => 0, 'approved' => 0];
        $ids = DB::table('approval_requests')->where('request_type', $type)->where('status', 'pending')->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $type, $by, &$result): void {
                $approval = DB::table('approval_requests')->where('id', $id)->lockForUpdate()->first();
                $record = $approval ? DB::table(self::TABLES[$type])->find($approval->request_id) : null;
                if (! $record || $approval->status !== 'pending') {
                    return;
                }
                $employee = Employee::withTrashed()->with('manager.manager')->findOrFail($record->employee_id);
                $before = [(int) $approval->current_step, DB::table('approval_request_steps')->where('approval_request_id', $id)->orderBy('step_order')->pluck('actor')->all()];
                [$size, $startsOn] = $this->size($type, $record, $employee);
                $status = $this->flow->realign($approval, $employee, $size, $startsOn);
                $after = DB::table('approval_requests')->find($id);
                if ($status === 'approved') {
                    $this->finish($type, $record->id, 'approved');
                    $result['approved']++;
                    $last = DB::table('approval_actions')->where('approval_request_id', $id)->where('action', 'approved')->latest('id')->first();
                    $last && (int) $last->step_order === 0
                        ? $this->notices->approvedAutomatically($type, $employee)
                        : $this->notices->requestDecided($type, $employee, 'approved', User::find($last?->approver_id) ?? $by);

                    return;
                }
                if ($before !== [(int) $after->current_step, DB::table('approval_request_steps')->where('approval_request_id', $id)->orderBy('step_order')->pluck('actor')->all()]) {
                    $result['adjusted']++;
                    $this->notices->awaitingDecision($id, $type, $employee);
                }
            });
        }

        return $result;
    }

    /**
     * What the automatic limit looks at: working days, rupiah or hours, and the first day.
     *
     * @return array{0:float, 1:?CarbonImmutable}
     */
    public function size(string $type, object $row, Employee $employee): array
    {
        return match ($type) {
            'leave' => [(float) $row->requested_days, CarbonImmutable::parse($row->start_date)],
            'permit' => [(float) $this->permitDays($row, $employee), CarbonImmutable::parse($row->starts_at)->startOfDay()],
            'cash_advance' => [(float) $row->amount, null],
            'overtime' => [(float) $row->hours, null],
            'asset' => [(float) $row->quantity, null],
        };
    }

    /** Withdraw a request that nobody has finished deciding. */
    public function cancel(string $type, int $id, Employee $employee): void
    {
        DB::transaction(function () use ($type, $id, $employee) {
            $row = DB::table(self::TABLES[$type])->where('id', $id)->where('employee_id', $employee->id)->lockForUpdate()->first();
            abort_unless((bool) $row, 404, 'Pengajuan tidak ditemukan.');
            abort_unless($row->status === 'pending', 409, 'Pengajuan ini sudah diputuskan.');
            DB::table(self::TABLES[$type])->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('approval_requests')->where('request_type', $type)->where('request_id', $id)->update(['status' => 'cancelled', 'completed_at' => now(), 'updated_at' => now()]);
        });
    }

    /** Pay out an approved cash advance in equal monthly instalments, the remainder in the last one. */
    public function scheduleRepayments(int $advanceId): void
    {
        $advance = DB::table('cash_advance_requests')->find($advanceId);
        DB::table('cash_advance_requests')->where('id', $advanceId)->update(['disbursed_at' => $advance->disbursed_at ?? today()->toDateString(), 'updated_at' => now()]);
        $count = max(1, (int) $advance->repayment_installments);
        $each = floor($advance->amount / $count / 1000) * 1000 ?: floor($advance->amount / $count);
        for ($number = 1; $number <= $count; $number++) {
            DB::table('cash_advance_repayments')->insert([
                'cash_advance_request_id' => $advanceId, 'status' => 'planned',
                'amount' => $number === $count ? $advance->amount - $each * ($count - 1) : $each, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /**
     * Requests waiting for this user's decision, oldest first. A leader with the override permission
     * sees every request still waiting; direct marks the ones their decision closes for all layers left.
     *
     * @return Collection<int, object{id:int, type:string, label:string, detail:string, request:object, employee:Employee, approval:object, current_step:int, layers:int, pay:?string, direct:bool, waiting_for:?string}>
     */
    public function pendingFor(User $user): Collection
    {
        return DB::table('approval_requests')->where('status', 'pending')
            ->when(! $user->can('asset.requests.approve'), fn ($query) => $query->where('request_type', '<>', 'asset'))
            ->orderBy('created_at')->get()->map(function (object $approval) use ($user): ?object {
                $record = DB::table(self::TABLES[$approval->request_type])->find($approval->request_id);
                $employee = $record ? Employee::withTrashed()->with('manager.manager')->find($record->employee_id) : null;
                if (! $employee || ! $this->flow->canDecide($approval, $employee, $user)) {
                    return null;
                }
                [$layer, $layers] = $this->flow->progress($approval);

                return (object) [
                    'id' => $approval->id, 'type' => $approval->request_type, 'label' => self::TYPES[$approval->request_type],
                    'detail' => $this->detail($approval->request_type, $record), 'request' => $record, 'employee' => $employee, 'approval' => $approval,
                    'current_step' => $layer, 'layers' => $layers, 'pay' => $approval->request_type === 'permit' ? $this->pay($record, $employee) : null,
                    'direct' => $direct = $this->flow->decidesDirectly($approval, $employee, $user),
                    'waiting_for' => $direct ? (collect($this->flow->trail($approval, $employee))->firstWhere('state', 'waiting')['who'] ?? null) : null,
                ];
            })->filter()->values();
    }

    /**
     * The employee's own requests, newest first.
     *
     * @return Collection<int, array{type:string, id:int, label:string, title:string, detail:string, reason:string, status:string, submitted_at:string, pay:?string, facts:list<array{label:string, value:string}>, waiting_for:?string, note:?string, trail:list<array<string, ?string>>}>
     */
    public function history(Employee $employee, int $limit = 60): Collection
    {
        $names = ['leave' => DB::table('leave_types')->pluck('name', 'id'), 'permit' => DB::table('permit_types')->pluck('name', 'id'), 'asset' => DB::table('asset_items')->pluck('name', 'id')];

        return collect(self::TABLES)->flatMap(fn (string $table, string $type) => DB::table($table)->where('employee_id', $employee->id)
            ->orderByDesc('created_at')->limit($limit)->get()->map(fn (object $row) => [
                'type' => $type, 'id' => $row->id, 'label' => self::TYPES[$type],
                'title' => $type === 'asset' ? ($names['asset'][$row->asset_item_id] ?? self::TYPES[$type]) : ($names[$type][$row->{"{$type}_type_id"} ?? 0] ?? self::TYPES[$type]),
                'detail' => $this->detail($type, $row), 'reason' => (string) $row->reason, 'status' => $row->status,
                'submitted_at' => (string) $row->created_at, 'pay' => $type === 'permit' && in_array($row->status, ['pending', 'approved'], true) ? $this->pay($row, $employee) : null,
                'facts' => $this->facts($type, $row),
            ]))->sortByDesc('submitted_at')->take($limit)->values()
            ->map(fn (array $row) => $row + $this->progress($row['type'], $row['id'], $employee));
    }

    /**
     * Leave types with a yearly quota and what is left of them.
     *
     * @return Collection<int, array{id:int, name:string, quota:int, used:float, pending:float, left:float}>
     */
    public function leaveBalances(Employee $employee, int $year): Collection
    {
        return DB::table('leave_types')->where('is_active', true)->whereNotNull('annual_quota_days')->orderBy('name')->get()->map(function (object $type) use ($employee, $year): array {
            $days = DB::table('leave_requests')->where('employee_id', $employee->id)->where('leave_type_id', $type->id)->whereYear('start_date', $year)
                ->whereIn('status', ['approved', 'pending'])->groupBy('status')->selectRaw('status, SUM(requested_days) as days')->pluck('days', 'status');

            return ['id' => $type->id, 'name' => $type->name, 'quota' => (int) $type->annual_quota_days,
                'used' => (float) ($days['approved'] ?? 0), 'pending' => (float) ($days['pending'] ?? 0),
                'left' => $type->annual_quota_days - $days->sum()];
        })->values();
    }

    /** One readable line about what is asked for. */
    public function detail(string $type, object $row): string
    {
        $date = fn (string $value, string $format = 'j M Y') => CarbonImmutable::parse($value)->translatedFormat($format);

        return match ($type) {
            'leave' => ($row->start_date === $row->end_date ? $date($row->start_date) : $date($row->start_date, 'j M').' – '.$date($row->end_date)).', '.(float) $row->requested_days.' hari kerja',
            'permit' => $date($row->starts_at, 'j M Y, H:i').($row->ends_at ? ' – '.(substr($row->ends_at, 0, 10) === substr($row->starts_at, 0, 10) ? $date($row->ends_at, 'H:i') : $date($row->ends_at, 'j M Y, H:i')) : ''),
            'cash_advance' => self::rupiah($row->amount).((float) ($row->disbursed_amount ?? 0) > 0 ? ', diterima '.self::rupiah($row->disbursed_amount) : '').', '.((int) $row->repayment_installments === 1 ? 'dipotong sekali' : $row->repayment_installments.' kali angsuran'),
            'overtime' => $date($row->work_date).', '.str_replace('.', ',', (string) (float) $row->hours).' jam',
            'asset' => ($row->item_name ?: DB::table('asset_items')->where('id', $row->asset_item_id)->value('name')).', '.$row->quantity.' unit'.($row->needed_by ? ', perlu '.$date($row->needed_by, 'j M') : ''),
        };
    }

    /**
     * Scheduled working days between two dates, public holidays left out.
     */
    public function workingDays(Employee $employee, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $shift = $employee->shift ?? WorkShift::fallback();
        $holidays = Holiday::whereDate('holiday_date', '>=', $from->toDateString())->whereDate('holiday_date', '<=', $to->toDateString())->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->holiday_date->toDateString() => true]);
        $days = 0;
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $days += $shift?->worksOn($date) && ! $holidays->has($date->toDateString()) ? 1 : 0;
        }

        return $days;
    }

    /** @return array<string, mixed> */
    private function leave(Request $request, Employee $employee): array
    {
        $type = DB::table('leave_types')->where('is_active', true)->find($request->integer('leave_type_id'));
        $data = $request->validate([
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reason' => self::REASON, 'attachment' => [$type?->requires_attachment ? 'required' : 'nullable', ...array_slice(self::ATTACHMENT, 1)],
        ], ['attachment.required' => 'Lampiran wajib untuk jenis cuti ini.']);
        unset($data['attachment']);
        $from = CarbonImmutable::parse($data['start_date']);
        $to = CarbonImmutable::parse($data['end_date']);
        if ($from->diffInDays($to) > 120) {
            throw ValidationException::withMessages(['end_date' => 'Satu pengajuan cuti paling lama 120 hari.']);
        }
        $this->rejectOverlap('leave_requests', 'start_date', 'end_date', $employee, $data['start_date'], $data['end_date'], 'start_date', 'Sudah ada pengajuan cuti pada tanggal itu.');

        $days = $this->workingDays($employee, $from, $to);
        if ($days === 0) {
            throw ValidationException::withMessages(['start_date' => 'Tidak ada hari kerja pada tanggal itu.']);
        }
        $balance = $this->leaveBalances($employee, $from->year)->firstWhere('id', $type->id);
        if ($balance && $days > $balance['left']) {
            throw ValidationException::withMessages(['end_date' => "{$type->name} tersisa ".max(0, $balance['left'])." hari, sedangkan yang diajukan {$days} hari kerja."]);
        }

        return $data + ['requested_days' => $days];
    }

    /** @return array<string, mixed> */
    private function permit(Request $request, Employee $employee): array
    {
        $type = DB::table('permit_types')->where('is_active', true)->find($request->integer('permit_type_id'));
        $data = $request->validate([
            'permit_type_id' => ['required', 'integer', Rule::exists('permit_types', 'id')->where('is_active', true)],
            'starts_at' => ['required', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'reason' => self::REASON, 'attachment' => [$type?->requires_attachment ? 'required' : 'nullable', ...array_slice(self::ATTACHMENT, 1)],
        ], ['attachment.required' => 'Lampiran wajib untuk jenis izin ini.']);
        unset($data['attachment']);
        $data['starts_at'] = CarbonImmutable::parse($data['starts_at'])->toDateTimeString();
        $data['ends_at'] = isset($data['ends_at']) ? CarbonImmutable::parse($data['ends_at'])->toDateTimeString() : null;
        $this->rejectOverlap('permit_requests', 'starts_at', 'ends_at', $employee, $data['starts_at'], $data['ends_at'] ?? $data['starts_at'], 'starts_at', 'Sudah ada pengajuan izin pada waktu itu.');

        return $data;
    }

    /** @return array<string, mixed> */
    private function cashAdvance(Request $request, Employee $employee): array
    {
        $quote = $this->advances->quote($employee);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.$quote['minimum'], 'max:1000000000'],
            'repayment_installments' => ['nullable', 'integer', 'min:1', 'max:'.$quote['max_installments']],
            'reason' => self::REASON, 'terms_accepted' => ['accepted'],
            'signature' => ['required_without:signature_data', 'nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'signature_data' => ['required_without:signature', 'nullable', 'string', 'starts_with:data:image/png;base64,', 'max:800000'],
        ], [
            'amount.min' => 'Kasbon paling sedikit '.self::rupiah($quote['minimum']).'.',
            'repayment_installments.max' => $quote['allow_installments'] ? 'Angsuran paling banyak '.$quote['max_installments'].' kali.' : 'Kasbon dipotong sekaligus dari gaji bulan ini.',
            'terms_accepted.accepted' => 'Baca dan setujui syarat dan ketentuan kasbon.',
            'signature.required_without' => 'Tanda tangan wajib diisi.', 'signature_data.required_without' => 'Tanda tangan wajib diisi.',
        ]);
        if (DB::table('cash_advance_requests')->where('employee_id', $employee->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['amount' => 'Masih ada pengajuan kasbon yang menunggu keputusan.']);
        }
        if ($data['amount'] > $quote['available']) {
            throw ValidationException::withMessages(['amount' => $quote['available'] > 0
                ? 'Melebihi plafon kasbon. Yang bisa diajukan saat ini paling banyak '.self::rupiah($quote['available']).'.'
                : 'Belum ada plafon kasbon yang tersedia bulan ini.']);
        }
        [$fee, $net] = $this->advances->fee((float) $data['amount'], $quote['fee_percent']);
        $number = 'KSB-'.now()->format('ymd').'-'.Str::upper(Str::random(6));

        return [
            'request_number' => $number, 'amount' => $data['amount'], 'admin_fee_percent' => $quote['fee_percent'], 'admin_fee' => $fee, 'disbursed_amount' => $net,
            'repayment_installments' => $quote['allow_installments'] ? (int) ($data['repayment_installments'] ?? 1) : 1, 'repayment_method' => 'payroll_deduction',
            'limit_basis' => $quote['basis'], 'limit_amount' => $quote['available'], 'reason' => $data['reason'],
            'terms_snapshot' => $quote['terms'], 'terms_accepted_at' => now(), 'signature_path' => $this->storeSignature($request, $employee, $number),
        ];
    }

    /** Keep the drawn signature as a picture next to the employee's other documents. */
    private function storeSignature(Request $request, Employee $employee, string $number): string
    {
        $path = "hris/cash_advance/{$employee->employee_number}/{$number}-ttd";
        if ($file = $request->file('signature')) {
            return $this->images->put((string) file_get_contents($file->getRealPath()), $path, $file->extension(), keepTransparency: true);
        }
        $bytes = base64_decode(substr((string) $request->input('signature_data'), strlen('data:image/png;base64,')), true);
        if ($bytes === false || ! str_starts_with($bytes, "\x89PNG")) {
            throw ValidationException::withMessages(['signature_data' => 'Tanda tangan tidak terbaca. Ulangi tanda tangan.']);
        }

        return $this->images->put($bytes, $path, 'png', keepTransparency: true);
    }

    /** @return array<string, mixed> */
    private function assetRequest(Request $request): array
    {
        $data = $request->validate([
            'asset_item_id' => ['required', 'integer', Rule::exists('asset_items', 'id')->where('is_active', true)],
            'quantity' => ['required', 'integer', 'min:1', 'max:20'], 'needed_by' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'reason' => self::REASON,
        ], ['asset_item_id.required' => 'Pilih barang yang diminta.', 'needed_by.after_or_equal' => 'Tanggal dibutuhkan tidak boleh sebelum hari ini.']);

        return $data + ['request_number' => 'PMA-'.now()->format('ymd').'-'.Str::upper(Str::random(5))];
    }

    /**
     * Figures shown under a request in the app and on the print-out.
     *
     * @return list<array{label:string, value:string}>
     */
    public function facts(string $type, object $row): array
    {
        $facts = match ($type) {
            'cash_advance' => array_filter([
                'Nominal kasbon' => self::rupiah($row->amount),
                'Biaya admin'.((float) $row->admin_fee_percent > 0 ? ' '.str_replace('.', ',', (string) (float) $row->admin_fee_percent).'%' : '') => (float) $row->disbursed_amount > 0 ? self::rupiah($row->admin_fee) : null,
                'Diterima' => (float) $row->disbursed_amount > 0 ? self::rupiah($row->disbursed_amount) : null,
                'Potong gaji' => (int) $row->repayment_installments === 1 ? 'Sekaligus dari gaji berikutnya' : $row->repayment_installments.' kali angsuran',
            ]),
            'asset' => array_filter([
                'Jumlah' => $row->quantity.' unit',
                'Dibutuhkan' => $row->needed_by ? CarbonImmutable::parse($row->needed_by)->translatedFormat('j F Y') : null,
                'Diserahkan' => $row->fulfilled_at ? CarbonImmutable::parse($row->fulfilled_at)->translatedFormat('j F Y') : ($row->status === 'approved' ? 'Menunggu diserahkan gudang' : null),
            ]),
            default => [],
        };

        return array_map(fn (string $label, string $value) => ['label' => $label, 'value' => $value], array_keys($facts), array_values($facts));
    }

    public static function rupiah(float|int|string|null $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    /** @return array<string, mixed> */
    private function overtime(Request $request, Employee $employee): array
    {
        $data = $request->validate([
            'work_date' => ['required', 'date_format:Y-m-d'], 'hours' => ['required', 'numeric', 'min:0.5', 'max:12'],
            'day_type' => ['nullable', Rule::in(array_keys(self::OVERTIME_DAYS))], 'reason' => self::REASON,
        ]);
        $data['day_type'] ??= $this->overtimeDay($employee, CarbonImmutable::parse($data['work_date']));
        [$label, $limit] = self::OVERTIME_DAYS[$data['day_type']];
        if ($data['hours'] > $limit) {
            throw ValidationException::withMessages(['hours' => "Lembur paling lama {$limit} jam ({$label})."]);
        }
        $exists = DB::table('overtime_records')->where('employee_id', $employee->id)->whereDate('work_date', $data['work_date'])->whereIn('status', ['pending', 'approved'])->exists();
        if ($exists) {
            throw ValidationException::withMessages(['work_date' => 'Sudah ada pengajuan lembur pada tanggal itu.']);
        }

        return $data;
    }

    private function overtimeDay(Employee $employee, CarbonImmutable $date): string
    {
        $shift = $employee->shift ?? WorkShift::fallback();
        $holiday = Holiday::whereDate('holiday_date', $date->toDateString())->exists();

        return match (true) {
            ! $holiday && $shift?->worksOn($date) => 'weekday',
            count($shift?->work_days ?? []) <= 5 => 'rest_day_5_day',
            $holiday => 'public_holiday_6_day',
            default => 'rest_day_6_day',
        };
    }

    private function rejectOverlap(string $table, string $starts, string $ends, Employee $employee, string $from, string $to, string $field, string $message): void
    {
        $overlaps = DB::table($table)->where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])
            ->where($starts, '<=', $to)->whereRaw("COALESCE({$ends}, {$starts}) >= ?", [$from])->exists();
        if ($overlaps) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /** Write the final status on the request, and what follows from it. */
    public function finish(string $type, int $id, string $status): void
    {
        DB::table(self::TABLES[$type])->where('id', $id)->update(['status' => $status, 'updated_at' => now()]);
        if ($status === 'approved' && $type === 'cash_advance') {
            $this->scheduleRepayments($id);
        }
    }

    private function permitDays(object $permit, Employee $employee): int
    {
        return max(1, $this->workingDays($employee, CarbonImmutable::parse($permit->starts_at)->startOfDay(), CarbonImmutable::parse($permit->ends_at ?? $permit->starts_at)->startOfDay()));
    }

    /** Whether a permit is paid, in words. */
    public function pay(object $permit, Employee $employee): string
    {
        return $this->permits->outcome($employee, $permit, $this->permitDays($permit, $employee));
    }

    /**
     * How far a request has come.
     *
     * @return array{waiting_for:?string, note:?string, trail:list<array<string, ?string>>}
     */
    public function progress(string $type, int $id, Employee $employee): array
    {
        $approval = DB::table('approval_requests')->where('request_type', $type)->where('request_id', $id)->first();
        $trail = $approval ? $this->flow->trail($approval, $employee) : [];

        return [
            'waiting_for' => collect($trail)->firstWhere('state', 'waiting')['who'] ?? null,
            'note' => collect($trail)->pluck('note')->filter()->last(), 'trail' => $trail,
        ];
    }
}
