<?php

namespace App\Http\Controllers\Asset;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** How assets move: from purchase to hand-over, transfer, repair, loss and depreciation. */
class AssetGuideController extends Controller
{
    public const PROCESSES = ['purchase', 'request', 'transfer', 'trouble', 'depreciation'];

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $staff = $user->can('asset.view');
        $available = $staff ? self::PROCESSES : ['request'];
        $active = in_array($request->query('p'), $available, true) ? $request->query('p') : $available[0];

        return view('asset::guide', [
            'active' => $active, 'available' => $available, 'staff' => $staff, 'manages' => $user->can('asset.manage'),
            'counts' => $staff ? [
                'pending' => DB::table('asset_requests')->where('status', 'pending')->count(),
                'waiting' => DB::table('asset_requests')->where('status', 'approved')->count(),
                'in_transit' => Asset::where('status', 'in_transit')->count(),
                'maintenance' => Asset::where('status', 'maintenance')->count(),
            ] : ['pending' => 0, 'waiting' => 0, 'in_transit' => 0, 'maintenance' => 0],
        ]);
    }
}
