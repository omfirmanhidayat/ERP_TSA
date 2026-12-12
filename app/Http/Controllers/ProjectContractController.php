<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The client contract of a project with its addenda and payment terms. The newest contract value and end date are
 * copied to the project, so the overview, finance tab, and reports read one figure.
 */
class ProjectContractController extends Controller
{
    public const KINDS = ['contract' => 'Kontrak', 'addendum' => 'Addendum'];

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->normalizeMoney($request, 'value');
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'number' => ['required', 'string', 'max:100', Rule::unique('project_contracts')->where('project_id', $project->id)],
            'signed_on' => ['required', 'date_format:Y-m-d'],
            'value' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$project->starts_on->toDateString()],
            'description' => ['nullable', 'string', 'max:500'],
            'contract_file' => ['nullable', 'file', 'mimes:pdf,docx,xlsx', 'extensions:pdf,docx,xlsx', 'max:'.ProjectWorkOrderController::maxKilobytes()],
        ], [
            'number.unique' => 'Nomor ini sudah tercatat pada project ini.',
            'ends_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum project dimulai.',
            'contract_file.mimes' => 'Pilih berkas PDF, DOCX, atau XLSX.',
            'contract_file.max' => 'Ukuran berkas melebihi batas unggahan server.',
        ], ['number' => 'Nomor', 'signed_on' => 'Tanggal', 'value' => 'Nilai kontrak', 'ends_on' => 'Selesai kontrak']);

        $file = $data['contract_file'] ?? null;
        unset($data['contract_file']);
        $disk = Storage::disk('local');
        $path = $file ? $disk->putFile('project-contracts/'.$project->id, $file) : null;
        if ($file && ! $path) {
            throw ValidationException::withMessages(['contract_file' => 'Berkas gagal disimpan. Silakan coba lagi.']);
        }

        try {
            DB::transaction(function () use ($request, $project, $data, $file, $path) {
                DB::table('project_contracts')->insert($data + [
                    'project_id' => $project->id,
                    'file_path' => $path,
                    'file_name' => $file ? mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', $file->getClientOriginalName()) ?: basename($path), 0, 255) : null,
                    'uploaded_by' => $request->user()->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $changes = array_filter(['contract_value' => $data['value'] ?? null, 'ends_on' => $data['ends_on'] ?? null], fn ($value) => $value !== null);
                if ($changes !== []) {
                    $project->update($changes);
                }
            });
        } catch (Throwable $error) {
            if ($path) {
                $disk->delete($path);
            }
            if ($error instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['number' => 'Nomor ini sudah tercatat pada project ini.']);
            }
            throw $error;
        }

        return $this->back($project, self::KINDS[$data['kind']].' disimpan.');
    }

    public function download(Project $project, int $contract): StreamedResponse
    {
        $record = DB::table('project_contracts')->where('project_id', $project->id)->where('id', $contract)->first();
        $disk = Storage::disk('local');
        abort_unless($record && $record->file_path && $disk->exists($record->file_path), 404);

        return $disk->download($record->file_path, $record->file_name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Project $project, int $contract): RedirectResponse
    {
        $record = DB::table('project_contracts')->where('project_id', $project->id)->where('id', $contract)->first();
        abort_unless($record, 404);
        DB::transaction(function () use ($project, $record) {
            DB::table('project_contracts')->where('id', $record->id)->delete();
            $latest = DB::table('project_contracts')->where('project_id', $project->id)->whereNotNull('value')
                ->orderByDesc('signed_on')->orderByDesc('id')->value('value');
            if ($latest !== null) {
                $project->update(['contract_value' => (int) $latest]);
            }
        });
        if ($record->file_path) {
            Storage::disk('local')->delete($record->file_path);
        }

        return $this->back($project, self::KINDS[$record->kind].' dihapus.');
    }

    public function storeTerm(Request $request, Project $project): RedirectResponse
    {
        DB::table('project_payment_terms')->insert($this->validatedTerm($request, $project) + [
            'project_id' => $project->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->back($project, 'Termin ditambahkan.', 'terms');
    }

    public function updateTerm(Request $request, Project $project, int $term): RedirectResponse
    {
        $row = DB::table('project_payment_terms')->where('project_id', $project->id)->where('id', $term);
        abort_unless($row->exists(), 404);
        $row->update($this->validatedTerm($request, $project, $term) + ['updated_at' => now()]);

        return $this->back($project, 'Termin diperbarui.', 'terms');
    }

    public function destroyTerm(Project $project, int $term): RedirectResponse
    {
        abort_unless(DB::table('project_payment_terms')->where('project_id', $project->id)->where('id', $term)->delete(), 404);

        return $this->back($project, 'Termin dihapus.', 'terms');
    }

    /** @return array{name: string, percent: string, retention_percent: string, requirement: ?string, planned_on: ?string} */
    private function validatedTerm(Request $request, Project $project, ?int $ignore = null): array
    {
        foreach (['percent', 'retention_percent'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => str_replace(',', '.', trim($request->input($field)))]);
            }
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'percent' => ['required', 'numeric', 'min:0.01', 'max:100', 'decimal:0,2'],
            'retention_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'requirement' => ['nullable', 'string', 'max:255'],
            'planned_on' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['name' => 'Nama termin', 'percent' => 'Persentase', 'retention_percent' => 'Retensi', 'requirement' => 'Syarat penagihan', 'planned_on' => 'Rencana tagih']);

        $others = (float) DB::table('project_payment_terms')->where('project_id', $project->id)
            ->when($ignore, fn ($query, $id) => $query->where('id', '!=', $id))->sum('percent');
        if (round($others + (float) $data['percent'], 2) > 100) {
            throw ValidationException::withMessages(['percent' => 'Total termin melebihi 100%. Sisa yang bisa dipakai '.number_format(100 - $others, 2, ',', '.').'%.']);
        }

        return ['retention_percent' => $data['retention_percent'] ?? 0, 'requirement' => $data['requirement'] ?? null, 'planned_on' => $data['planned_on'] ?? null] + $data;
    }

    private function normalizeMoney(Request $request, string $field): void
    {
        $amount = $request->input($field);
        if (is_string($amount) && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $amount)) {
            $request->merge([$field => str_replace('.', '', $amount)]);
        }
    }

    private function back(Project $project, string $status, string $section = 'contracts'): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'contract', 'section' => $section])->with('status', $status);
    }
}
