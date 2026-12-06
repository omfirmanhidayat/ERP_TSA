<?php

namespace App\Services;

use App\Models\User;

/**
 * The Laporan module's permissions and the page each one opens first. Holding any of them opens the module
 * (Gate report.access); each menu group and route checks its own permission.
 */
class ReportPages
{
    /**
     * In menu order: organisation, attendance, requests, cash advance & payroll. The activity log lives in the superuser portal.
     *
     * @var list<string>
     */
    public const PERMISSIONS = ['report.organization.view', 'report.attendance.view', 'report.requests.view', 'report.payroll.view'];

    /** @var array<string, array{0: string, 1: array<string, string>}> */
    private const FIRST_PAGE = [
        'report.organization.view' => ['report.structure.employees', []],
        'report.attendance.view' => ['report.attendance', []],
        'report.requests.view' => ['report.requests', ['type' => 'leave']],
        'report.payroll.view' => ['report.cash-payroll', []],
    ];

    /** The first report page the user may open. */
    public static function firstFor(User $user): string
    {
        foreach (self::FIRST_PAGE as $permission => [$route, $parameters]) {
            if ($user->can($permission)) {
                return route($route, $parameters);
            }
        }
        abort(403);
    }
}
