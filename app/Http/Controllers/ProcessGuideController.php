<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\RecruitmentCandidate;
use App\Services\EmployeeRequests;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Who does what, in which order, for every HRIS process. */
class ProcessGuideController extends Controller
{
    public function __invoke(Request $request, EmployeeRequests $requests): View
    {
        $user = $request->user();
        $isHr = $user->can('hris.employee.manage');
        $isLead = $isHr || $user->can('hris.team.view');
        $open = $isHr ? PayrollPeriod::whereIn('status', ['draft', 'calculated', 'approved'])->orderBy('ends_on')->first() : null;

        $processes = array_filter([
            'onboarding' => $isHr, 'attendance' => true, 'requests' => true, 'payroll' => $user->can('hris.payroll.view'),
            'offboarding' => $isHr,
        ]);
        $active = array_key_exists((string) $request->query('p'), $processes) ? $request->query('p') : ($isHr ? 'onboarding' : 'attendance');

        return view('hris::process-guide', [
            'available' => array_keys($processes), 'active' => $active, 'isHr' => $isHr, 'isLead' => $isLead, 'openPeriod' => $open,
            'counts' => [
                'candidates' => $isHr ? RecruitmentCandidate::where('status', 'new')->count() : 0,
                'without_account' => $isHr ? Employee::where('employment_status', 'active')->whereNull('user_id')->count() : 0,
                'without_site' => $isHr ? Employee::withoutSite()->count() : 0,
                'without_shift' => $isHr ? Employee::withoutShift()->count() : 0,
                'corrections' => $isLead ? AttendanceCorrection::reviewableBy($user)->where('status', 'pending')->count() : 0,
                'approvals' => $requests->pendingFor($user)->count(),
            ],
        ]);
    }
}
