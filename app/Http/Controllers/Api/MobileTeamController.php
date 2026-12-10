<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Services\AttendanceBoard;
use App\Services\AttendanceCorrections;
use App\Services\EmployeeRequestAccess;
use App\Services\EmployeeRequests;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Team attendance and decisions, for supervisors, HR and anyone named as an approver. */
class MobileTeamController extends Controller
{
    /** Statuses that need attention come first. */
    private const ORDER = ['absent', 'waiting', 'late', 'leave', 'permit', 'present', 'off', 'holiday'];

    /** Who is in, late, away or missing on one day. */
    public function index(Request $request, AttendanceBoard $board): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('hris.attendance.view') || $user->can('hris.team.view'), 403, 'Halaman ini untuk atasan dan HR.');
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::parse($request->query('date') ?: 'today')->startOfDay()->min(CarbonImmutable::today());
        $employees = Employee::visibleTo($user, 'hris.attendance.view')->employedDuring($date, $date)->orderBy('full_name')->get();
        $days = $board->build($employees, $date, $date);
        $rows = $employees->map(fn (Employee $employee) => ['employee' => $employee, 'day' => $days[$employee->id][$date->toDateString()]])
            ->filter(fn (array $row) => $row['day']->status !== null);

        return response()->json([
            'date' => $date->toDateString(), 'title' => $date->isToday() ? 'Hari ini, '.$date->translatedFormat('j F') : $date->translatedFormat('l, j F Y'), 'is_today' => $date->isToday(),
            'totals' => (object) $rows->countBy(fn (array $row) => $row['day']->status->value)->all(),
            'data' => $rows->sortBy(fn (array $row) => array_search($row['day']->status->value, self::ORDER, true))->values()->map(fn (array $row) => [
                'id' => $row['employee']->id, 'name' => $row['employee']->full_name, 'initials' => $row['employee']->initials(), 'job_title' => $row['employee']->job_title,
                'phone' => $row['employee']->phone, 'status' => $row['day']->status->value, 'status_label' => $row['day']->status->label(), 'note' => $row['day']->note,
                'check_in' => $row['day']->record?->check_in_at?->format('H:i'), 'check_out' => $row['day']->record?->check_out_at?->format('H:i'),
                'late_minutes' => (int) ($row['day']->record?->late_minutes ?? 0),
            ]),
        ]);
    }

    /** Requests and attendance corrections waiting for this user. */
    public function approvals(Request $request, EmployeeRequests $requests): JsonResponse
    {
        $user = $request->user();
        $corrections = $user->can('hris.attendance.manage') || $user->can('hris.team.view')
            ? AttendanceCorrection::reviewableBy($user)->where('status', 'pending')->with('employee')->oldest()->limit(50)->get() : collect();

        return response()->json([
            'data' => $requests->pendingFor($user)->map(fn (object $item) => [
                'id' => $item->id, 'request_type' => $item->type, 'request_id' => $item->request->id, 'label' => $item->label, 'detail' => $item->detail, 'reason' => $item->request->reason, 'pay' => $item->pay, 'layer' => $item->current_step, 'layers' => $item->layers, 'direct' => $item->direct, 'waiting_for' => $item->waiting_for,
                'employee' => $item->employee->full_name, 'initials' => $item->employee->initials(), 'job_title' => $item->employee->job_title,
                'has_attachment' => (bool) ($item->request->attachment_path ?? null), 'submitted_at' => CarbonImmutable::parse($item->request->created_at)->translatedFormat('j M Y'),
            ]),
            'corrections' => $corrections->map(fn (AttendanceCorrection $row) => MobileHrisController::correction($row) + [
                'employee' => $row->employee->full_name, 'initials' => $row->employee->initials(), 'job_title' => $row->employee->job_title,
            ]),
        ]);
    }

    public function decide(Request $request, int $id, EmployeeRequests $requests): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:approved,rejected'], 'comments' => ['nullable', 'required_if:action,rejected', 'string', 'max:2000'],
        ], ['comments.required_if' => 'Isi alasan penolakan.']);
        $status = $requests->decide($id, $request->user(), $data['action'], $data['comments'] ?? null);

        return response()->json(['status' => $status, 'message' => match ($status) {
            'approved' => 'Pengajuan disetujui.', 'rejected' => 'Pengajuan ditolak.', default => 'Disetujui dan diteruskan ke penyetuju berikutnya.',
        }]);
    }

    public function decideCorrection(Request $request, AttendanceCorrection $correction, AttendanceCorrections $corrections): JsonResponse
    {
        $decided = $corrections->decide($request, $correction, $request->user());

        return response()->json(['status' => $decided->status, 'message' => $decided->status === 'approved' ? 'Koreksi disetujui dan absensinya diperbarui.' : 'Koreksi ditolak.']);
    }

    /** Supporting document of a request waiting for this user, or of their own request. */
    public function attachment(Request $request, string $type, int $id, EmployeeRequests $requests, EmployeeRequestAccess $access): StreamedResponse
    {
        $row = DB::table(EmployeeRequests::TABLES[$type])->find($id);
        $mayOpen = $row && ($request->user()->employee?->id === $row->employee_id || $access->canViewEmployee($request->user(), $type, $row->employee_id)
            || $requests->pendingFor($request->user())->contains(fn (object $item) => $item->type === $type && $item->request->id === $id));
        abort_unless($mayOpen && $row->attachment_path && Storage::disk('local')->exists($row->attachment_path), 404, 'Lampiran tidak ditemukan.');

        return Storage::disk('local')->response($row->attachment_path);
    }
}
