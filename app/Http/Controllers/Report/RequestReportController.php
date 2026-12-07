<?php

namespace App\Http\Controllers\Report;

use App\Exports\TableExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\HrisEmployeeController;
use App\Services\EmployeeRequests;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Laporan > Cuti, Izin and Lembur: every request touching the month, whatever its status. */
class RequestReportController extends Controller
{
    use FiltersEmployees;

    public const TITLES = ['leave' => 'Cuti', 'permit' => 'Izin', 'overtime' => 'Lembur'];

    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    public function index(Request $request, string $type): View
    {
        $month = HrisEmployeeController::month($request);

        return view('report::requests', [
            'type' => $type, 'title' => self::TITLES[$type], 'month' => $month,
            'rows' => $this->rows($request, $type, $month, true),
            'stats' => $this->stats($request, $type, $month),
            'kinds' => match ($type) {
                'overtime' => collect(EmployeeRequests::OVERTIME_DAYS)->map(fn (array $day) => $day[0]),
                default => DB::table("{$type}_types")->orderBy('name')->pluck('name', 'id'),
            },
            ...$this->filterOptions(),
        ]);
    }

    /**
     * Every request of the type touching the month, by status; size is days for leave and permits, hours for overtime.
     *
     * @return array{total: int, approved: int, pending: int, rejected: int, size: float|int, people: int}
     */
    public function stats(Request $request, string $type, CarbonImmutable $month): array
    {
        $all = $this->rows($request, $type, $month, false);
        $approved = $all->where('status', 'approved');

        return [
            'total' => $all->count(), 'approved' => $approved->count(), 'pending' => $all->where('status', 'pending')->count(),
            'rejected' => $all->whereIn('status', ['rejected', 'cancelled'])->count(),
            'size' => $approved->sum('size'), 'people' => $approved->pluck('employee_id')->unique()->count(),
        ];
    }

    public function export(Request $request, string $type): BinaryFileResponse
    {
        $month = HrisEmployeeController::month($request);
        $rows = $this->rows($request, $type, $month, true)->map(fn (object $row) => [
            $row->employee_number, $row->full_name, $row->position_name ?? $row->job_title ?? '', $row->unit_name ?? '', $row->kind,
            $row->period, $row->size, $row->reason, self::STATUSES[$row->status] ?? $row->status, CarbonImmutable::parse($row->created_at)->format('d/m/Y H:i'),
        ])->all();

        return Excel::download(new TableExport(self::TITLES[$type].' '.$month->format('m-Y'), [
            'NIP', 'Nama', 'Jabatan', 'Unit', $type === 'overtime' ? 'Jenis hari' : 'Jenis', 'Tanggal', $type === 'overtime' ? 'Jam' : 'Hari', 'Alasan', 'Status', 'Diajukan',
        ], $rows), 'laporan-'.['leave' => 'cuti', 'permit' => 'izin', 'overtime' => 'lembur'][$type].'-'.$month->format('Y-m').'.xlsx');
    }

    /**
     * Requests in the month with a readable period and size (days for leave and permits, hours for overtime).
     *
     * @return Collection<int, object>
     */
    private function rows(Request $request, string $type, CarbonImmutable $month, bool $filtered): Collection
    {
        $table = EmployeeRequests::TABLES[$type];
        [$from, $until] = [$month->toDateString(), $month->endOfMonth()->toDateString()];

        $query = DB::table($table)->join('employees', 'employees.id', '=', "{$table}.employee_id")
            ->leftJoin('positions', 'positions.id', '=', 'employees.position_id')
            ->leftJoin('organizational_units', 'organizational_units.id', '=', 'employees.organizational_unit_id')
            ->select("{$table}.*", 'employees.employee_number', 'employees.full_name', 'employees.job_title', 'positions.name as position_name', 'organizational_units.name as unit_name')
            ->when($type !== 'overtime', fn (Builder $inner) => $inner->join("{$type}_types", "{$type}_types.id", '=', "{$table}.{$type}_type_id")->addSelect("{$type}_types.name as kind_name"))
            ->when($type === 'leave', fn (Builder $inner) => $inner->whereDate('leave_requests.start_date', '<=', $until)->whereDate('leave_requests.end_date', '>=', $from))
            ->when($type === 'permit', fn (Builder $inner) => $inner->whereDate('starts_at', '<=', $until)->whereDate(DB::raw('COALESCE(ends_at, starts_at)'), '>=', $from))
            ->when($type === 'overtime', fn (Builder $inner) => $inner->whereBetween('work_date', [$from, $until]));

        if ($filtered) {
            $this->filterEmployees($query, $request);
            $query->when(array_key_exists((string) $request->query('status'), self::STATUSES), fn (Builder $inner) => $inner->where("{$table}.status", $request->query('status')))
                ->when($request->filled('kind'), fn (Builder $inner) => $type === 'overtime'
                    ? $inner->where('day_type', (string) $request->query('kind'))
                    : $inner->where("{$table}.{$type}_type_id", $request->integer('kind')));
        }

        return $query->orderBy(match ($type) {
            'leave' => 'leave_requests.start_date', 'permit' => 'permit_requests.starts_at', default => 'overtime_records.work_date'
        })->orderBy('employees.full_name')->get()
            ->each(fn (object $row) => $this->describe($type, $row));
    }

    private function describe(string $type, object $row): void
    {
        $date = fn (string $value, string $format = 'j M Y') => CarbonImmutable::parse($value)->translatedFormat($format);
        $row->has_attachment = in_array($type, ['leave', 'permit'], true) && filled($row->attachment_path ?? null);
        match ($type) {
            'leave' => [$row->kind, $row->period, $row->size] = [
                $row->kind_name, $row->start_date === $row->end_date ? $date($row->start_date) : $date($row->start_date).' – '.$date($row->end_date), (float) $row->requested_days,
            ],
            'permit' => [$row->kind, $row->period, $row->size] = [
                $row->kind_name, $date($row->starts_at, 'j M Y H:i').($row->ends_at ? ' – '.$date($row->ends_at, CarbonImmutable::parse($row->ends_at)->isSameDay(CarbonImmutable::parse($row->starts_at)) ? 'H:i' : 'j M Y H:i') : ''),
                $row->ends_at ? max(1, (int) CarbonImmutable::parse($row->starts_at)->startOfDay()->diffInDays(CarbonImmutable::parse($row->ends_at)->startOfDay()) + 1) : 1,
            ],
            default => [$row->kind, $row->period, $row->size] = [EmployeeRequests::OVERTIME_DAYS[$row->day_type][0] ?? $row->day_type, $date($row->work_date), (float) $row->hours],
        };
    }
}
