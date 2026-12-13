<?php

namespace App\Http\Controllers;

use App\Exports\TableExport;
use App\Models\Project;
use App\Models\User;
use App\Services\ImageCompressor;
use App\Services\ProjectFieldWork;
use App\Services\ProjectOrders;
use App\Services\ProjectSpreadsheet;
use App\Services\ProjectWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One work order, ticket, preventive visit, or dismantle order from the inbox to closing: dispatching, the
 * technician's evidence (readings, photos, material, devices pulled), QC, and the order's history. Technicians
 * reach their own orders through WO Saya.
 */
class ProjectOrderController extends Controller
{
    /** Columns an ISP or sales export may use, by meaning. */
    private const IMPORT_COLUMNS = [
        'external_ref' => ['no order', 'nomor order', 'order id', 'no tiket', 'nomor tiket', 'ticket id', 'no wo', 'nomor wo'],
        'title' => ['pekerjaan', 'keluhan', 'judul', 'deskripsi', 'paket'],
        'customer' => ['pelanggan', 'nama pelanggan', 'customer', 'nama'],
        'service_id' => ['id layanan', 'service id', 'no internet', 'nomor layanan', 'sid'],
        'location' => ['alamat', 'lokasi', 'address'],
        'rate' => ['jenis', 'jenis wo', 'jenis tiket', 'kode tarif'],
        'area' => ['area', 'kode area', 'cluster'],
        'scheduled_on' => ['jadwal', 'tanggal', 'tanggal order', 'tanggal jadwal'],
        'priority' => ['prioritas', 'priority'],
        'serial' => ['sn', 'sn ont', 'serial number', 'serial'],
    ];

    public function __construct(private readonly ProjectOrders $orders) {}

    public function mine(Request $request): View
    {
        $employee = $request->user()->employee;
        $status = $request->validate(['status' => ['nullable', Rule::in(['active', 'done'])]])['status'] ?? 'active';
        $teams = $employee ? DB::table('project_team_members')->where('employee_id', $employee->id)->pluck('project_team_id') : collect();
        $orders = DB::table('project_field_orders as o')->join('projects as p', 'p.id', '=', 'o.project_id')
            ->leftJoin('project_areas as a', 'a.id', '=', 'o.project_area_id')->leftJoin('project_rates as r', 'r.id', '=', 'o.project_rate_id')
            ->where(fn ($query) => $query->where('o.employee_id', $employee?->id ?? 0)->orWhereIn('o.project_team_id', $teams))
            ->when($status === 'active', fn ($query) => $query->whereIn('o.status', ['open', 'in_progress', 'pending', 'rejected', 'submitted']))
            ->when($status === 'done', fn ($query) => $query->whereIn('o.status', ['done', 'cancelled'])->where('o.updated_at', '>=', now()->subDays(30)))
            ->orderByRaw("CASE o.status WHEN 'rejected' THEN 0 WHEN 'in_progress' THEN 1 WHEN 'open' THEN 2 WHEN 'pending' THEN 3 ELSE 4 END")
            ->orderByRaw('o.due_at IS NULL')->orderBy('o.due_at')->orderBy('o.scheduled_on')->orderBy('o.id')
            ->limit(100)->get(['o.*', 'p.code as project_code', 'p.name as project_name', 'a.code as area_code', 'r.name as rate_name']);

        return view('project::my-orders', compact('orders', 'status', 'employee'));
    }

