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
            'correctionDays' => app(AttendanceCorrections::class)->days(),
            'counts' => AttendanceCorrection::reviewableBy($user)->toBase()->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status'),
        ]);
    }

    /** How many days after the attendance date an employee may still ask for a correction (H+n). */
    public function saveSettings(Request $request, AttendanceCorrections $corrections): RedirectResponse
    {
        if (filled($request->input('correction_days_custom'))) {
            $request->merge(['correction_days' => $request->input('correction_days_custom')]);
        }
        $data = $request->validate(
            ['correction_days' => ['required', 'integer', 'min:1', 'max:'.AttendanceCorrections::MAX_DAYS]],
            ['correction_days.min' => 'Batas koreksi paling sedikit H+1.', 'correction_days.max' => 'Batas koreksi paling lama H+'.AttendanceCorrections::MAX_DAYS.'.'],
            ['correction_days' => 'batas koreksi'],
        );
        $corrections->saveDays((int) $data['correction_days']);

        return back()->with('status', 'Batas koreksi disimpan. '.$corrections->rule().' Lewat dari itu karyawan tidak bisa mengajukan koreksi, di web maupun aplikasi Android.');
    }

    public function decide(Request $request, AttendanceCorrection $correction, AttendanceCorrections $corrections): RedirectResponse
    {
        $decided = $corrections->decide($request, $correction, $request->user());

        return back()->with('status', $decided->status === 'approved'
            ? "Koreksi {$correction->employee->full_name} disetujui dan absensinya diperbarui."
            : "Koreksi {$correction->employee->full_name} ditolak.");
    }
}
