<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MyAttendanceController;
use App\Http\Controllers\PayrollController;
use App\Models\Asset;
use App\Models\AssetItem;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\InventoryScanReport;
use App\Models\PayrollItem;
use App\Models\PayrollItemLine;
use App\Models\User;
use App\Models\WorkSite;
use App\Services\ApprovalFlow;
use App\Services\AssetAccess;
use App\Services\AttendanceBoard;
use App\Services\AttendanceCorrections;
use App\Services\AttendanceDay;
use App\Services\AttendanceRecorder;
use App\Services\CashAdvancePolicy;
use App\Services\EmployeeRequests;
use App\Services\InventoryAccess;
use App\Services\InventoryWorkflowService;
use App\Services\MobileMenu;
use App\Services\PaidPermits;
use App\Services\PayslipAccess;
use App\Services\TeamOverview;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** What an employee does for themselves in the Android app. */
class MobileHrisController extends Controller
{
    private const PAYSLIP_KEY = 'payslip-key:';

    private const PAYSLIP_MINUTES = 10;

    public function __construct(private readonly EmployeeRequests $requests, private readonly AttendanceBoard $board) {}

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => self::profile($request->user())]);
    }

    /**
     * Profile, role and what this account may open in the app.
     *
     * @return array<string, mixed>
     */
    public static function profile(User $user): array
    {
        $employee = $user->employee?->load(['unit', 'manager', 'shift']);
        $reviews = $user->can('hris.attendance.manage') || $user->can('hris.team.view');

        return [
            'name' => $employee?->full_name ?? $user->name, 'username' => $user->username, 'role' => $user->primaryRoleName() ?? 'Karyawan',
            'has_employee' => (bool) $employee, 'sees_team' => $user->can('hris.attendance.view') || $user->can('hris.team.view'),
            'sees_everyone' => $user->can('hris.attendance.view'), 'reviews_corrections' => $reviews,
            'pending_approvals' => app(EmployeeRequests::class)->pendingFor($user)->count(), 'approves_directly' => $user->can(ApprovalFlow::OVERRIDE),
            'sees_assets' => $user->can('asset.overview'), 'manages_assets' => $user->canAny(array_keys(AssetAccess::TRANSACTION_WRITE)),
            'sees_asset_register' => $user->can('asset.view'), 'sees_asset_requests' => AssetAccess::seesRequests($user),
            'sees_own_assets' => AssetAccess::own($user), 'requests_own_assets' => $user->can('asset.mine.request'),
            'asset_requests_waiting' => AssetAccess::requestRows($user)->whereIn('status', ['pending', 'approved'])->count(),
            'sees_inventory_requests' => InventoryAccess::can($user, 'inventory.requests.view') || InventoryAccess::can($user, 'inventory.requests.create'),
            'creates_inventory_requests' => InventoryAccess::can($user, 'inventory.requests.create'),
            'approves_inventory_requests' => InventoryAccess::can($user, 'inventory.requests.approve'),
            'pending_inventory_approvals' => InventoryAccess::can($user, 'inventory.requests.approve') ? app(InventoryWorkflowService::class)->pendingFor($user)->where('type', 'mr')->count() : 0,
            'can_scan_barcode' => InventoryAccess::can($user, 'inventory.scanner.use'),
            'can_approve_scan' => InventoryAccess::can($user, 'inventory.scanner.approve'),
            'pending_scan_approvals' => InventoryAccess::can($user, 'inventory.scanner.approve') ? InventoryScanReport::where('status', InventoryScanReport::STATUS_PENDING)->count() : 0,
            'unread_notifications' => $user->unreadNotifications()->count(),
            'modules' => app(MobileMenu::class)->for($user),
            'pending_corrections' => $reviews ? AttendanceCorrection::reviewableBy($user)->where('status', 'pending')->count() : 0,
            'employee' => $employee ? [
                'number' => $employee->employee_number, 'job_title' => $employee->job_title, 'unit' => $employee->unit?->name, 'manager' => $employee->manager?->full_name,
                'type' => Employee::TYPES[$employee->employment_type] ?? null, 'joined' => $employee->join_date->translatedFormat('j F Y'),
                'contract_ends' => $employee->end_date?->translatedFormat('j F Y'), 'phone' => $employee->phone, 'email' => $employee->email,
                'preferred_name' => $employee->preferred_name, 'identity_number' => $employee->identity_number, 'address' => $employee->address, 'gender' => $employee->gender,
                'has_photo' => (bool) ($employee->photo_path && Storage::disk('local')->exists($employee->photo_path)),
                'photo_updated_at' => $employee->photo_path ? ($employee->updated_at?->timestamp ?? time()) : null,
                'shift' => $employee->shift ? $employee->shift->name.', '.$employee->shift->hours().', '.$employee->shift->dayRange() : null,
                'tax_status' => $employee->marital_tax_status, 'bank' => trim($employee->bank_name.' '.$employee->bank_account_number),
            ] : null,
        ];
    }

    /** Everything the first page shows: today, this month, the last week, and the team for those who have one. */
    public function home(Request $request, TeamOverview $overview): JsonResponse
    {
        $user = $request->user();
        $today = CarbonImmutable::today();

        return response()->json([
            'title' => $today->translatedFormat('l, j F Y'),
            'attendance' => $user->employee ? $this->today($user->employee) : null,
            'mine' => $user->employee ? $this->mine($user->employee, $today) : null,
            'team' => $user->can('hris.attendance.view') || $user->can('hris.team.view') ? $this->team($user, $overview) : null,
        ]);
    }

    public function attendanceToday(Request $request): JsonResponse
    {
        return response()->json($this->today($this->employee($request)));
    }

    /** @return array<string, mixed> */
    private function today(Employee $employee): array
    {
        $today = $this->board->day($employee, CarbonImmutable::today());

        return [
            'data' => $this->day($today), 'title' => $today->date->translatedFormat('l, j F Y'),
            'shift' => $today->shift ? ['name' => $today->shift->name, 'starts' => substr($today->shift->start_time, 0, 5), 'ends' => substr($today->shift->end_time, 0, 5)] : null,
            'check_in' => app(AttendanceRecorder::class)->checkInState($employee),
            'work_sites' => $employee->currentSites()->orderBy('name')->get()->map(fn (WorkSite $site) => [
                'id' => $site->id, 'name' => $site->name, 'latitude' => $site->latitude, 'longitude' => $site->longitude, 'radius' => $site->geofence_radius_meters,
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function mine(Employee $employee, CarbonImmutable $today): array
    {
        $from = $today->startOfMonth()->min($today->subDays(6));
        $days = $this->board->build(collect([$employee]), $from, $today)[$employee->id];
        $month = $this->board->totals(array_filter($days, fn (AttendanceDay $day) => $day->date->isSameMonth($today)));
        $annual = collect($this->requests->leaveBalances($employee, $today->year))->first();

        return [
            'month' => $today->translatedFormat('F'), 'present' => $month['present'] + $month['late'], 'late' => $month['late'], 'late_minutes' => $month['late_minutes'],
            'away' => $month['leave'] + $month['permit'], 'absent' => $month['absent'], 'worked_hours' => round($month['worked_minutes'] / 60, 1), 'leave' => $annual,
            'week' => array_values(array_map(fn (AttendanceDay $day) => [
                'label' => $day->date->translatedFormat('D'), 'hours' => round(($day->record?->workedMinutes() ?? 0) / 60, 1), 'status' => $day->status?->value,
            ], array_slice($days, -7))),
        ];
    }

    /** @return array<string, mixed> */
    private function team(User $user, TeamOverview $overview): array
    {
        $team = $overview->attendance($user, 7);

        return [
            'scheduled' => $team->scheduled, 'present' => $team->totals['present'], 'late' => $team->totals['late'],
            'away' => $team->totals['leave'] + $team->totals['permit'], 'waiting' => $team->totals['waiting'], 'absent' => $team->totals['absent'],
            'trend' => array_map(fn (object $point) => ['label' => $point->date->format('j/n')] + $point->counts, $team->trend),
        ];
    }

    public function checkIn(Request $request, AttendanceRecorder $recorder): JsonResponse
    {
        $data = $request->validate(['work_site_id' => ['required', 'integer', 'exists:work_sites,id'], ...AttendanceRecorder::POSITION_RULES]);
        $record = $recorder->checkIn($this->employee($request), $data, $request->file('photo'), 'android');

        return response()->json(['message' => 'Absen masuk tercatat pukul '.$record->check_in_at->format('H:i').'.', 'data' => $this->record($record)], 201);
    }

    public function checkOut(Request $request, AttendanceRecorder $recorder): JsonResponse
    {
        $record = $recorder->checkOut($this->employee($request), $request->validate(AttendanceRecorder::POSITION_RULES), $request->file('photo'));

        return response()->json(['message' => 'Absen pulang tercatat pukul '.$record->check_out_at->format('H:i').'.', 'data' => $this->record($record)]);
    }

    /** One 21st-to-20th payroll period of the employee's own days, newest first. */
    public function attendance(Request $request, AttendanceCorrections $corrections): JsonResponse
    {
        $employee = $this->employee($request);
        [$month, $from, $to, $latest, $periodLabel] = MyAttendanceController::period21To20($request);
        $days = $this->board->build(collect([$employee]), $from, $to)[$employee->id];
        $totals = $this->board->totals($days);
        $pending = AttendanceCorrection::where('employee_id', $employee->id)->where('status', 'pending')->get()->map(fn (AttendanceCorrection $row) => $row->work_date->toDateString())->all();
        $earliest = $corrections->earliest($employee);
        $today = CarbonImmutable::today();
        $shown = array_filter($days, fn (AttendanceDay $day) => $day->date->lte($today) && $day->status !== null);

        return response()->json([
            'month' => $month->format('Y-m'),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'title' => $periodLabel,
            'is_current' => $month->isSameMonth($latest),
            'correctable_from' => $earliest->toDateString(), 'correction_rule' => $corrections->rule(),
            'totals' => ['present' => $totals['present'] + $totals['late'], 'late' => $totals['late'], 'away' => $totals['leave'] + $totals['permit'], 'absent' => $totals['absent']],
            'data' => array_values(array_map(fn (AttendanceDay $day) => $this->day($day) + [
                'can_correct' => $day->date->betweenIncluded($earliest, $today) && ! in_array($day->date->toDateString(), $pending, true),
                'correction_pending' => in_array($day->date->toDateString(), $pending, true),
            ], array_reverse($shown))),
        ]);
    }

    public function corrections(Request $request, AttendanceCorrections $corrections): JsonResponse
    {
        $employee = $this->employee($request);
        $rows = AttendanceCorrection::where('employee_id', $employee->id)->with('reviewer')->latest()->limit(30)->get();

        return response()->json([
            'data' => $rows->map(fn (AttendanceCorrection $row) => self::correction($row) + ['note' => $row->review_note, 'reviewer' => $row->reviewer?->name]),
            'correctable_from' => $corrections->earliest($employee)->toDateString(),
            'correction_rule' => $corrections->rule(),
        ]);
    }

    public function submitCorrection(Request $request, AttendanceCorrections $corrections): JsonResponse
    {
        $corrections->submit($request, $this->employee($request));

        return response()->json(['message' => 'Koreksi dikirim ke atasan Anda.'], 201);
    }

    public function referenceLists(Request $request, PaidPermits $permits): JsonResponse
    {
        $types = fn (string $table) => DB::table($table)->where('is_active', true)->orderBy('id')->get()->map(fn (object $row) => [
            'id' => $row->id, 'name' => $row->name, 'requires_attachment' => (bool) $row->requires_attachment,
            'pay' => $table === 'permit_types' ? $permits->rule($row) : null,
        ]);

        return response()->json([
            'leave_types' => $types('leave_types'), 'permit_types' => $types('permit_types'),
            'leave_balances' => $this->requests->leaveBalances($this->employee($request), today()->year),
        ]);
    }

    /** The employee's own leave, permit, cash advance and overtime requests. */
    public function requests(Request $request): JsonResponse
    {
        $employee = $this->employee($request);

        return response()->json([
            'data' => $this->requests->history($employee)->filter(fn (array $row) => $row['type'] !== 'asset' || AssetAccess::own($request->user()))
                ->values()->map(fn (array $row) => ['submitted_at' => CarbonImmutable::parse($row['submitted_at'])->translatedFormat('j M Y')] + $row),
            'leave_balances' => $this->requests->leaveBalances($employee, today()->year),
            'cash_advance_left' => (float) DB::table('cash_advance_repayments')->join('cash_advance_requests', 'cash_advance_requests.id', '=', 'cash_advance_repayments.cash_advance_request_id')
                ->where('employee_id', $employee->id)->where('cash_advance_requests.status', 'approved')->where('cash_advance_repayments.status', 'planned')->sum('cash_advance_repayments.amount'),
        ]);
    }

    /** The cap, fee and terms the cash advance form shows. */
    public function cashAdvanceQuote(Request $request, CashAdvancePolicy $policy): JsonResponse
    {
        return response()->json($policy->quote($this->employee($request)));
    }

    /** Equipment the employee holds, and the items they may ask the warehouse for. */
    public function assets(Request $request): JsonResponse
    {
        abort_unless(AssetAccess::own($request->user()), 403);
        $employee = $this->employee($request);

        return response()->json([
            'data' => Asset::with('item')->where('assigned_employee_id', $employee->id)->where('status', 'assigned')->orderBy('assigned_at')->get()->map(fn (Asset $asset) => [
                'id' => $asset->id, 'tag' => $asset->asset_tag, 'name' => $asset->item->name, 'model' => trim($asset->item->brand.' '.$asset->item->model),
                'serial_number' => $asset->serial_number, 'condition' => Asset::CONDITIONS[$asset->condition] ?? $asset->condition,
                'since' => $asset->assigned_at?->translatedFormat('j M Y'),
            ]),
            'items' => $request->user()->can('asset.mine.request') ? AssetItem::with('category')->where('is_active', true)->where('is_requestable', true)->orderBy('name')->get()
                ->map(fn (AssetItem $item) => ['id' => $item->id, 'name' => $item->name, 'category' => $item->category->name, 'unit' => $item->unit]) : [],
        ]);
    }

    public function submitRequest(Request $request, string $type): JsonResponse
    {
        $status = $this->requests->submit($request, $type, $this->employee($request));
        $name = 'Pengajuan '.mb_strtolower(EmployeeRequests::TYPES[$type]);

        return response()->json(['status' => $status, 'message' => $status === 'approved' ? $name.' langsung disetujui.' : $name.' dikirim.'], 201);
    }

    public function cancelRequest(Request $request, string $type, int $id): JsonResponse
    {
        abort_if($type === 'asset' && ! $request->user()->can('asset.mine.request'), 403);
        $this->requests->cancel($type, $id, $this->employee($request));

        return response()->json(['message' => 'Pengajuan dibatalkan.']);
    }

    /**
     * Payslips open after the employee types their birth date. The answer is a key good for ten minutes, sent back
     * in the X-Payslip-Key header; five wrong dates in ten minutes lock the form for a while.
     */
    public function unlockPayslips(Request $request, PayslipAccess $access): JsonResponse
    {
        $employee = $this->employee($request);
        $date = $request->validate(['birth_date' => ['required', 'date_format:Y-m-d']], [], ['birth_date' => 'tanggal lahir'])['birth_date'];
        $access->verify($employee, $date);

        $key = Str::random(48);
        Cache::put(self::PAYSLIP_KEY.hash('sha256', $key), $access->subject($employee), now()->addMinutes(PayslipAccess::MINUTES));

        return response()->json(['key' => $key, 'expires_in' => PayslipAccess::MINUTES * 60]);
    }

    public function payslips(Request $request): JsonResponse
    {
        $this->ensurePayslipsUnlocked($request);

        return response()->json(['data' => PayrollController::paidItems($this->employee($request)->id)->map(fn (PayrollItem $item) => $this->payslipSummary($item))]);
    }

    public function payslip(Request $request, PayrollItem $item): JsonResponse
    {
        $this->ensurePayslipsUnlocked($request);
        abort_unless($item->employee_id === $this->employee($request)->id && $item->period->status === 'paid', 404, 'Slip gaji tidak ditemukan.');
        $snapshot = $item->calculation_snapshot;
        $tax = $snapshot['tax'];
        $rupiah = fn (float|int $value) => 'Rp '.number_format($value, 0, ',', '.');
        $lines = fn (string $type) => $item->lines->where('component_type', $type)->values()->map(fn (PayrollItemLine $line) => ['label' => $line->label, 'amount' => $line->amount]);

        return response()->json(['data' => $this->payslipSummary($item) + [
            'paid_days' => $snapshot['paid_days'], 'full_days' => $snapshot['full_days'], 'days' => $snapshot['days'],
            'name' => $item->employee->full_name, 'employee_number' => $item->employee->employee_number, 'job_title' => $snapshot['job_title'] ?? null,
            'unit' => $snapshot['unit'] ?? null, 'tax_status' => $snapshot['tax_status'], 'bank' => $snapshot['bank'] ?? null,
            'earnings' => $lines('earning'), 'deductions' => $lines('deduction'), 'employer' => $lines('employer'),
            'tax_note' => match ($tax['method']) {
                'ter' => 'PPh 21 memakai tarif TER '.$tax['category'].' '.str_replace('.', ',', (string) $tax['rate']).'% dari '.$rupiah($tax['gross']).'.',
                'yearly' => 'PPh 21 bulan ini adalah pajak setahun '.$rupiah($tax['tax']).' dikurangi yang sudah dipotong '.$rupiah($tax['withheld']).'.',
                default => 'PPh 21 memakai tarif Pasal 17 dari penghasilan kotor.',
            },
        ]]);
    }

    /** @return array<string, mixed> */
    public static function correction(AttendanceCorrection $row): array
    {
        return ['id' => $row->id, 'date' => $row->work_date->translatedFormat('l, j F Y'), 'check_in' => substr($row->check_in_time, 0, 5),
            'check_out' => $row->check_out_time ? substr($row->check_out_time, 0, 5) : null, 'reason' => $row->reason, 'status' => $row->status];
    }

    /** 423 until the birth date has been typed in the last ten minutes. */
    private function ensurePayslipsUnlocked(Request $request): void
    {
        $key = (string) $request->header('X-Payslip-Key');
        $unlocked = $key !== '' && Cache::get(self::PAYSLIP_KEY.hash('sha256', $key)) === app(PayslipAccess::class)->subject($this->employee($request));
        abort_unless($unlocked, 423, 'Slip gaji terkunci. Masukkan tanggal lahir Anda untuk membukanya.');
    }

    private function employee(Request $request): Employee
    {
        return $request->user()->employee ?? abort(403, 'Akun ini belum terhubung dengan data karyawan.');
    }

    /** @return array<string, mixed> */
    private function day(AttendanceDay $day): array
    {
        return [
            'date' => $day->date->toDateString(), 'label' => $day->date->translatedFormat('D, j M'), 'status' => $day->status?->value, 'status_label' => $day->status?->label(),
            'note' => $day->note, 'missing_check_out' => $day->missingCheckOut(),
        ] + $this->record($day->record);
    }

    /** @return array{check_in:?string, check_out:?string, late_minutes:int, site:?string} */
    private function record(?AttendanceRecord $record): array
    {
        return ['check_in' => $record?->check_in_at?->format('H:i'), 'check_out' => $record?->check_out_at?->format('H:i'),
            'late_minutes' => (int) ($record?->late_minutes ?? 0), 'site' => $record?->site?->name];
    }

    /** @return array<string, mixed> */
    private function payslipSummary(PayrollItem $item): array
    {
        return ['id' => $item->id, 'title' => $item->period->title(), 'paid_on' => $item->period->payment_date?->translatedFormat('j F Y'),
            'gross' => $item->gross_amount, 'deducted' => $item->employee_deductions, 'net' => $item->net_amount];
    }
}
