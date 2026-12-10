<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HrisEmployeeController;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Laporan > Overview: the headline figures of every report the user's role may see, for one month, each linking to
 * its full report. The figures come from the same code as those reports, so both always agree.
 */
class ReportHomeController extends Controller
{
    public function __invoke(
        Request $request,
        OrganizationReportController $organization,
        AttendanceReportController $attendance,
        RequestReportController $requests,
        CashPayrollReportController $payroll,
    ): View {
        $user = $request->user();
        $month = HrisEmployeeController::month($request);
        $today = CarbonImmutable::today();
        $photoDay = $month->isSameMonth($today) ? $today : $month->endOfMonth()->startOfDay()->min($today);
        $plain = Request::create('/', 'GET', ['month' => $month->format('Y-m')]);

        return view('report::overview', [
            'month' => $month,
            'photoDay' => $photoDay,
            'organization' => $user->can('report.organization.view') ? $organization->stats() : null,
            'attendance' => $user->can('report.attendance.view') ? $attendance->summary($plain, $month) + ['photos' => $attendance->dayStats($photoDay)] : null,
            'requests' => $user->can('report.requests.view')
                ? collect(RequestReportController::TITLES)->map(fn (string $title, string $type) => ['title' => $title] + $requests->stats($plain, $type, $month))->all()
                : null,
            'payroll' => $user->can('report.payroll.view') ? $payroll->summary($plain, $month) : null,
            'projects' => Project::available($user) ? Project::query()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status') : null,
        ]);
    }
}
