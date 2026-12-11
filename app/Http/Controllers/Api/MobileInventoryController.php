<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\InventoryRequest;
use App\Models\InventoryUomConversion;
use App\Models\InventoryWarehouse;
use App\Models\Project;
use App\Models\User;
use App\Services\InventoryAccess;
use App\Services\InventoryWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Mobile endpoints allowing field technicians & approvers to create and decide Material Requests from trivo Android. */
class MobileInventoryController extends Controller
{
    public function __construct(private InventoryWorkflowService $workflow) {}

    public function reference(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            InventoryAccess::can($user, 'inventory.requests.view') || InventoryAccess::can($user, 'inventory.requests.create'),
            403,
            'Anda tidak punya akses ke modul Inventory.'
        );

        $conversions = InventoryUomConversion::with(['fromUom', 'toUom'])
            ->where('is_active', true)
            ->get();

        $items = InventoryItem::with('baseUom')
            ->withSum('stocks as total_stock', 'quantity')
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(function (InventoryItem $item) use ($conversions): array {
                $base = $item->baseUom;
                $uoms = collect($base ? [['id' => $base->id, 'code' => $base->code, 'name' => $base->name]] : []);

                $matching = $conversions->filter(fn (InventoryUomConversion $c) => ($c->item_id === null || $c->item_id === $item->id)
                    && ($c->to_uom_id === $item->base_uom_id || $c->from_uom_id === $item->base_uom_id));

                foreach ($matching as $conv) {
                    $other = $conv->to_uom_id === $item->base_uom_id ? $conv->fromUom : $conv->toUom;
                    if ($other && ! $uoms->contains('id', $other->id)) {
                        $uoms->push(['id' => $other->id, 'code' => $other->code, 'name' => $other->name]);
                    }
                }

                return [
                    'id' => $item->id,
                    'code' => $item->code,
                    'name' => $item->name,
                    'stock' => round((float) ($item->total_stock ?? 0), 3),
                    'base_uom' => $base ? ['id' => $base->id, 'code' => $base->code, 'name' => $base->name] : null,
                    'uoms' => $uoms->values()->all(),
                ];
            })
            ->values();

        return response()->json([
            'data' => [
                'items' => $items,
                'warehouses' => InventoryWarehouse::where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'code', 'name']),
                'projects' => Project::whereIn('status', Project::OPEN)
                    ->orderBy('name')
                    ->get(['id', 'code', 'name']),
            ],
        ]);
    }

    public function requests(Request $request): JsonResponse
    {
        $user = $request->user();
        $canView = InventoryAccess::can($user, 'inventory.requests.view');
        $canApprove = InventoryAccess::can($user, 'inventory.requests.approve');
        abort_unless($canView || $canApprove || InventoryAccess::can($user, 'inventory.requests.create'), 403);

        $mine = InventoryRequest::with(['items.item.baseUom', 'items.uom', 'approvals.approver', 'warehouse', 'project', 'employee', 'requester'])
            ->where('type', 'mr')
            ->where(fn ($q) => $q->where('requested_by', $user->id)->when($user->employee, fn ($eq) => $eq->orWhere('employee_id', $user->employee->id)))
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (InventoryRequest $row) => $this->serialize($row, $user))
            ->values();

        $approvals = $canApprove
            ? $this->workflow->pendingFor($user)
                ->where('type', 'mr')
                ->map(fn (InventoryRequest $row) => $this->serialize($row, $user))
                ->values()
            : collect();

        return response()->json([
            'data' => [
                'mine' => $mine,
                'approvals' => $approvals,
                'can_create' => InventoryAccess::can($user, 'inventory.requests.create'),
                'can_approve' => $canApprove,
            ],
        ]);
    }

    public function storeRequest(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(InventoryAccess::can($user, 'inventory.requests.create'), 403, 'Anda tidak punya izin mengajukan permintaan barang.');

        $data = $request->validate([
            'needed_date' => ['nullable', 'date'],
            'warehouse_id' => ['nullable', 'exists:inventory_warehouses,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:inventory_items,id'],
            'items.*.uom_id' => ['nullable', 'exists:inventory_uoms,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);

        $created = $this->workflow->createRequest('mr', $data, $user, 'mobile');

        return response()->json([
            'message' => "Material Request {$created->document_number} berhasil diajukan.",
            'data' => $this->serialize($created, $user),
        ], 201);
    }

    public function decideRequest(Request $request, InventoryRequest $inventoryRequest): JsonResponse
    {
        $user = $request->user();
        abort_unless(InventoryAccess::can($user, 'inventory.requests.approve'), 403, 'Anda tidak punya izin menyetujui permintaan barang.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->workflow->decideApproval($inventoryRequest, $data['decision'], $user, $data['notes'] ?? null);

        return response()->json([
            'message' => "Keputusan untuk {$updated->document_number} berhasil disimpan.",
            'data' => $this->serialize($updated, $user),
        ]);
    }

    /** @return array<string, mixed> */
    private function serialize(InventoryRequest $row, User $user): array
    {
        $row->loadMissing(['items.item.baseUom', 'items.uom', 'approvals.approver', 'warehouse', 'project', 'employee', 'requester']);

        return [
            'id' => $row->id,
            'document_number' => $row->document_number,
            'request_date' => $row->request_date->toDateString(),
            'request_date_label' => $row->request_date->translatedFormat('j M Y'),
            'needed_date' => $row->needed_date?->toDateString(),
            'source' => $row->source,
            'status' => $row->status,
            'status_label' => InventoryRequest::STATUSES[$row->status] ?? $row->status,
            'current_level' => $row->current_level,
            'max_level' => $row->max_level,
            'warehouse' => $row->warehouse?->name,
            'project' => $row->project ? $row->project->code.' · '.$row->project->name : null,
            'requester' => $row->employee?->full_name ?? $row->requester?->name,
            'notes' => $row->notes,
            'can_approve' => $this->workflow->canDecide($row, $user),
            'items' => $row->items->map(fn ($line) => [
                'id' => $line->id,
                'code' => $line->item?->code,
                'name' => $line->item?->name,
                'quantity' => (float) $line->quantity,
                'fulfilled_quantity' => (float) $line->fulfilled_quantity,
                'uom' => $line->uom?->code ?? $line->item?->baseUom?->code,
            ])->values()->all(),
            'approvals' => $row->approvals->map(fn ($step) => [
                'level' => $step->level,
                'role_name' => $step->role_name,
                'status' => $step->status,
                'approver' => $step->approver?->name,
                'decided_at' => $step->decided_at?->timezone(config('app.timezone'))->translatedFormat('j M Y H.i'),
                'notes' => $step->notes,
            ])->values()->all(),
        ];
    }
}
