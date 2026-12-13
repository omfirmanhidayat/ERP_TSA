<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ImageCompressor;
use App\Services\ModuleConnections;
use App\Services\ProjectFieldWork;
use App\Services\ProjectOrders;
use App\Services\ProjectWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What happens in the field: daily progress with a photo and the phone's position, work orders for crews and
 * technicians, and issues that hold the work up. Crews and technicians come from HRIS while that link is on.
 */
class ProjectFieldController extends Controller
{
    public function storeReport(Request $request, Project $project, ImageCompressor $images): RedirectResponse
    {
        $this->ensureOpen($project);
        $hris = $this->hrisLinked();
        $data = $request->validate([
            'report_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$project->starts_on->toDateString()],
            'project_work_item_id' => ['nullable', 'integer', Rule::exists('project_work_items', 'id')->where('project_id', $project->id)],
            'volume' => ['nullable', 'required_with:project_work_item_id', 'string', 'max:20'],
            'project_team_id' => $hris ? ['nullable', 'integer', Rule::exists('project_teams', 'id')->where('project_id', $project->id)] : ['prohibited'],
            'project_field_order_id' => ['nullable', 'integer', Rule::exists('project_field_orders', 'id')->where('project_id', $project->id)],
            'notes' => ['nullable', 'required_without:project_work_item_id', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'max:10240'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ], [
            'report_date.before_or_equal' => 'Tanggal laporan tidak boleh melewati hari ini.',
            'report_date.after_or_equal' => 'Tanggal laporan tidak boleh sebelum project dimulai.',
            'volume.required_with' => 'Isi volume yang terpasang.',
            'notes.required_without' => 'Pilih pekerjaan atau isi catatan.',
        ], ['project_work_item_id' => 'Pekerjaan', 'project_team_id' => 'Regu', 'project_field_order_id' => 'Work Order', 'photo' => 'Foto bukti']);

        $volume = isset($data['volume']) ? ProjectFieldWork::milli($data['volume']) : 0;
        if ($volume === null || (isset($data['project_work_item_id']) && $volume < 1)) {
            throw ValidationException::withMessages(['volume' => 'Isi volume dengan angka lebih dari 0, maksimal tiga desimal.']);
        }

        $photo = isset($data['photo']) ? $images->store($data['photo'], 'project-progress/'.$project->id) : null;
        DB::table('project_daily_reports')->insert([
            'project_id' => $project->id, 'report_date' => $data['report_date'],
            'project_work_item_id' => $data['project_work_item_id'] ?? null, 'project_team_id' => $data['project_team_id'] ?? null,
            'project_field_order_id' => $data['project_field_order_id'] ?? null, 'volume_milli' => $volume,
            'notes' => $data['notes'] ?? null, 'photo_path' => $photo,
            'latitude' => $data['latitude'] ?? null, 'longitude' => $data['longitude'] ?? null,
            'reported_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->back($project, 'progress', 'Progres harian disimpan.');
    }

    public function destroyReport(Request $request, Project $project, int $report): RedirectResponse
    {
        $row = DB::table('project_daily_reports')->where('project_id', $project->id)->where('id', $report)->first();
        abort_unless($row, 404);
        abort_unless((int) $row->reported_by === $request->user()->id || $request->user()->can('project.plan.manage'), 403);
        DB::table('project_daily_reports')->where('id', $row->id)->delete();
        if ($row->photo_path) {
            Storage::disk('local')->delete($row->photo_path);
        }

        return $this->back($project, 'progress', 'Laporan progres dihapus.');
    }

    public function photo(Project $project, int $report): StreamedResponse
    {
        $path = DB::table('project_daily_reports')->where('project_id', $project->id)->where('id', $report)->value('photo_path');
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function storeOrder(Request $request, Project $project, ProjectFieldWork $field): RedirectResponse
    {
        $this->ensureOpen($project);
        $data = $this->validatedOrder($request, $project);
        for ($attempt = 0; ; $attempt++) {
            try {
                $id = DB::table('project_field_orders')->insertGetId($data + [
                    'project_id' => $project->id, 'number' => $field->nextOrderNumber($project), 'status' => 'open', 'validated_at' => now(),
                    'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                app(ProjectOrders::class)->record($id, 'created', 'open', $request->user()->id);
                break;
            } catch (UniqueConstraintViolationException $error) {
                if ($attempt >= 2) {
                    throw $error;
                }
            }
        }

        return $this->back($project, 'orders', 'Work Order dibuat.');
    }

    public function updateOrder(Request $request, Project $project, int $order): RedirectResponse
    {
        $row = DB::table('project_field_orders')->where('project_id', $project->id)->where('id', $order);
        abort_unless($row->exists(), 404);
        $data = $this->validatedOrder($request, $project) + $request->validate([
            'status' => ['required', Rule::in(array_keys(ProjectFieldWork::ORDER_STATUSES))],
            'completed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], ['completed_on.before_or_equal' => 'Tanggal selesai tidak boleh melewati hari ini.'], ['completed_on' => 'Tanggal selesai']);
        $data += $request->validate(['cause' => ['nullable', 'string', 'max:255']], [], ['cause' => 'Penyebab']);
        $previous = $row->first();
        $done = $data['status'] === 'done';
        $data['completed_on'] = $done ? ($data['completed_on'] ?? today()->toDateString()) : null;
        $data['completed_at'] = $done ? ($previous->completed_at ?? now()->toDateTimeString()) : null;
        $row->update($data + ['updated_at' => now()]);
        if ($previous->status !== $data['status']) {
            app(ProjectOrders::class)->record($previous->id, 'updated', $data['status'], $request->user()->id, 'Status diubah manual dari '.(ProjectFieldWork::ORDER_STATUSES[$previous->status] ?? $previous->status));
        }

        return $this->back($project, 'orders', 'Work Order diperbarui.');
    }

    public function completeOrder(Request $request, Project $project, int $order): RedirectResponse
    {
        $cause = $request->validate(['cause' => ['nullable', 'string', 'max:255']], [], ['cause' => 'Penyebab'])['cause'] ?? null;
        abort_unless(DB::table('project_field_orders')->where('project_id', $project->id)->where('id', $order)->whereIn('status', ProjectFieldWork::ACTIVE_STATUSES)
            ->update(['status' => 'done', 'completed_on' => today()->toDateString(), 'completed_at' => now()->toDateTimeString(), 'updated_at' => now()]
                + ($cause !== null ? ['cause' => $cause] : [])), 404);
        app(ProjectOrders::class)->record($order, 'completed', 'done', $request->user()->id, $cause);

        return $this->back($project, 'orders', 'Work Order ditandai selesai.');
    }

    public function destroyOrder(Project $project, int $order): RedirectResponse
    {
        $row = DB::table('project_field_orders')->where('project_id', $project->id)->where('id', $order)->first();
        abort_unless($row, 404);
        if ($row->status === 'done') {
            throw ValidationException::withMessages(['order' => 'Work Order yang sudah selesai bisa dipakai untuk Bonus WO. Ubah statusnya dulu bila memang harus dihapus.']);
        }
        DB::table('project_field_orders')->where('id', $row->id)->delete();

        return $this->back($project, 'orders', 'Work Order dihapus.');
    }

    public function storeIssue(Request $request, Project $project): RedirectResponse
    {
        DB::table('project_issues')->insert($this->validatedIssue($request, $project) + [
            'project_id' => $project->id, 'status' => 'open', 'reported_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->back($project, 'issues', 'Kendala dicatat.');
    }

    public function updateIssue(Request $request, Project $project, int $issue): RedirectResponse
    {
        $row = DB::table('project_issues')->where('project_id', $project->id)->where('id', $issue);
        abort_unless($row->exists(), 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'resolved'])],
            'resolution' => ['nullable', 'required_if:status,resolved', 'string', 'max:500'],
        ], ['resolution.required_if' => 'Tulis cara kendala ini diselesaikan.'], ['resolution' => 'Penyelesaian']);
        $resolved = $data['status'] === 'resolved';
        $row->update(['status' => $data['status'], 'resolution' => $resolved ? $data['resolution'] : null,
            'resolved_on' => $resolved ? today()->toDateString() : null, 'updated_at' => now()]);

        return $this->back($project, 'issues', $resolved ? 'Kendala ditandai selesai.' : 'Kendala dibuka kembali.');
    }

    public function destroyIssue(Project $project, int $issue): RedirectResponse
    {
        abort_unless(DB::table('project_issues')->where('project_id', $project->id)->where('id', $issue)->delete(), 404);

        return $this->back($project, 'issues', 'Kendala dihapus.');
    }

    /** @return array<string, mixed> */
    private function validatedOrder(Request $request, Project $project): array
    {
        $hris = $this->hrisLinked();
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ProjectFieldWork::ORDER_TYPES))],
            'title' => ['required', 'string', 'max:160'],
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'project_team_id' => $hris ? ['nullable', 'integer', Rule::exists('project_teams', 'id')->where('project_id', $project->id)] : ['prohibited'],
            'employee_id' => $hris ? ['nullable', 'integer', Rule::exists('project_employee', 'employee_id')->where('project_id', $project->id)] : ['prohibited'],
            'location' => ['nullable', 'string', 'max:255'],
            'scheduled_on' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'project_rate_id' => ['nullable', 'integer', Rule::exists('project_rates', 'id')->where('project_id', $project->id)],
            'external_ref' => ['nullable', 'string', 'max:60'],
            'scope' => ['nullable', Rule::in(array_keys(ProjectOrders::SCOPES))],
        ], ['employee_id.exists' => 'Teknisi harus karyawan yang ditugaskan ke project ini.'], [
            'type' => 'Jenis WO', 'title' => 'Pekerjaan', 'project_area_id' => 'Area', 'project_team_id' => 'Regu', 'employee_id' => 'Teknisi', 'scheduled_on' => 'Jadwal',
        ]);

        $workflow = ProjectWorkflow::of($project);
        $data += ProjectWorkflow::hasCustomers($workflow) ? $request->validate([
            'customer' => ['nullable', 'string', 'max:120'],
            'service_id' => ['nullable', 'string', 'max:60'],
        ], [], ['customer' => 'Pelanggan', 'service_id' => 'ID layanan']) : [];
        if (ProjectWorkflow::hasTickets($workflow)) {
            $ticket = $request->validate([
                'priority' => ['required', Rule::in(array_keys(ProjectWorkflow::PRIORITIES))],
                'reported_at' => ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'],
            ], ['reported_at.before_or_equal' => 'Waktu lapor tidak boleh di masa depan.'], ['priority' => 'Prioritas', 'reported_at' => 'Waktu lapor']);
            $reported = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $ticket['reported_at']);
            $data += ['priority' => $ticket['priority'], 'reported_at' => $reported->toDateTimeString(),
                'due_at' => $reported->addHours((int) (DB::table('project_rates')->where('id', $data['project_rate_id'] ?? 0)->value('resolution_hours') ?: ProjectWorkflow::PRIORITIES[$ticket['priority']][1]))->toDateTimeString()];
        }

        return array_merge(['project_area_id' => null, 'project_team_id' => null, 'employee_id' => null, 'location' => null, 'notes' => null, 'project_rate_id' => null, 'external_ref' => null, 'scope' => null], $data);
    }

    /** @return array<string, mixed> */
    private function validatedIssue(Request $request, Project $project): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'severity' => ['required', Rule::in(array_keys(ProjectFieldWork::SEVERITIES))],
            'reported_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [], ['title' => 'Kendala', 'project_area_id' => 'Area', 'severity' => 'Tingkat', 'reported_on' => 'Tanggal']);

        return array_merge(['project_area_id' => null, 'description' => null], $data);
    }

    private function hrisLinked(): bool
    {
        return app(ModuleConnections::class)->linked('hris', 'project');
    }

    private function ensureOpen(Project $project): void
    {
        if (! in_array($project->status, Project::OPEN, true)) {
            throw ValidationException::withMessages(['project' => 'Project sudah ditutup.']);
        }
    }

    private function back(Project $project, string $section, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'field', 'section' => $section])->with('status', $status);
    }
}
