<?php

namespace App\Http\Controllers;

use App\Models\PayrollPeriod;
use App\Models\Project;
use App\Services\ModuleConnections;
use App\Services\PayrollProjectWorkOrders;
use App\Services\ProjectClosing;
use App\Services\ProjectFieldWork;
use App\Services\ProjectOrders;
use App\Services\ProjectSpreadsheet;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Monthly closing screens of a project: active customers, reconciliation with the ISP, invoices with their
 * documents and follow-ups, preventive maintenance plans, salvage, device handovers, and technician fees.
 */
class ProjectClosingController extends Controller
{
    public function __construct(private readonly ProjectClosing $closing) {}

    public function storeSnapshot(Request $request, Project $project, ProjectSpreadsheet $spreadsheet): RedirectResponse
    {
        $data = $request->validate([
            'period' => ['required', 'date_format:Y-m'],
            'active_count' => ['nullable', 'required_without:file', 'integer', 'min:0', 'max:10000000'],
            'file' => ['nullable', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['active_count.required_without' => 'Isi jumlah pelanggan aktif atau unggah file dari ISP.'], ['period' => 'Bulan', 'active_count' => 'Pelanggan aktif', 'file' => 'File']);
        $period = $data['period'].'-01';
        $rows = $request->hasFile('file') ? collect($spreadsheet->rows($request->file('file'), ProjectClosing::CUSTOMER_COLUMNS, ['service_id']))
            ->filter(fn (array $row) => $row['service_id'] !== '')->unique('service_id')->values() : null;

        DB::transaction(function () use ($project, $data, $period, $rows, $request) {
            $existing = DB::table('project_customer_snapshots')->where('project_id', $project->id)->where('period', $period)->first();
            $values = ['active_count' => $rows ? $rows->count() : (int) $data['active_count'], 'file_name' => $rows ? mb_substr($request->file('file')->getClientOriginalName(), 0, 255) : null,
                'notes' => $data['notes'] ?? null, 'imported_by' => $request->user()->id, 'updated_at' => now()];
            if ($existing) {
                DB::table('project_customer_snapshots')->where('id', $existing->id)->update($values);
                DB::table('project_customer_rows')->where('project_customer_snapshot_id', $existing->id)->delete();
                $id = $existing->id;
            } else {
                $id = DB::table('project_customer_snapshots')->insertGetId($values + ['project_id' => $project->id, 'period' => $period, 'created_at' => now()]);
            }
            foreach (($rows ?? collect())->chunk(500) as $chunk) {
                DB::table('project_customer_rows')->insert($chunk->map(fn (array $row) => ['project_customer_snapshot_id' => $id, 'service_id' => mb_substr($row['service_id'], 0, 60),
                    'customer' => $row['customer'] !== '' ? mb_substr($row['customer'], 0, 120) : null, 'area' => $row['area'] !== '' ? mb_substr($row['area'], 0, 120) : null,
                    'package' => $row['package'] !== '' ? mb_substr($row['package'], 0, 60) : null])->values()->all());
            }
        });

        return $this->back($project, 'customers', 'Snapshot pelanggan aktif '.CarbonImmutable::parse($period)->translatedFormat('F Y').' disimpan.');
    }

    public function destroySnapshot(Project $project, int $snapshot): RedirectResponse
    {
        abort_unless(DB::table('project_customer_snapshots')->where('project_id', $project->id)->where('id', $snapshot)->delete(), 404);

        return $this->back($project, 'customers', 'Snapshot dihapus.');
    }

    public function storeRecon(Request $request, Project $project, ProjectSpreadsheet $spreadsheet): RedirectResponse
    {
        $data = $request->validate([
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'file' => ['nullable', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['period_start' => 'Awal periode', 'period_end' => 'Cut-off', 'file' => 'Data status ISP']);
        $flat = ProjectOrders::billingModel($project) === 'flat_active';
        $isp = $request->hasFile('file') ? $spreadsheet->rows($request->file('file'), ProjectClosing::ISP_COLUMNS, ['reference', 'status']) : null;
        $lines = $flat ? [] : $this->closing->lines($project, $data['period_start'], $data['period_end'], $isp);
        ProjectClosing::guard($flat || $lines !== [], 'period_end', 'Tidak ada order selesai yang belum direkon sampai tanggal cut-off ini.');
        $sla = $this->closing->sla($project, $data['period_start'], $data['period_end']);

        $id = DB::transaction(function () use ($project, $data, $lines, $request, $flat, $sla) {
            $id = DB::table('project_recons')->insertGetId([
                'project_id' => $project->id, 'number' => $this->closing->nextNumber($project, 'project_recons', 'REKON'),
                'period_start' => $data['period_start'], 'period_end' => $data['period_end'], 'status' => 'draft',
                'isp_file_name' => $request->hasFile('file') ? mb_substr($request->file('file')->getClientOriginalName(), 0, 255) : null,
                'active_count' => $flat ? $this->closing->activeCustomers($project, $data['period_end']) : null,
                'sla_percent' => $sla['resolution_percent'], 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (array_chunk($lines, 500) as $chunk) {
                DB::table('project_recon_lines')->insert(array_map(fn (array $line) => $line + ['project_recon_id' => $id], $chunk));
            }

            return $id;
        });

        return redirect()->route('project.show', [$project, 'tab' => 'recon', 'recon' => $id])->with('status', 'Rekonsiliasi dibuat dengan '.count($lines).' baris.');
    }

    public function updateLine(Request $request, Project $project, int $recon, int $line): RedirectResponse
    {
        $row = $this->recon($project, $recon);
        ProjectClosing::guard($row->status === 'draft', 'recon', 'Rekonsiliasi yang sudah disepakati tidak bisa diubah.');
        $data = $request->validate(['result' => ['required', Rule::in(['valid', 'reject', 'pending'])], 'note' => ['nullable', 'string', 'max:255']]);
        abort_unless(DB::table('project_recon_lines')->where('project_recon_id', $row->id)->where('id', $line)->whereNotNull('project_field_order_id')->update($data), 404);

        return redirect()->route('project.show', [$project, 'tab' => 'recon', 'recon' => $row->id])->with('status', 'Hasil baris diperbarui.');
    }

    public function agreeRecon(Request $request, Project $project, int $recon): RedirectResponse
    {
        $row = $this->recon($project, $recon);
        ProjectClosing::guard($row->status === 'draft', 'recon', 'Rekonsiliasi ini sudah disepakati.');
        $data = $request->validate(['agreed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'client_signer' => ['required', 'string', 'max:120']],
            [], ['agreed_on' => 'Tanggal BA', 'client_signer' => 'Penanda tangan client']);
        DB::table('project_recons')->where('id', $row->id)->update($data + ['status' => 'agreed', 'updated_at' => now()]);
        $carried = DB::table('project_recon_lines')->where('project_recon_id', $row->id)->whereIn('result', ['pending', 'missing_isp'])->count();

        return redirect()->route('project.show', [$project, 'tab' => 'recon', 'recon' => $row->id])
            ->with('status', 'Rekonsiliasi disepakati.'.($carried ? ' '.$carried.' order pending ikut ke rekonsiliasi berikutnya.' : ''));
    }

    public function destroyRecon(Project $project, int $recon): RedirectResponse
    {
        $row = $this->recon($project, $recon);
        ProjectClosing::guard($row->status === 'draft' && ! DB::table('project_invoices')->where('project_recon_id', $row->id)->exists(), 'recon', 'Rekonsiliasi yang sudah disepakati atau ditagih tidak bisa dihapus.');
        DB::table('project_recons')->where('id', $row->id)->delete();

        return $this->back($project, 'recon', 'Rekonsiliasi dihapus.');
    }

    public function printRecon(Project $project, int $recon): View
    {
        $row = $this->recon($project, $recon);

        return view('project::ops.recon-print', [
            'project' => $project, 'recon' => $row, 'sla' => $this->closing->sla($project, $row->period_start, $row->period_end),
            'summary' => DB::table('project_recon_lines')->where('project_recon_id', $row->id)->groupBy('result')
                ->selectRaw('result, COUNT(*) as total, SUM(amount) as amount, SUM(penalty) as penalty')->get()->keyBy('result'),
            'devices' => $this->deviceSummary($project, $row),
            'invoice' => $row->status === 'agreed' ? $this->closing->invoiceFor($project, $row) : null,
        ]);
    }

    public function storeInvoice(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['required', 'string', 'regex:/^(recon|term):\d+$/'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'number' => ['nullable', 'string', 'max:60', Rule::unique('project_invoices')->where('project_id', $project->id)],
        ], ['source.regex' => 'Pilih rekonsiliasi atau termin yang ditagih.'], ['source' => 'Dasar tagihan', 'issued_on' => 'Tanggal invoice', 'number' => 'Nomor invoice']);
        [$kind, $id] = explode(':', $data['source']);
        $model = ProjectOrders::billingModel($project);
        if ($kind === 'recon') {
            $recon = $this->recon($project, (int) $id);
            ProjectClosing::guard($recon->status === 'agreed', 'source', 'Tagih rekonsiliasi yang sudah disepakati client.');
            ProjectClosing::guard(! DB::table('project_invoices')->where('project_recon_id', $recon->id)->where('status', '!=', 'cancelled')->exists(), 'source', 'Rekonsiliasi ini sudah ditagih.');
            $bill = $this->closing->invoiceFor($project, $recon);
            $values = ['project_recon_id' => $recon->id, 'period_start' => $recon->period_start, 'period_end' => $recon->period_end];
        } else {
            $term = DB::table('project_payment_terms')->where('project_id', $project->id)->where('id', (int) $id)->first();
            abort_unless($term, 404);
            ProjectClosing::guard(! DB::table('project_invoices')->where('project_payment_term_id', $term->id)->where('status', '!=', 'cancelled')->exists(), 'source', 'Termin ini sudah ditagih.');
            $gross = (int) round((int) $project->contract_value * (float) $term->percent / 100);
            $retention = (int) round($gross * (float) $term->retention_percent / 100);
            $bill = ['quantity' => 1, 'gross' => $gross, 'penalty' => $retention, 'net' => $gross - $retention, 'lines' => [['label' => $term->name, 'quantity' => 1, 'amount' => $gross]]];
            $values = ['project_payment_term_id' => $term->id];
            $model = 'per_term';
        }
        ProjectClosing::guard($bill['gross'] > 0, 'source', 'Nilai tagihan masih nol. Periksa tarif, pelanggan aktif, atau nilai kontrak.');
        $issued = CarbonImmutable::parse($data['issued_on']);
        $invoice = DB::table('project_invoices')->insertGetId($values + [
            'project_id' => $project->id, 'number' => $data['number'] ?? $this->closing->nextNumber($project, 'project_invoices', 'INV-'.$project->code),
            'billing_model' => $model, 'issued_on' => $issued->toDateString(), 'due_on' => $project->payment_days ? $issued->addDays($project->payment_days)->toDateString() : null,
            'quantity' => $bill['quantity'], 'gross' => $bill['gross'], 'penalty' => $bill['penalty'], 'net' => $bill['net'], 'lines' => json_encode($bill['lines']),
            'documents' => json_encode([]), 'status' => 'draft', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('project.show', [$project, 'tab' => 'billing', 'invoice' => $invoice])->with('status', 'Tagihan dibuat: Rp'.number_format($bill['net'], 0, ',', '.').'.');
    }

    public function updateInvoice(Request $request, Project $project, int $invoice): RedirectResponse
    {
        $row = DB::table('project_invoices')->where('project_id', $project->id)->where('id', $invoice)->first();
        abort_unless($row, 404);
        $data = $request->validate([
            'number' => ['required', 'string', 'max:60', Rule::unique('project_invoices')->where('project_id', $project->id)->ignore($row->id)],
            'tax_invoice_number' => ['nullable', 'string', 'max:40'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(array_keys(ProjectClosing::INVOICE_STATUSES))],
            'sent_on' => ['nullable', 'required_if:status,sent', 'date_format:Y-m-d', 'before_or_equal:today'],
            'paid_on' => ['nullable', 'required_if:status,paid', 'date_format:Y-m-d', 'before_or_equal:today'],
            'documents' => ['nullable', 'array'],
            'documents.*' => [Rule::in(array_keys(ProjectClosing::DOCUMENTS))],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['sent_on.required_if' => 'Isi tanggal kirim.', 'paid_on.required_if' => 'Isi tanggal lunas.'], ['number' => 'Nomor invoice', 'tax_invoice_number' => 'Nomor faktur pajak', 'due_on' => 'Jatuh tempo']);
        $data['documents'] = json_encode(array_values($data['documents'] ?? []));
        DB::table('project_invoices')->where('id', $row->id)->update(array_merge(['tax_invoice_number' => null, 'due_on' => null, 'sent_on' => null, 'paid_on' => null, 'notes' => null], $data, ['updated_at' => now()]));

        return redirect()->route('project.show', [$project, 'tab' => 'billing', 'invoice' => $row->id])->with('status', 'Tagihan '.$data['number'].' disimpan.');
    }

    public function storeFollowup(Request $request, Project $project, int $invoice): RedirectResponse
    {
        abort_unless(DB::table('project_invoices')->where('project_id', $project->id)->where('id', $invoice)->exists(), 404);
        $data = $request->validate(['followed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'note' => ['required', 'string', 'max:500'], 'next_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:followed_on']],
            [], ['followed_on' => 'Tanggal', 'note' => 'Hasil follow-up', 'next_on' => 'Follow-up berikutnya']);
        DB::table('project_invoice_followups')->insert($data + ['project_invoice_id' => $invoice, 'user_id' => $request->user()->id, 'created_at' => now()]);

        return redirect()->route('project.show', [$project, 'tab' => 'billing', 'invoice' => $invoice])->with('status', 'Follow-up dicatat.');
    }

    public function destroyInvoice(Project $project, int $invoice): RedirectResponse
    {
        $row = DB::table('project_invoices')->where('project_id', $project->id)->where('id', $invoice)->first();
        abort_unless($row, 404);
        ProjectClosing::guard($row->status === 'draft' && ! DB::table('accounting_documents')->where('project_invoice_id', $row->id)->exists(), 'invoice', 'Hanya tagihan draf yang belum dibuat di Accounting yang bisa dihapus. Ubah statusnya menjadi Batal.');
        DB::table('project_invoices')->where('id', $row->id)->delete();

        return $this->back($project, 'billing', 'Tagihan dihapus.');
    }

    public function printInvoice(Project $project, int $invoice): View
    {
        $row = DB::table('project_invoices')->where('project_id', $project->id)->where('id', $invoice)->first();
        abort_unless($row, 404);

        return view('project::ops.invoice-print', ['project' => $project->load('clientRecord'), 'invoice' => $row, 'lines' => json_decode((string) $row->lines, true) ?: []]);
    }

    public function storePlan(Request $request, Project $project, ProjectFieldWork $field, ProjectOrders $orders): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'points' => ['nullable', 'array', 'max:200'],
            'points.*' => ['integer', Rule::exists('project_network_points', 'id')->where('project_id', $project->id)],
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'project_qc_template_id' => ['nullable', 'integer', Rule::exists('project_qc_templates', 'id')->where('is_active', true)],
            'project_rate_id' => ['nullable', 'integer', Rule::exists('project_rates', 'id')->where('project_id', $project->id)],
            'project_team_id' => ['nullable', 'integer', Rule::exists('project_teams', 'id')->where('project_id', $project->id)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'every_days' => ['required', 'integer', 'between:1,365'],
            'repeats' => ['required', 'integer', 'between:1,24'],
        ], [], ['title' => 'Kegiatan', 'points' => 'ODP / ODC', 'starts_on' => 'Mulai', 'every_days' => 'Ulangi tiap', 'repeats' => 'Jumlah kunjungan']);
        $targets = collect($data['points'] ?? [])->map(fn ($point) => (int) $point);
        $points = DB::table('project_network_points')->whereIn('id', $targets)->get(['id', 'code', 'type', 'project_area_id'])->keyBy('id');
        $targets = $targets->isEmpty() ? collect([null]) : $targets;
        ProjectClosing::guard($targets->count() * $data['repeats'] <= 500, 'repeats', 'Paling banyak 500 kunjungan sekali buat.');
        $created = 0;
        DB::transaction(function () use ($project, $data, $targets, $points, $field, $orders, $request, &$created) {
            foreach ($targets as $pointId) {
                $point = $pointId ? $points->get($pointId) : null;
                for ($visit = 0; $visit < $data['repeats']; $visit++) {
                    $id = DB::table('project_field_orders')->insertGetId([
                        'project_id' => $project->id, 'number' => $field->nextOrderNumber($project), 'type' => 'preventive', 'project_rate_id' => $data['project_rate_id'] ?? null,
                        'title' => $data['title'].($point ? ' '.strtoupper($point->type).' '.$point->code : ''), 'network_point_id' => $point?->id,
                        'project_area_id' => $point->project_area_id ?? $data['project_area_id'] ?? null, 'project_qc_template_id' => $data['project_qc_template_id'] ?? null,
                        'project_team_id' => $data['project_team_id'] ?? null, 'scheduled_on' => CarbonImmutable::parse($data['starts_on'])->addDays($visit * $data['every_days'])->toDateString(),
                        'status' => 'open', 'validated_at' => now(), 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $orders->record($id, 'created', 'open', $request->user()->id, 'Jadwal preventive maintenance');
                    $created++;
                }
            }
        });

        return $this->back($project, 'pm', $created.' kunjungan preventive dijadwalkan.');
    }

    public function storeSalvage(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'unit' => ['required', 'string', 'max:24'],
            'quantity' => ['required', 'string', 'max:20'],
            'condition' => ['required', Rule::in(array_keys(ProjectOrders::SALVAGE_CONDITIONS))],
            'destination' => ['required', Rule::in(array_keys(ProjectOrders::SALVAGE_DESTINATIONS))],
            'recovered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'project_field_order_id' => ['nullable', 'integer', Rule::exists('project_field_orders', 'id')->where('project_id', $project->id)],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [], ['name' => 'Material', 'unit' => 'Satuan', 'quantity' => 'Jumlah', 'condition' => 'Kondisi', 'destination' => 'Tujuan', 'recovered_on' => 'Tanggal']);
        $quantity = ProjectFieldWork::milli($data['quantity']);
        ProjectClosing::guard((bool) $quantity, 'quantity', 'Isi jumlah lebih dari 0, maksimal tiga desimal.');
        unset($data['quantity']);
        DB::table('project_salvages')->insert($data + ['project_id' => $project->id, 'quantity_milli' => $quantity, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return $this->back($project, 'inventory', 'Material salvage dicatat.'.($data['destination'] === 'stock' ? ' Catat juga penerimaannya di Inventory sebagai Retur dari Lapangan.' : ''));
    }

    public function destroySalvage(Project $project, int $salvage): RedirectResponse
    {
        abort_unless(DB::table('project_salvages')->where('project_id', $project->id)->where('id', $salvage)->delete(), 404);

        return $this->back($project, 'inventory', 'Catatan salvage dihapus.');
    }

    public function storeHandover(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'handed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'receiver' => ['required', 'string', 'max:120'],
            'devices' => ['required', 'array', 'min:1', 'max:500'],
            'devices.*' => ['integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['devices.required' => 'Pilih perangkat yang diserahkan ke ISP.'], ['handed_on' => 'Tanggal serah terima', 'receiver' => 'Penerima ISP']);
        $devices = DB::table('project_order_devices')->where('project_id', $project->id)->whereIn('id', $data['devices'])->whereNull('project_device_handover_id')
            ->whereIn('status', ['retrieved', 'damaged'])->pluck('id');
        ProjectClosing::guard($devices->isNotEmpty(), 'devices', 'Perangkat yang dipilih sudah diserahkan atau belum berhasil ditarik.');
        $id = DB::transaction(function () use ($project, $data, $devices, $request) {
            $id = DB::table('project_device_handovers')->insertGetId(['project_id' => $project->id, 'number' => $this->closing->nextNumber($project, 'project_device_handovers', 'BAPP'),
                'handed_on' => $data['handed_on'], 'receiver' => $data['receiver'], 'notes' => $data['notes'] ?? null, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('project_order_devices')->whereIn('id', $devices)->update(['project_device_handover_id' => $id, 'sent_on' => $data['handed_on'], 'updated_at' => now()]);

            return $id;
        });

        return redirect()->route('project.handovers.print', [$project, $id]);
    }

    public function printHandover(Project $project, int $handover): View
    {
        $row = DB::table('project_device_handovers')->where('project_id', $project->id)->where('id', $handover)->first();
        abort_unless($row, 404);

        return view('project::ops.handover-print', ['project' => $project->load('clientRecord'), 'handover' => $row,
            'devices' => DB::table('project_order_devices as d')->join('project_field_orders as o', 'o.id', '=', 'd.project_field_order_id')
                ->where('d.project_device_handover_id', $row->id)->orderBy('o.number')->get(['d.*', 'o.number', 'o.customer', 'o.service_id'])]);
    }

    public function storeMinimum(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'inventory_item_id' => ['required', 'integer', Rule::exists('inventory_items', 'id')],
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'minimum' => ['required', 'string', 'max:20'],
        ], [], ['inventory_item_id' => 'Barang', 'minimum' => 'Stok minimum']);
        $minimum = ProjectFieldWork::milli($data['minimum']);
        ProjectClosing::guard((bool) $minimum, 'minimum', 'Isi stok minimum lebih dari 0.');
        DB::table('project_stock_minimums')->updateOrInsert(['project_id' => $project->id, 'project_area_id' => $data['project_area_id'] ?? null, 'inventory_item_id' => $data['inventory_item_id']],
            ['minimum_milli' => $minimum, 'created_at' => now(), 'updated_at' => now()]);

        return $this->back($project, 'inventory', 'Stok minimum disimpan.');
    }

    public function destroyMinimum(Project $project, int $minimum): RedirectResponse
    {
        abort_unless(DB::table('project_stock_minimums')->where('project_id', $project->id)->where('id', $minimum)->delete(), 404);

        return $this->back($project, 'inventory', 'Stok minimum dihapus.');
    }

    public function sendFees(Request $request, Project $project, PayrollProjectWorkOrders $workOrders): RedirectResponse
    {
        ProjectClosing::guard(app(ModuleConnections::class)->linked('hris', 'project'), 'fees', 'Hubungkan Modul HRIS dengan Project untuk mengirim jumlah WO ke payroll.');
        $data = $request->validate(['payroll_period_id' => ['required', 'integer', Rule::exists('payroll_periods', 'id')]], [], ['payroll_period_id' => 'Periode gaji']);
        $period = PayrollPeriod::findOrFail($data['payroll_period_id']);
        $scheme = $workOrders->scheme($project);
        ProjectClosing::guard((bool) $scheme, 'fees', 'Simpan skema Bonus WO project ini di Payroll HRIS terlebih dahulu.');
        $members = $workOrders->members($project, $period)->pluck('employees.id')->map(fn ($id) => (int) $id)->all();
        $counts = $this->closing->fees($project, $period->starts_on->toDateString(), $period->ends_on->toDateString())
            ->filter(fn (object $row) => in_array($row->employee_id, $members, true))
            ->filter(fn (object $row) => $row->net > 0)->mapWithKeys(fn (object $row) => [$row->employee_id => $row->net])->all();
        ProjectClosing::guard($counts !== [], 'fees', 'Tidak ada WO valid milik tim project pada periode gaji ini.');
        $saved = $workOrders->saveCounts($period, $project, $counts, (int) $scheme->version, false, $request->user()->id);

        return $this->back($project, 'fees', $saved.' jumlah WO teknisi dikirim ke Bonus WO periode '.$period->title().'. Persetujuan dan slip gaji mengikuti alur Payroll HRIS.');
    }

    /**
     * Devices of the dismantle orders of a reconciliation: how many were pulled against how many orders, the
     * missing ones, and their penalty.
     *
     * @return array{orders: int, devices: int, retrieved: int, missing: Collection<int, object>, penalty: int}
     */
    public function deviceSummary(Project $project, object $recon): array
    {
        $orderIds = DB::table('project_recon_lines')->where('project_recon_id', $recon->id)->whereNotNull('project_field_order_id')->pluck('project_field_order_id');
        $devices = DB::table('project_order_devices as d')->join('project_field_orders as o', 'o.id', '=', 'd.project_field_order_id')
            ->leftJoin('project_rates as r', 'r.id', '=', 'o.project_rate_id')->whereIn('d.project_field_order_id', $orderIds)
            ->get(['d.*', 'o.number', 'o.customer', 'r.device_penalty']);
        $missing = $devices->whereIn('status', ['pending', 'failed', 'lost']);

        return ['orders' => $orderIds->count(), 'devices' => $devices->count(), 'retrieved' => $devices->where('status', 'retrieved')->count(),
            'missing' => $missing->values(), 'penalty' => (int) DB::table('project_recon_lines')->where('project_recon_id', $recon->id)->where('note', 'like', '%perangkat%')->sum('penalty')];
    }

    private function recon(Project $project, int $recon): object
    {
        $row = DB::table('project_recons')->where('project_id', $project->id)->where('id', $recon)->first();
        abort_unless($row, 404);

        return $row;
    }

    private function back(Project $project, string $tab, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => $tab])->with('status', $status);
    }
}
