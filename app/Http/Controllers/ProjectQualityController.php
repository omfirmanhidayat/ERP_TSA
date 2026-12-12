<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectFieldWork;
use App\Services\ProjectQuality;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Opname, minutes (BA progres, BAST), and QC checklists of a project. */
class ProjectQualityController extends Controller
{
    public function storeOpname(Request $request, Project $project, ProjectQuality $quality): RedirectResponse
    {
        $data = $request->validate([
            'period_end' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['period_end.before_or_equal' => 'Akhir periode tidak boleh melewati hari ini.'], ['period_end' => 'Akhir periode']);
        if (! DB::table('project_work_items')->where('project_id', $project->id)->exists()) {
            throw ValidationException::withMessages(['period_end' => 'Susun daftar pekerjaan di tab Pekerjaan sebelum membuat opname.']);
        }
        $id = $quality->createOpname($project, $data['period_end'], $data['notes'] ?? null, $request->user()->id);

        return redirect()->route('project.opnames.show', [$project, $id])->with('status', 'Opname dibuat. Periksa volume lalu verifikasi.');
    }

    public function showOpname(Project $project, int $opname, ProjectQuality $quality): View
    {
        $record = DB::table('project_opnames as o')->leftJoin('users as v', 'v.id', '=', 'o.verified_by')->leftJoin('users as c', 'c.id', '=', 'o.created_by')
            ->where('o.project_id', $project->id)->where('o.id', $opname)->first(['o.*', 'v.name as verifier', 'c.name as creator']);
        abort_unless($record, 404);
        $lines = $quality->lines($record->id);

        return view('project::opname', ['project' => $project->load('clientRecord'), 'opname' => $record, 'lines' => $lines, 'percent' => ProjectQuality::percent($lines)]);
    }

    public function verifyOpname(Request $request, Project $project, int $opname): RedirectResponse
    {
        $record = $this->opname($project, $opname, ['draft', 'verified']);
        DB::transaction(function () use ($request, $record) {
            $this->saveVolumes($request, $record->id, 'verified_milli');
            DB::table('project_opnames')->where('id', $record->id)->update(['status' => 'verified', 'verified_by' => $request->user()->id, 'verified_at' => now(), 'updated_at' => now()]);
        });

        return redirect()->route('project.opnames.show', [$project, $record->id])->with('status', 'Opname diverifikasi internal.');
    }

    public function approveOpname(Request $request, Project $project, int $opname): RedirectResponse
    {
        $record = $this->opname($project, $opname, ['verified', 'approved']);
        $data = $request->validate([
            'approved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$record->period_end],
            'client_signer' => ['required', 'string', 'max:120'],
        ], [], ['approved_on' => 'Tanggal persetujuan', 'client_signer' => 'Wakil client']);
        DB::transaction(function () use ($request, $record, $data) {
            $this->saveVolumes($request, $record->id, 'approved_milli');
            DB::table('project_opnames')->where('id', $record->id)->update($data + ['status' => 'approved', 'updated_at' => now()]);
        });

        return redirect()->route('project.opnames.show', [$project, $record->id])->with('status', 'Persetujuan client dicatat.');
    }

    public function destroyOpname(Project $project, int $opname): RedirectResponse
    {
        $record = $this->opname($project, $opname, ['draft', 'verified']);
        DB::table('project_opnames')->where('id', $record->id)->delete();

        return $this->back($project, 'opname', 'Opname dihapus.');
    }

    public function storeAcceptance(Request $request, Project $project, ProjectQuality $quality): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ProjectQuality::ACCEPTANCE_KINDS))],
            'number' => ['required', 'string', 'max:60', Rule::unique('project_acceptances')->where('project_id', $project->id)],
            'signed_on' => ['required', 'date_format:Y-m-d'],
            'project_opname_id' => ['nullable', 'required_if:kind,progress', 'integer', Rule::exists('project_opnames', 'id')->where('project_id', $project->id)->where('status', 'approved')],
            'first_party' => ['required', 'string', 'max:120'],
            'second_party' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'number.unique' => 'Nomor berita acara sudah dipakai di project ini.',
            'project_opname_id.required_if' => 'Pilih opname yang sudah disetujui client.',
            'project_opname_id.exists' => 'Pilih opname yang sudah disetujui client.',
        ], ['number' => 'Nomor', 'signed_on' => 'Tanggal', 'project_opname_id' => 'Opname', 'first_party' => 'Pihak pertama', 'second_party' => 'Pihak kedua']);

        $percent = isset($data['project_opname_id']) ? ProjectQuality::percent($quality->lines((int) $data['project_opname_id'])) : $quality->approvedProgress($project);
        try {
            $id = DB::table('project_acceptances')->insertGetId($data + [
                'project_id' => $project->id, 'progress_percent' => $percent, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['number' => 'Nomor berita acara sudah dipakai di project ini.']);
        }

        return redirect()->route('project.acceptances.print', [$project, $id])->with('status', ProjectQuality::ACCEPTANCE_KINDS[$data['kind']].' dibuat.');
    }

    public function printAcceptance(Project $project, int $acceptance, ProjectQuality $quality): View
    {
        $record = DB::table('project_acceptances')->where('project_id', $project->id)->where('id', $acceptance)->first();
        abort_unless($record, 404);
        $opname = $record->project_opname_id ? DB::table('project_opnames')->find($record->project_opname_id) : null;

        return view('project::acceptance-print', [
            'project' => $project->load(['clientRecord', 'workSites']), 'acceptance' => $record, 'opname' => $opname,
            'lines' => $opname ? $quality->lines($opname->id) : collect(),
            'contractNumber' => DB::table('project_contracts')->where('project_id', $project->id)->where('kind', 'contract')->orderByDesc('signed_on')->orderByDesc('id')->value('number'),
        ]);
    }

    public function destroyAcceptance(Project $project, int $acceptance): RedirectResponse
    {
        abort_unless(DB::table('project_acceptances')->where('project_id', $project->id)->where('id', $acceptance)->delete(), 404);

        return $this->back($project, 'minutes', 'Berita acara dihapus.');
    }

    public function storeCheck(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'project_qc_template_id' => ['required', 'integer', Rule::exists('project_qc_templates', 'id')->where('is_active', true)],
            'title' => ['required', 'string', 'max:160'],
            'project_field_order_id' => ['nullable', 'integer', Rule::exists('project_field_orders', 'id')->where('project_id', $project->id)],
            'project_area_id' => ['nullable', 'integer', Rule::exists('project_areas', 'id')->where('project_id', $project->id)],
            'checked_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'results' => ['required', 'array'],
            'results.*' => ['required', Rule::in(array_keys(ProjectQuality::QC_RESULTS))],
            'rework_note' => ['nullable', 'string', 'max:500'],
            'rework_due' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:checked_on'],
        ], ['results.*.required' => 'Isi hasil setiap butir checklist.'], ['project_qc_template_id' => 'Checklist', 'title' => 'Objek pemeriksaan', 'checked_on' => 'Tanggal']);

        $items = json_decode((string) DB::table('project_qc_templates')->where('id', $data['project_qc_template_id'])->value('items'), true) ?: [];
        if (count($data['results']) !== count($items) || array_diff(array_keys($data['results']), array_keys($items)) !== []) {
            throw ValidationException::withMessages(['results' => 'Isi hasil setiap butir checklist.']);
        }
        $failed = in_array('fail', $data['results'], true);
        if ($failed && empty($data['rework_note'])) {
            throw ValidationException::withMessages(['rework_note' => 'Tulis perbaikan yang harus dilakukan untuk butir yang tidak sesuai.']);
        }

        DB::table('project_qc_checks')->insert([
            'project_id' => $project->id, 'project_qc_template_id' => $data['project_qc_template_id'],
            'project_field_order_id' => $data['project_field_order_id'] ?? null, 'project_area_id' => $data['project_area_id'] ?? null,
            'title' => $data['title'], 'checked_on' => $data['checked_on'],
            'results' => json_encode(array_map(fn ($item, $index) => ['item' => $item, 'result' => $data['results'][$index]], $items, array_keys($items)), JSON_THROW_ON_ERROR),
            'status' => $failed ? 'rework' : 'passed', 'rework_note' => $failed ? $data['rework_note'] : null, 'rework_due' => $failed ? ($data['rework_due'] ?? null) : null,
            'inspected_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->back($project, 'qc', $failed ? 'QC dicatat. Ada butir yang perlu rework.' : 'QC dicatat: lulus.');
    }

    public function completeRework(Project $project, int $check): RedirectResponse
    {
        abort_unless(DB::table('project_qc_checks')->where('project_id', $project->id)->where('id', $check)->where('status', 'rework')
            ->update(['status' => 'reworked', 'rework_done_on' => today()->toDateString(), 'updated_at' => now()]), 404);

        return $this->back($project, 'qc', 'Rework ditandai selesai.');
    }

    public function destroyCheck(Project $project, int $check): RedirectResponse
    {
        abort_unless(DB::table('project_qc_checks')->where('project_id', $project->id)->where('id', $check)->delete(), 404);

        return $this->back($project, 'qc', 'Catatan QC dihapus.');
    }

    /** @param list<string> $statuses */
    private function opname(Project $project, int $opname, array $statuses): object
    {
        $record = DB::table('project_opnames')->where('project_id', $project->id)->where('id', $opname)->first();
        abort_unless($record, 404);
        if (! in_array($record->status, $statuses, true)) {
            throw ValidationException::withMessages(['opname' => 'Status opname '.ProjectQuality::OPNAME_STATUSES[$record->status].' tidak bisa diubah lewat langkah ini.']);
        }

        return $record;
    }

    private function saveVolumes(Request $request, int $opname, string $column): void
    {
        $volumes = $request->validate(['volumes' => ['required', 'array'], 'volumes.*' => ['required', 'string', 'max:20']], [], ['volumes.*' => 'volume'])['volumes'];
        $lines = DB::table('project_opname_lines')->where('project_opname_id', $opname)->pluck('id')->all();
        $errors = [];
        foreach ($lines as $line) {
            $milli = ProjectFieldWork::milli($volumes[$line] ?? null);
            if ($milli === null) {
                $errors['volumes.'.$line] = 'Isi volume dengan angka, maksimal tiga desimal.';

                continue;
            }
            DB::table('project_opname_lines')->where('id', $line)->update([$column => $milli]);
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function back(Project $project, string $section, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'quality', 'section' => $section])->with('status', $status);
    }
}