    public function show(Request $request, Project $project, int $order): View
    {
        $row = $this->order($project, $order);
        $this->authorizeView($request->user(), $project, $row);
        $rate = $row->project_rate_id ? DB::table('project_rates')->find($row->project_rate_id) : null;

        return view('project::order', [
            'project' => $project, 'order' => $row, 'rate' => $rate, 'workflow' => ProjectWorkflow::of($project),
            'history' => $this->orders->history($row->id),
            'photos' => DB::table('project_order_photos')->where('project_field_order_id', $row->id)->orderBy('id')->get(),
            'materials' => DB::table('project_order_materials')->where('project_field_order_id', $row->id)->orderBy('id')->get(),
            'devices' => DB::table('project_order_devices')->where('project_field_order_id', $row->id)->orderBy('id')->get(),
            'missing' => $this->orders->missingEvidence($row, $rate),
            'required' => ProjectOrders::requiredPhotos($rate, $row->type),
            'can' => $this->abilities($request->user(), $project, $row),
            'teamChoices' => DB::table('project_teams')->where('project_id', $project->id)->orderBy('name')->pluck('name', 'id')->all(),
            'employeeChoices' => $project->employees()->where('employment_status', 'active')->orderBy('full_name')->pluck('full_name', 'employees.id')->all(),
            'pointChoices' => DB::table('project_network_points')->where('project_id', $project->id)->whereIn('type', ['odp', 'odc'])->orderBy('code')
                ->get(['id', 'type', 'code'])->mapWithKeys(fn (object $point) => [$point->id => strtoupper($point->type).' '.$point->code])->all(),
            'itemChoices' => DB::table('inventory_items')->where('is_active', true)->orderBy('name')->limit(500)->pluck('name', 'id')->all(),
            'checklistItems' => $row->project_qc_template_id ? (json_decode((string) DB::table('project_qc_templates')->where('id', $row->project_qc_template_id)->value('items'), true) ?: []) : [],
        ]);
    }

