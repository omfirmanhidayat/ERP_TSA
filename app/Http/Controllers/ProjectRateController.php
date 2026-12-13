<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectOrders;
use App\Services\ProjectWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** How a contract is billed and its rate card: price, SLA, and penalties per kind of work order or ticket. */
class ProjectRateController extends Controller
{
    public function updateTerms(Request $request, Project $project): RedirectResponse
    {
        foreach (['flat_rate'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => preg_replace('/\D/', '', $request->input($field))]);
            }
        }
        $data = $request->validate([
            'billing_model' => ['required', Rule::in(array_keys(ProjectOrders::BILLING_MODELS))],
            'cutoff_day' => ['nullable', 'integer', 'between:1,31'],
            'flat_rate' => ['nullable', 'required_if:billing_model,flat_active', 'integer', 'min:1', 'max:100000000'],
            'payment_days' => ['nullable', 'integer', 'between:1,365'],
            'sla_target_percent' => ['nullable', 'numeric', 'between:1,100'],
            'reject_deduction' => ['nullable', 'integer', 'min:0', 'max:10'],
        ], ['flat_rate.required_if' => 'Isi tarif per pelanggan aktif untuk kontrak flat.'], [
            'billing_model' => 'Model penagihan', 'cutoff_day' => 'Tanggal cut-off', 'flat_rate' => 'Tarif per pelanggan aktif',
            'payment_days' => 'Jatuh tempo', 'sla_target_percent' => 'Target SLA', 'reject_deduction' => 'WO dipotong per reject',
        ]);
        $project->forceFill(array_merge(['cutoff_day' => null, 'flat_rate' => null, 'payment_days' => null, 'sla_target_percent' => null, 'reject_deduction' => null], $data))->save();

        return $this->back($project, 'Model penagihan disimpan: '.ProjectOrders::BILLING_MODELS[$data['billing_model']].'.');
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        DB::table('project_rates')->insert($this->validated($request, $project) + ['project_id' => $project->id, 'created_at' => now(), 'updated_at' => now()]);

        return $this->back($project, 'Tarif ditambahkan.');
    }

    public function update(Request $request, Project $project, int $rate): RedirectResponse
    {
        $row = DB::table('project_rates')->where('project_id', $project->id)->where('id', $rate);
        abort_unless($row->exists(), 404);
        $row->update($this->validated($request, $project, $rate) + ['updated_at' => now()]);

        return $this->back($project, 'Tarif disimpan. Tagihan yang sudah dibuat tidak berubah.');
    }

    public function destroy(Project $project, int $rate): RedirectResponse
    {
        abort_unless(DB::table('project_rates')->where('project_id', $project->id)->where('id', $rate)->exists(), 404);
        if ($used = DB::table('project_field_orders')->where('project_rate_id', $rate)->count()) {
            throw ValidationException::withMessages(['rate' => 'Tarif ini dipakai '.$used.' order. Nonaktifkan saja agar tidak dipilih lagi.']);
        }
        DB::table('project_rates')->where('id', $rate)->delete();

        return $this->back($project, 'Tarif dihapus.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Project $project, ?int $ignore = null): array
    {
        foreach (['price', 'failed_price', 'penalty_amount', 'device_penalty'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => preg_replace('/\D/', '', $request->input($field))]);
            }
        }
        if (is_string($request->input('code'))) {
            $request->merge(['code' => mb_strtoupper(trim($request->input('code')))]);
        }
        $data = $request->validate([
            'code' => ['required', 'string', 'alpha_dash:ascii', 'max:30', Rule::unique('project_rates')->where('project_id', $project->id)->ignore($ignore)],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(ProjectOrders::RATE_KINDS))],
            'price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'failed_price' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'response_hours' => ['nullable', 'integer', 'between:1,2000'],
            'resolution_hours' => ['nullable', 'integer', 'between:1,2000'],
            'penalty_amount' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'device_penalty' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'required_photos' => ['nullable', 'array'],
            'required_photos.*' => [Rule::in(array_keys(ProjectOrders::PHOTO_KINDS))],
            'is_active' => ['required', 'boolean'],
        ], ['code.unique' => 'Kode tarif sudah dipakai di project ini.'], [
            'code' => 'Kode', 'name' => 'Jenis WO / tiket', 'kind' => 'Kategori', 'price' => 'Harga satuan', 'failed_price' => 'Tarif gagal',
            'response_hours' => 'SLA respons', 'resolution_hours' => 'SLA penyelesaian', 'penalty_amount' => 'Denda lewat SLA', 'device_penalty' => 'Penalti perangkat',
        ]);
        $data['required_photos'] = isset($data['required_photos']) ? json_encode(array_values($data['required_photos'])) : null;

        return array_merge(['failed_price' => null, 'response_hours' => null, 'resolution_hours' => null, 'penalty_amount' => null, 'device_penalty' => null], $data);
    }

    private function back(Project $project, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'contract', 'section' => 'rates'])->with('status', $status);
    }

    /**
     * Standard rate card per workflow, offered when a project has none yet: [code, name, kind, response, resolution].
     *
     * @return list<array{0: string, 1: string, 2: string, 3: int|null, 4: int|null}>
     */
    public static function suggestions(string $workflow): array
    {
        return match ($workflow) {
            'ikr' => [['PSB-1P', 'Pasang baru 1P (internet)', 'install', null, 72], ['PSB-2P', 'Pasang baru 2P (internet + TV)', 'install', null, 72], ['MIG', 'Migrasi / pindah alamat', 'install', null, 72]],
            'maintenance' => [['TKT-P1', 'Gangguan kritis (massal)', 'ticket', 1, 4], ['TKT-P2', 'Gangguan pelanggan', 'ticket', 2, 24], ['PM-ODP', 'Preventive ODP', 'preventive', null, null]],
            'dismantle' => [['DMT-ONT', 'Dismantle pelanggan (tarik ONT)', 'dismantle', null, 72], ['DMT-NET', 'Dismantle jaringan', 'dismantle', null, null]],
            default => [],
        };
    }

    public static function workflowOf(Project $project): string
    {
        return ProjectWorkflow::of($project);
    }
}
