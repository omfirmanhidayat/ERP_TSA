<?php

namespace App\Http\Controllers;

use App\Models\InventoryPurchaseOrder;
use App\Models\InventoryRequest;
use App\Services\InventoryAccess;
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

    public function guide(Request $request, InventoryWorkflowService $workflow, InventoryReportService $reports): View
    {
        $user = $request->user();
        $counts = [
            'pending' => InventoryAccess::can($user, 'inventory.requests.approve')
                ? $workflow->pendingFor($user)->count()
                : 0,
            'approved_mr' => InventoryRequest::where('type', 'mr')->where('status', 'approved')->count(),
            'low_stock' => $reports->reorderAlerts()->count(),
            'open_po' => InventoryPurchaseOrder::whereIn('status', ['draft', 'approved', 'partial'])->count(),
        ];

        return view('inventory::guide', compact('counts'));
    }
}