    public function step(Request $request, Project $project, int $order, string $step): RedirectResponse
    {
        $row = $this->order($project, $order);
        $can = $this->abilities($request->user(), $project, $row);
        abort_unless($can[$step] ?? false, 403);

        $changes = [];
        $note = null;
        if ($step === 'dispatch' || $step === 'reschedule') {
            $data = $request->validate([
                'scheduled_on' => ['required', 'date_format:Y-m-d'],
                'project_team_id' => ['nullable', 'integer', Rule::exists('project_teams', 'id')->where('project_id', $project->id)],
                'employee_id' => ['nullable', 'integer', Rule::exists('project_employee', 'employee_id')->where('project_id', $project->id)],
            ], [], ['scheduled_on' => 'Jadwal', 'project_team_id' => 'Regu', 'employee_id' => 'Teknisi']);
            if ($step === 'dispatch' && empty($data['project_team_id']) && empty($data['employee_id'])) {
                throw ValidationException::withMessages(['employee_id' => 'Pilih regu atau teknisi yang mengerjakan.']);
            }
            $changes = ['scheduled_on' => $data['scheduled_on']] + array_filter([
                'project_team_id' => $data['project_team_id'] ?? null, 'employee_id' => $data['employee_id'] ?? null,
            ]);
        }
        if (in_array($step, ['pending', 'cancel', 'reject'], true)) {
            $note = $request->validate(['note' => ['required', 'string', 'max:500']], [], ['note' => 'Alasan'])['note'];
        }
        if (in_array($step, ['approve', 'reopen', 'start', 'validate'], true)) {
            $note = $request->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => 'Catatan'])['note'] ?? null;
        }
        if ($step === 'submit') {
            $rate = $row->project_rate_id ? DB::table('project_rates')->find($row->project_rate_id) : null;
            if ($missing = $this->orders->missingEvidence($row, $rate)) {
                throw ValidationException::withMessages(['order' => 'Evidence belum lengkap: '.implode(', ', $missing).'.']);
            }
            $note = $request->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => 'Catatan'])['note'] ?? null;
            $changes = $request->validate(['cause' => ['nullable', 'string', 'max:255']], [], ['cause' => 'Penyebab & tindakan']);
        }

        $status = $this->orders->step($row, $step, $request->user()->id, $changes, $note);

        return $this->back($request, $project, $row->id, $row->number.': '.mb_strtolower(ProjectOrders::STEP_LABELS[$step]).' tersimpan ('.ProjectFieldWork::ORDER_STATUSES[$status].').');
    }

    public function evidence(Request $request, Project $project, int $order, ImageCompressor $images): RedirectResponse
    {
        $row = $this->order($project, $order);
        abort_unless($this->abilities($request->user(), $project, $row)['evidence'], 403);
        $data = $request->validate([
            'network_point_id' => ['nullable', 'integer', Rule::exists('project_network_points', 'id')->where('project_id', $project->id)],
            'odp_port' => ['nullable', 'string', 'max:10'],
            'ont_serial' => ['nullable', 'string', 'max:60'],
            'old_serial' => ['nullable', 'string', 'max:60'],
            'attenuation' => ['nullable', 'numeric', 'between:-60,10'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'checklist' => ['nullable', 'array', 'max:60'],
            'checklist.*' => ['nullable', Rule::in(['pass', 'fail', 'na'])],
            'photo_kind' => ['nullable', 'required_with:photos', Rule::in(array_keys(ProjectOrders::PHOTO_KINDS))],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['image', 'max:12288'],
            'material_name' => ['nullable', 'array', 'max:20'],
            'material_name.*' => ['nullable', 'string', 'max:160'],
            'material_item' => ['nullable', 'array', 'max:20'],
            'material_item.*' => ['nullable', 'integer', Rule::exists('inventory_items', 'id')],
            'material_unit' => ['nullable', 'array', 'max:20'],
            'material_unit.*' => ['nullable', 'string', 'max:24'],
            'material_qty' => ['nullable', 'array', 'max:20'],
            'material_qty.*' => ['nullable', 'string', 'max:20'],
        ], [], ['attenuation' => 'Redaman', 'odp_port' => 'Port ODP', 'ont_serial' => 'SN ONT', 'old_serial' => 'SN lama', 'photo_kind' => 'Jenis foto', 'photos.*' => 'Foto']);

        $fields = array_intersect_key($data, array_flip(['network_point_id', 'odp_port', 'ont_serial', 'old_serial', 'attenuation', 'latitude', 'longitude']));
        if (isset($data['checklist'])) {
            $fields['checklist'] = json_encode($data['checklist']);
        }
        $materials = [];
        foreach ($data['material_qty'] ?? [] as $index => $quantity) {
            $itemId = $data['material_item'][$index] ?? null;
            $name = trim((string) ($data['material_name'][$index] ?? '')) ?: ($itemId ? (string) DB::table('inventory_items')->where('id', $itemId)->value('name') : '');
            if (($quantity === null || $quantity === '') && $name === '') {
                continue;
            }
            $milli = ProjectFieldWork::milli($quantity);
            if (! $milli || $name === '') {
                throw ValidationException::withMessages(['material_qty.'.$index => 'Isi nama material dan jumlah lebih dari 0.']);
            }
            $materials[] = ['project_field_order_id' => $row->id, 'inventory_item_id' => $itemId, 'name' => $name,
                'unit' => trim((string) ($data['material_unit'][$index] ?? '')) ?: 'pcs', 'quantity_milli' => $milli, 'created_at' => now()];
        }

        $paths = [];
        foreach ($request->file('photos', []) as $photo) {
            $paths[] = $images->store($photo, 'project-orders/'.$project->id.'/'.$row->id);
        }
        DB::transaction(function () use ($row, $fields, $materials, $paths, $data, $request) {
            if ($fields !== []) {
                DB::table('project_field_orders')->where('id', $row->id)->update($fields + ['updated_at' => now()]);
            }
            if ($materials !== []) {
                DB::table('project_order_materials')->insert($materials);
            }
            foreach ($paths as $path) {
                DB::table('project_order_photos')->insert(['project_field_order_id' => $row->id, 'kind' => $data['photo_kind'], 'path' => $path,
                    'uploaded_by' => $request->user()->id, 'created_at' => now()]);
            }
        });

        return $this->back($request, $project, $row->id, 'Evidence '.$row->number.' disimpan.');
    }

    public function photo(Request $request, Project $project, int $photo): StreamedResponse
    {
        $row = DB::table('project_order_photos as p')->join('project_field_orders as o', 'o.id', '=', 'p.project_field_order_id')
            ->where('o.project_id', $project->id)->where('p.id', $photo)->first(['p.path', 'o.id as order_id']);
        abort_unless($row && Storage::disk('local')->exists($row->path), 404);
        $this->authorizeView($request->user(), $project, $this->order($project, $row->order_id));

        return Storage::disk('local')->response($row->path);
    }

    public function destroyPhoto(Request $request, Project $project, int $photo): RedirectResponse
    {
        $row = DB::table('project_order_photos as p')->join('project_field_orders as o', 'o.id', '=', 'p.project_field_order_id')
            ->where('o.project_id', $project->id)->where('p.id', $photo)->first(['p.id', 'p.path', 'o.id as order_id']);
        abort_unless($row, 404);
        abort_unless($this->abilities($request->user(), $project, $this->order($project, $row->order_id))['evidence'], 403);
        DB::table('project_order_photos')->where('id', $row->id)->delete();
        Storage::disk('local')->delete($row->path);

        return $this->back($request, $project, $row->order_id, 'Foto dihapus.');
    }

    public function destroyMaterial(Request $request, Project $project, int $order, int $material): RedirectResponse
    {
        $row = $this->order($project, $order);
        abort_unless($this->abilities($request->user(), $project, $row)['evidence'], 403);
        abort_unless(DB::table('project_order_materials')->where('project_field_order_id', $row->id)->where('id', $material)->delete(), 404);

        return $this->back($request, $project, $row->id, 'Material dihapus dari '.$row->number.'.');
    }

    public function failedVisit(Request $request, Project $project, int $order, ImageCompressor $images): RedirectResponse
    {
        $row = $this->order($project, $order);
        abort_unless($this->abilities($request->user(), $project, $row)['evidence'], 403);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'photo' => ['required', 'image', 'max:12288'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [], ['reason' => 'Alasan', 'photo' => 'Foto bukti', 'latitude' => 'Koordinat', 'longitude' => 'Koordinat']);
        $path = $images->store($request->file('photo'), 'project-orders/'.$project->id.'/'.$row->id);
        DB::transaction(function () use ($row, $data, $path, $request) {
            $this->orders->record($row->id, 'failed_visit', null, $request->user()->id, $data['reason'],
                ['latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'photo_path' => $path]);
            if (in_array($row->status, ProjectOrders::STEPS['pending'][0], true)) {
                $this->orders->step($row, 'pending', $request->user()->id, [], 'Kunjungan gagal: '.$data['reason']);
            }
        });

        return $this->back($request, $project, $row->id, 'Kunjungan gagal dicatat dengan foto dan koordinat.');
    }

    public function eventPhoto(Request $request, Project $project, int $event): StreamedResponse
    {
        $row = DB::table('project_order_events as e')->join('project_field_orders as o', 'o.id', '=', 'e.project_field_order_id')
            ->where('o.project_id', $project->id)->where('e.id', $event)->first(['e.photo_path', 'o.id as order_id']);
        abort_unless($row && $row->photo_path && Storage::disk('local')->exists($row->photo_path), 404);
        $this->authorizeView($request->user(), $project, $this->order($project, $row->order_id));

        return Storage::disk('local')->response($row->photo_path);
    }

    public function storeDevice(Request $request, Project $project, int $order): RedirectResponse
    {
        $row = $this->order($project, $order);
        abort_unless($this->abilities($request->user(), $project, $row)['dispatch'] || $this->abilities($request->user(), $project, $row)['evidence'], 403);
        $data = $request->validate([
            'serial' => ['required', 'string', 'max:60', Rule::unique('project_order_devices')->where('project_field_order_id', $row->id)],
            'device' => ['required', 'string', 'max:60'],
        ], ['serial.unique' => 'SN ini sudah ada di order ini.'], ['serial' => 'SN', 'device' => 'Perangkat']);
        DB::table('project_order_devices')->insert($data + ['project_id' => $project->id, 'project_field_order_id' => $row->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return $this->back($request, $project, $row->id, 'SN '.$data['serial'].' ditambahkan ke daftar tarik.');
    }

    public function updateDevice(Request $request, Project $project, int $order, int $device): RedirectResponse
    {
        $row = $this->order($project, $order);
        abort_unless($this->abilities($request->user(), $project, $row)['evidence'] || $request->user()->can('project.materials.manage'), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ProjectOrders::DEVICE_STATUSES))],
            'condition' => ['nullable', 'string', 'max:120'],
            'warehouse_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [], ['status' => 'Status', 'condition' => 'Kondisi', 'warehouse_on' => 'Tanggal terima gudang']);
        abort_unless(DB::table('project_order_devices')->where('project_field_order_id', $row->id)->where('id', $device)
            ->update(array_merge(['condition' => null, 'warehouse_on' => null], $data, ['updated_at' => now()])), 404);

        return $this->back($request, $project, $row->id, 'Status perangkat disimpan.');
    }

    public function destroyDevice(Request $request, Project $project, int $order, int $device): RedirectResponse
    {
        $row = $this->order($project, $order);
        abort_unless($this->abilities($request->user(), $project, $row)['dispatch'], 403);
        abort_unless(DB::table('project_order_devices')->where('project_field_order_id', $row->id)->where('id', $device)->whereNull('project_device_handover_id')->delete(), 404);

        return $this->back($request, $project, $row->id, 'SN dihapus dari daftar tarik.');
    }

    public function template(Project $project): BinaryFileResponse
    {
        $workflow = ProjectWorkflow::of($project);
        $rate = DB::table('project_rates')->where('project_id', $project->id)->where('is_active', true)->value('code') ?? '';
        $heading = ['No Order', 'Pekerjaan', 'Pelanggan', 'ID Layanan', 'Alamat', 'Jenis', 'Area', 'Jadwal'];
        $sample = ['ORD-0001', $workflow === 'maintenance' ? 'Internet mati, LOS merah' : 'Pasang baru 50 Mbps', 'Bpk Andi', '1220030001', 'Jl. Melati No. 3', $rate, '', today()->toDateString()];
        if ($workflow === 'maintenance') {
            $heading[] = 'Prioritas';
            $sample[] = 'medium';
        }
        if ($workflow === 'dismantle') {
            $heading[] = 'SN ONT';
            $sample[] = 'ZTEG12345678';
        }

        return Excel::download(new TableExport('Inbox WO', $heading, [$sample]), 'template-inbox-'.$project->code.'.xlsx');
    }

    public function import(Request $request, Project $project, ProjectSpreadsheet $spreadsheet, ProjectFieldWork $field): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240']], [], ['file' => 'File']);
        $rows = $spreadsheet->rows($request->file('file'), self::IMPORT_COLUMNS, ['external_ref']);
        $workflow = ProjectWorkflow::of($project);
        $rates = DB::table('project_rates')->where('project_id', $project->id)->get(['id', 'code', 'name', 'kind', 'resolution_hours'])
            ->keyBy(fn (object $rate) => mb_strtolower($rate->code));
        $areas = DB::table('project_areas')->where('project_id', $project->id)->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtolower($code) => $id]);
        $existing = DB::table('project_field_orders')->where('project_id', $project->id)->whereNotNull('external_ref')->pluck('external_ref')
            ->map(fn (string $ref) => mb_strtolower($ref))->flip();
        $type = ProjectWorkflow::defaultOrderType($workflow);
        $added = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, $project, $rates, $areas, $existing, $type, $workflow, $field, $request, &$added, &$skipped) {
            foreach ($rows as $row) {
                $ref = $row['external_ref'];
                if ($ref === '' || $existing->has(mb_strtolower($ref))) {
                    $skipped++;

                    continue;
                }
                $rate = $rates->get(mb_strtolower($row['rate']));
                $scheduled = $this->date($row['scheduled_on']) ?? today()->toDateString();
                $values = [
                    'project_id' => $project->id, 'number' => $field->nextOrderNumber($project), 'external_ref' => mb_substr($ref, 0, 60), 'type' => $type,
                    'project_rate_id' => $rate?->id, 'scope' => $workflow === 'dismantle' ? 'customer' : null,
                    'title' => mb_substr($row['title'] ?: ($rate->name ?? ProjectWorkflow::orderNoun($workflow)), 0, 160),
                    'customer' => $row['customer'] !== '' ? mb_substr($row['customer'], 0, 120) : null, 'service_id' => $row['service_id'] !== '' ? mb_substr($row['service_id'], 0, 60) : null,
                    'location' => $row['location'] !== '' ? mb_substr($row['location'], 0, 255) : null, 'project_area_id' => $areas->get(mb_strtolower($row['area'])),
                    'scheduled_on' => $scheduled, 'status' => 'inbox', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                ];
                if (ProjectWorkflow::hasTickets($workflow)) {
                    $priority = array_key_exists(mb_strtolower($row['priority']), ProjectWorkflow::PRIORITIES) ? mb_strtolower($row['priority']) : 'medium';
                    $reported = now()->toImmutable();
                    $values += ['priority' => $priority, 'reported_at' => $reported, 'due_at' => $reported->addHours($rate->resolution_hours ?? ProjectWorkflow::PRIORITIES[$priority][1])];
                }
                $id = DB::table('project_field_orders')->insertGetId($values);
                if ($row['serial'] !== '') {
                    DB::table('project_order_devices')->insert(['project_id' => $project->id, 'project_field_order_id' => $id, 'serial' => mb_substr($row['serial'], 0, 60),
                        'device' => 'ONT', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                }
                $this->orders->record($id, 'imported', 'inbox', $request->user()->id, 'Impor '.$request->file('file')->getClientOriginalName());
                $existing->put(mb_strtolower($ref), true);
                $added++;
            }
        });

        return redirect()->route('project.show', [$project, 'tab' => 'field', 'section' => 'orders', 'status' => 'inbox'])
            ->with('status', $added.' order masuk ke inbox'.($skipped ? ', '.$skipped.' baris dilewati karena nomor order kosong atau sudah ada' : '').'.');
    }

    /** @return array<string, bool> */
    private function abilities(User $user, Project $project, object $order): array
    {
        $open = in_array($project->status, Project::OPEN, true);
        $dispatch = $open && $user->can('project.orders.dispatch');
        $qc = $open && $user->can('project.orders.qc');
        $assigned = $open && $user->can('project.orders.work') && $this->assigned($user, $order);
        $worker = $assigned || ($open && $user->can('project.field.manage'));

        return [
            'validate' => $dispatch, 'dispatch' => $dispatch, 'reschedule' => $dispatch, 'cancel' => $dispatch,
            'pending' => $dispatch || $worker, 'start' => $worker, 'submit' => $worker, 'evidence' => $worker && ! in_array($order->status, ['done', 'cancelled'], true),
            'approve' => $qc, 'reject' => $qc, 'reopen' => $qc && $order->type === 'maintenance',
        ];
    }

    private function assigned(User $user, object $order): bool
    {
        $employee = $user->employee?->id;
        if (! $employee) {
            return false;
        }

        return (int) $order->employee_id === $employee
            || ($order->project_team_id && DB::table('project_team_members')->where('project_team_id', $order->project_team_id)->where('employee_id', $employee)->exists());
    }

    private function authorizeView(User $user, Project $project, object $order): void
    {
        abort_unless($user->can('project.view') || ($user->can('project.orders.work') && $this->assigned($user, $order)), 403);
    }

    private function order(Project $project, int $order): object
    {
        $row = DB::table('project_field_orders')->where('project_id', $project->id)->where('id', $order)->first();
        abort_unless($row, 404);

        return $row;
    }

    private function date(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'j/n/Y', 'Y/m/d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function back(Request $request, Project $project, int $order, string $status): RedirectResponse
    {
        return redirect()->route('project.orders.show', [$project, $order] + ($request->boolean('mine') ? ['mine' => 1] : []))->with('status', $status);
    }
}
