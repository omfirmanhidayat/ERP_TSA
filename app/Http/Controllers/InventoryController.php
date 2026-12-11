<?php

namespace App\Http\Controllers;

use App\Models\InventoryRequest;
use App\Services\InventoryReportService;
use App\Services\InventorySettingsService;
use App\Services\InventoryWorkflowService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request, InventoryReportService $reports, InventoryWorkflowService $workflow, InventorySettingsService $settings): View
    {
        return view('inventory::index', [
            'overview' => $reports->overview(),
            'pendingApprovals' => $workflow->pendingFor($request->user()),
            'recentRequests' => InventoryRequest::with(['project', 'employee', 'requester', 'items.item', 'approvals'])
                ->latest('id')
                ->limit(8)
                ->get(),
            'settings' => $settings->all(),
        ]);
    }

    public function guide(): View
    {
        return view('inventory::guide');
    }
}
