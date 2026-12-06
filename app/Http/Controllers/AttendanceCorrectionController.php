<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Services\AttendanceCorrections;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceCorrectionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('hris.attendance.manage') || $user->can('hris.team.view'), 403);
        $status = array_key_exists($request->query('status', 'pending'), AttendanceCorrection::STATUSES) ? $request->query('status', 'pending') : 'pending';

        $corrections = AttendanceCorrection::reviewableBy($user)->where('status', $status)->with(['employee.unit', 'reviewer'])
            ->when($status === 'pending', fn ($query) => $query->oldest(), fn ($query) => $query->latest('reviewed_at'))
            ->paginate(20)->withQueryString();
        $records = AttendanceRecord::whereIn('employee_id', $corrections->pluck('employee_id'))
            ->whereIn('work_date', $corrections->map(fn (AttendanceCorrection $correction) => $correction->work_date->toDateString()))->get()
            ->keyBy(fn (AttendanceRecord $record) => $record->employee_id.'|'.$record->work_date->toDateString());

        return view('hris::attendance.corrections', [
            'corrections' => $corrections,
            'records' => $records,
            'status' => $status,
            'counts' => AttendanceCorrection::reviewableBy($user)->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status'),
        ]);
    }

    public function decide(Request $request, AttendanceCorrection $correction, AttendanceCorrections $corrections): RedirectResponse
    {
        $decided = $corrections->decide($request, $correction, $request->user());

        return back()->with('status', $decided->status === 'approved'
            ? "Koreksi {$correction->employee->full_name} disetujui dan absensinya diperbarui."
            : "Koreksi {$correction->employee->full_name} ditolak.");
    }
}
