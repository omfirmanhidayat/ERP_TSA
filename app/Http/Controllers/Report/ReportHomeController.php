<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Services\ReportPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Laporan opens on the first report the user's role may see. */
class ReportHomeController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect(ReportPages::firstFor($request->user()));
    }
}
