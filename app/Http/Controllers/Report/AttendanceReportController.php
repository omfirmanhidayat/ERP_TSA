<?php

namespace App\Http\Controllers\Report;

use App\Exports\TableExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\HrisEmployeeController;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\AttendanceBoard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Laporan > Kehadiran (monthly summary per employee) and Foto karyawan & absensi. */
class AttendanceReportController extends Controller
{
    use FiltersEmployees;

    public function __construct(private readonly AttendanceBoard $board) {}

    public function index(Request $request): View
    {
        $month = HrisEmployeeController::month($request);
        $rows = $this->rows($request, $month);

        return view('report::attendance', [
            'month' => $month,
            'rows' => $rows,
            'stats' => $this->stats($rows),
            ...$this->filterOptions(),
        ]);
    }

    /**
     * The month's totals for the Overview, with the employees who most need a look (absent or late most often).
     *
     * @return array{stats: array<string, int|float>, watch: SupportCollection<int, object>}
     */
    public function summary(Request $request, CarbonImmutable $month): array
    {
        $rows = $this->rows($request, $month);

        return [
            'stats' => $this->stats($rows),
            'watch' => $rows->filter(fn (object $row) => $row->totals['absent'] + $row->totals['late'] > 0)
                ->sortByDesc(fn (object $row) => [$row->totals['absent'], $row->totals['late']])->take(5)->values(),
        ];
    }

    /** @return array{checked_in: int, in_photos: int, out_photos: int, not_out: int} attendance photos of one day */
    public function dayStats(CarbonImmutable $date): array
    {
        $day = AttendanceRecord::whereDate('work_date', $date->toDateString());

        return [
            'checked_in' => (clone $day)->whereNotNull('check_in_at')->count(),
            'in_photos' => (clone $day)->whereNotNull('check_in_photo_path')->count(),
            'out_photos' => (clone $day)->whereNotNull('check_out_photo_path')->count(),
            'not_out' => (clone $day)->whereNotNull('check_in_at')->whereNull('check_out_at')->count(),
        ];
    }

    /**
     * @param  SupportCollection<int, object>  $rows
     * @return array{employees: int, rate: float|int, late: int, late_minutes: int, absent: int, excused: int}
     */
    private function stats(SupportCollection $rows): array
    {
        $sum = fn (string $key) => $rows->sum(fn (object $row) => $row->totals[$key]);

        return [
            'employees' => $rows->count(),
            'rate' => $rows->sum('due') > 0 ? round($rows->sum('attended') / $rows->sum('due') * 100, 1) : 0,
            'late' => $sum('late'), 'late_minutes' => $sum('late_minutes'), 'absent' => $sum('absent'),
            'excused' => $sum('leave') + $sum('permit'),
        ];
    }

    public function export(Request $request): BinaryFileResponse
    {
        $month = HrisEmployeeController::month($request);
        $data = $this->rows($request, $month)->map(fn (object $row) => [
            $row->employee->employee_number, $row->employee->full_name, $row->employee->position?->name ?? $row->employee->job_title ?? '', $row->employee->unit?->name ?? '',
            $row->due, $row->attended, $row->totals['late'], $row->totals['late_minutes'], $row->totals['leave'], $row->totals['permit'], $row->totals['absent'],
            round($row->totals['worked_minutes'] / 60, 1), $row->rate,
        ])->all();

        return Excel::download(new TableExport('Kehadiran '.$month->format('m-Y'), [
            'NIP', 'Nama', 'Jabatan', 'Unit', 'Hari kerja', 'Hadir', 'Terlambat', 'Menit terlambat', 'Cuti', 'Izin', 'Tanpa keterangan', 'Jam kerja', 'Kehadiran (%)',
        ], $data), 'laporan-kehadiran-'.$month->format('Y-m').'.xlsx');
    }

    /** One day's check-in and check-out photos, or the latest photo of every employee. */
    public function photos(Request $request): View
    {
        $view = $request->query('view') === 'employees' ? 'employees' : 'day';
        $date = $this->date($request->query('date'));

        $records = $view === 'day'
            ? $this->filterEmployees(AttendanceRecord::query()->select('attendance_records.*')->join('employees', 'employees.id', '=', 'attendance_records.employee_id'), $request)
                ->with(['employee.position', 'employee.unit', 'site'])->whereDate('work_date', $date->toDateString())
                ->where(fn (Builder $query) => $query->whereNotNull('check_in_photo_path')->orWhereNotNull('check_out_photo_path'))
                ->orderBy('check_in_at')->paginate(24)->withQueryString()
            : $this->filterEmployees(Employee::query()->where('employees.employment_status', 'active'), $request)->with(['position', 'unit'])
                ->addSelect(['latest_record_id' => AttendanceRecord::select('id')->whereColumn('employee_id', 'employees.id')->whereNotNull('check_in_photo_path')->latest('work_date')->limit(1)])
                ->orderBy('full_name')->paginate(24)->withQueryString();

        $latest = $view === 'employees' ? AttendanceRecord::whereIn('id', $records->pluck('latest_record_id')->filter())->get()->keyBy('id') : collect();

        return view('report::photos', [
            'view' => $view, 'date' => $date, 'records' => $records, 'latest' => $latest,
            'stats' => $this->dayStats($date),
            ...$this->filterOptions(),
        ]);
    }

    /**
     * Each employee's totals for the month, with working days so far and the share attended.
     *
     * @return SupportCollection<int, object>
     */
    private function rows(Request $request, CarbonImmutable $month): SupportCollection
    {
        $end = $month->endOfMonth()->startOfDay();
        /** @var Collection<int, Employee> $employees */
        $employees = $this->filterEmployees(Employee::query()->select('employees.*')->employedDuring($month, $end), $request)
            ->with(['unit', 'position'])->orderBy('full_name')->get();
        $board = $this->board->build($employees, $month, $end);

        return $employees->map(function (Employee $employee) use ($board) {
            $totals = $this->board->totals($board[$employee->id]);
            $attended = $totals['present'] + $totals['late'];
            $due = $attended + $totals['leave'] + $totals['permit'] + $totals['absent'];

            return (object) ['employee' => $employee, 'totals' => $totals, 'attended' => $attended, 'due' => $due, 'rate' => $due > 0 ? round($attended / $due * 100, 1) : null];
        })->values();
    }

    /** A valid past date or today. */
    private function date(mixed $value): CarbonImmutable
    {
        $today = CarbonImmutable::today();
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return $today;
        }

        return CarbonImmutable::parse($value)->min($today);
    }
}
