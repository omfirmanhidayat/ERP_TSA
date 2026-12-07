<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Services\AttendanceBoard;
use App\Services\AttendanceCorrections;
use App\Services\AttendanceRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Self-service attendance for anyone with an employee profile. */
class MyAttendanceController extends Controller
{
    public function index(Request $request, AttendanceBoard $board, AttendanceCorrections $corrections): View
    {
        $employee = $this->employee($request);
        $month = HrisEmployeeController::month($request);
        $days = $board->build(collect([$employee]), $month, $month->endOfMonth()->startOfDay())[$employee->id];

        return view('hris::attendance.me', [
            'employee' => $employee,
            'today' => $board->day($employee, CarbonImmutable::today()),
            'sites' => $employee->currentSites()->orderBy('name')->get(),
            'month' => $month,
            'days' => array_reverse(array_filter($days, fn ($day) => $day->date->lte(CarbonImmutable::today()))),
            'totals' => $board->totals($days),
            'corrections' => AttendanceCorrection::where('employee_id', $employee->id)->with('reviewer')->latest()->limit(6)->get(),
            'pendingDates' => AttendanceCorrection::where('employee_id', $employee->id)->where('status', 'pending')->get()
                ->map(fn (AttendanceCorrection $correction) => $correction->work_date->toDateString())->all(),
            'correctableFrom' => $corrections->earliest($employee),
            'correctionRule' => $corrections->rule(),
            'checkIn' => app(AttendanceRecorder::class)->checkInState($employee),
        ]);
    }

    public function checkIn(Request $request, AttendanceRecorder $recorder): RedirectResponse
    {
        $data = $request->validate(['work_site_id' => ['required', 'integer', 'exists:work_sites,id'], ...AttendanceRecorder::POSITION_RULES]);
        $record = $recorder->checkIn($this->employee($request), $data, $request->file('photo'), 'web');

        return redirect()->route('hris.me')->with('status', 'Absen masuk tercatat pukul '.$record->check_in_at->format('H:i').'.');
    }

    public function checkOut(Request $request, AttendanceRecorder $recorder): RedirectResponse
    {
        $data = $request->validate(AttendanceRecorder::POSITION_RULES);
        $record = $recorder->checkOut($this->employee($request), $data, $request->file('photo'));

        return redirect()->route('hris.me')->with('status', 'Absen pulang tercatat pukul '.$record->check_out_at->format('H:i').'.');
    }

    public function requestCorrection(Request $request, AttendanceCorrections $corrections): RedirectResponse
    {
        $corrections->submit($request, $this->employee($request));

        return back()->with('status', 'Koreksi dikirim. Anda akan melihat hasilnya di halaman ini.');
    }

    private function employee(Request $request): Employee
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Akun ini belum terhubung dengan data karyawan.');

        return $employee;
    }
}
