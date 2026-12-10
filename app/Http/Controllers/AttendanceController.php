<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Exports\TableExport;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Services\AttendanceBoard;
use App\Services\AttendanceRecorder;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    private const PER_PAGE = 50;

    /** How the monthly recap is cut: the calendar month, or the payroll cycle from the 21st of the month before to the 20th. */
    public const RECAP_PERIODS = ['month' => 'Tanggal 1–31', '21-20' => 'Tanggal 21–20'];

    public function __construct(private AttendanceBoard $board) {}

    public function index(Request $request): View
    {
        $this->authorizeBoard($request);
        $date = $this->date($request->query('date'));
        $key = $date->toDateString();
        $employees = $this->employees($request, $date, $date);
        $board = $this->board->build($employees, $date, $date);

        $rows = $employees->map(fn (Employee $employee) => (object) ['employee' => $employee, 'day' => $board[$employee->id][$key]])
            ->filter(fn (object $row) => $row->day->status !== null)->values();
        $now = CarbonImmutable::now();
        $user = $request->user();
        $missed = collect();
        if ($date->isToday() && $user->employee && ($user->can('hris.attendance.view') || $user->can('hris.team.view'))) {
            $team = $user->can('hris.attendance.view') ? array_flip($user->employee->teamIds()) : null;
            $missed = $rows->filter(fn (object $row) => ($team === null || isset($team[$row->employee->id])) && $row->day->missedCheckIn($now));
        }
        $totals = $this->board->totals($rows->pluck('day'));
        $status = AttendanceStatus::tryFrom((string) $request->query('status'));
        $visible = $status ? $rows->filter(fn (object $row) => $row->day->status === $status)->values() : $rows;
        $page = max(1, $request->integer('page', 1));

        return view('hris::attendance.index', [
            'date' => $date,
            'rows' => new LengthAwarePaginator($visible->forPage($page, self::PER_PAGE)->values(), $visible->count(), self::PER_PAGE, $page, [
                'path' => $request->url(), 'query' => $request->query(),
            ]),
            'totals' => $totals,
            'total' => $rows->count(),
            'status' => $status,
            'missedCheckIns' => $missed,
            'units' => OrganizationalUnit::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    /** Detail of one employee on one day; the list opens it in a side panel. */
    public function show(Request $request, Employee $employee, string $date): View
    {
        Gate::authorize('viewAttendance', $employee);
        $day = $this->board->day($employee, $this->date($date));

        return view($request->hasHeader('X-Panel') ? 'hris::attendance._detail' : 'hris::attendance.show', [
            'employee' => $employee->load('unit'),
            'day' => $day,
            'canEdit' => $this->canEdit($request, $employee),
        ]);
    }

    public function update(Request $request, Employee $employee, string $date, AttendanceRecorder $recorder): RedirectResponse
    {
        abort_unless($this->canEdit($request, $employee), 403, 'Absensi sendiri hanya bisa diubah lewat pengajuan koreksi.');
        $data = $request->validate([
            'check_in' => ['required', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i', 'after:check_in'],
            'notes' => ['required', 'string', 'max:500'],
        ], ['check_out.after' => 'Jam keluar harus setelah jam masuk.', 'notes.required' => 'Tulis alasan perubahan.']);

        $recorder->setTimes($employee, $this->date($date), $data['check_in'], $data['check_out'] ?? null, $request->user(), 'manual', $data['notes']);

        return back()->with('status', "Absensi {$employee->full_name} disimpan.");
    }

    public function recap(Request $request): View
    {
        $this->authorizeBoard($request);
        $period = $this->recapPeriod($request);
        $employees = $this->employees($request, $period['from'], $period['to']);
        $board = $this->board->build($employees, $period['from'], $period['to']);

        return view('hris::attendance.recap', [
            ...$period,
            'dates' => CarbonPeriodImmutable::create($period['from'], $period['to'])->toArray(),
            'periods' => self::RECAP_PERIODS,
            'employees' => $employees,
            'board' => $board,
            'totals' => array_map(fn (array $days) => $this->board->totals($days), $board),
            'units' => OrganizationalUnit::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $this->authorizeBoard($request);
        ['month' => $month, 'from' => $from, 'to' => $to, 'cycle' => $cycle] = $this->recapPeriod($request);
        $employees = $this->employees($request, $from, $to);
        $board = $this->board->build($employees, $from, $to);
        $rows = $employees->map(function (Employee $employee) use ($board) {
            $totals = $this->board->totals($board[$employee->id]);

            return [
                $employee->employee_number, $employee->full_name, $employee->join_date?->format('d/m/Y'), $employee->unit?->name,
                ...array_map(fn ($day) => $day->status?->code() ?? '', array_values($board[$employee->id])),
                $totals['present'] + $totals['late'], $totals['late'], $totals['late_minutes'], $totals['leave'], $totals['permit'], $totals['absent'],
                round($totals['worked_minutes'] / 60, 1),
            ];
        })->all();

        $days = array_map(fn (CarbonImmutable $date) => $cycle ? $date->format('j/n') : $date->day, CarbonPeriodImmutable::create($from, $to)->toArray());

        return Excel::download(new TableExport('Rekap '.$month->format('m-Y').($cycle ? ' 21-20' : ''), [
            'NIP', 'Nama', 'Tanggal bergabung', 'Unit', ...$days,
            'Hadir', 'Terlambat', 'Menit terlambat', 'Cuti', 'Izin', 'Tanpa keterangan', 'Jam kerja',
        ], $rows), 'rekap-absensi-'.$month->format('Y-m').($cycle ? '-21-20' : '').'.xlsx');
    }

    /**
     * The days of the monthly recap. A 21–20 period is named after the month it ends in, so "Desember" runs from
     * 21 November to 20 Desember, and from the 21st the running period is next month's.
     *
     * @return array{month: CarbonImmutable, from: CarbonImmutable, to: CarbonImmutable, cycle: bool, latest: CarbonImmutable}
     */
    private function recapPeriod(Request $request): array
    {
        $cycle = $request->query('period') === '21-20';
        $current = CarbonImmutable::today()->startOfMonth();
        $latest = $cycle && CarbonImmutable::today()->day >= 21 ? $current->addMonth() : $current;
        $value = (string) $request->query('month');
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $value) ? CarbonImmutable::parse($value.'-01')->min($latest) : $latest;

        return [
            'month' => $month,
            'from' => $cycle ? $month->subMonth()->setDay(21) : $month,
            'to' => $cycle ? $month->setDay(20) : $month->endOfMonth()->startOfDay(),
            'cycle' => $cycle,
            'latest' => $latest,
        ];
    }

    public function photo(AttendanceRecord $record, string $moment): StreamedResponse
    {
        Gate::authorize('viewAttendance', $record->employee);
        $path = $moment === 'in' ? $record->check_in_photo_path : $record->check_out_photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['Cache-Control' => 'private, max-age=3600']);
    }

    private function authorizeBoard(Request $request): void
    {
        abort_unless($request->user()->can('hris.attendance.view') || $request->user()->can('hris.team.view'), 403);
    }

    private function canEdit(Request $request, Employee $employee): bool
    {
        return $request->user()->can('hris.attendance.manage') && (int) $employee->user_id !== (int) $request->user()->id;
    }

    /** @return Collection<int, Employee> */
    private function employees(Request $request, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $search = trim((string) $request->query('q'));

        return Employee::visibleTo($request->user(), 'hris.attendance.view')->employedDuring($from, $to)->with('unit')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('full_name', 'like', "%{$search}%")->orWhere('employee_number', 'like', "%{$search}%")))
            ->when($request->integer('unit'), fn ($query, int $unit) => $query->where('organizational_unit_id', $unit))
            ->orderBy('full_name')->get();
    }

    /** A valid past date or today. */
    private function date(?string $value): CarbonImmutable
    {
        $today = CarbonImmutable::today();
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return $today;
        }

        return CarbonImmutable::parse($value)->min($today);
    }
}
