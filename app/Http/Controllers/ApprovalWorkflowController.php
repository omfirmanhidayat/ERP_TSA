<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ApprovalFlow;
use App\Services\EmployeeRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class ApprovalWorkflowController extends Controller
{
    public function inbox(Request $request, EmployeeRequests $requests): View
    {
        return view('hris::approvals', ['items' => $requests->pendingFor($request->user())]);
    }

    public function index(ApprovalFlow $flow): View
    {
        return view('hris::approval-workflows', [
            'types' => EmployeeRequests::TYPES,
            'workflows' => DB::table('approval_workflows')->get()->keyBy('request_type'),
            'steps' => DB::table('approval_workflow_steps')->orderBy('step_order')->get()->groupBy('approval_workflow_id'),
            'actors' => $this->actors(),
            'people' => User::orderBy('name')->get(['id', 'name', 'username'])->mapWithKeys(fn (User $user) => [$user->id => "{$user->name} ({$user->username})"])->all(),
            'flow' => $flow,
        ]);
    }

    public function store(Request $request, EmployeeRequests $requests): RedirectResponse
    {
        $sequential = $request->input('approval_mode') === 'sequential';
        $automatic = $request->input('approval_mode') === 'automatic';
        $request->merge([
            'steps' => array_values(array_filter((array) $request->input('steps'))),
            'auto_limit' => is_string($request->input('auto_limit')) ? str_replace(',', '.', $request->input('auto_limit')) : $request->input('auto_limit'),
        ]);
        $data = $request->validate([
            'request_type' => ['required', Rule::in(array_keys(EmployeeRequests::TYPES))],
            'approval_mode' => ['required', Rule::in(array_keys(ApprovalFlow::MODES))],
            'fallback_approver_id' => ['required', 'integer', 'exists:users,id'],
            'steps' => [Rule::excludeIf(! $sequential), 'required', 'array', 'max:'.ApprovalFlow::MAX_LAYERS],
            'steps.*' => [Rule::excludeIf(! $sequential), 'string', 'distinct', Rule::in(array_keys(array_merge(...array_values($this->actors()))))],
            'auto_limit' => [Rule::excludeIf(! $automatic), 'required', 'numeric', 'gt:0', 'max:1000000000'],
            'auto_notice_days' => [Rule::excludeIf(! $automatic), 'nullable', 'integer', 'min:0', 'max:90'],
        ], [
            'fallback_approver_id.required' => 'Pilih penyetuju pengganti.', 'steps.required' => 'Isi paling sedikit satu lapis.',
            'steps.*.distinct' => 'Satu penyetuju hanya boleh mengisi satu lapis.', 'auto_limit.required' => 'Isi batas persetujuan otomatis.', 'steps.*.in' => 'Penyetuju ini tidak tersedia lagi.',
        ]);

        DB::transaction(function () use ($data): void {
            DB::table('approval_workflows')->updateOrInsert(['request_type' => $data['request_type']], fn (bool $exists) => [
                'name' => EmployeeRequests::TYPES[$data['request_type']], 'approval_mode' => $data['approval_mode'], 'fallback_approver_id' => $data['fallback_approver_id'],
                'auto_limit' => $data['auto_limit'] ?? null, 'auto_notice_days' => $data['auto_notice_days'] ?? null, 'is_active' => true, 'updated_at' => now(),
            ] + ($exists ? [] : ['created_at' => now()->subSecond()]));
            $id = DB::table('approval_workflows')->where('request_type', $data['request_type'])->value('id');
            DB::table('approval_workflow_steps')->where('approval_workflow_id', $id)->delete();
            foreach ($data['steps'] ?? [] as $index => $actor) {
                DB::table('approval_workflow_steps')->insert(['approval_workflow_id' => $id, 'step_order' => $index + 1, 'actor' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $realigned = $requests->realignPending($data['request_type'], $request->user());
        $notes = array_filter([
            $realigned['approved'] ? $realigned['approved'].' pengajuan yang menunggu langsung selesai disetujui karena semua lapisnya sudah terpenuhi' : null,
            $realigned['adjusted'] ? $realigned['adjusted'].' pengajuan yang menunggu dipindahkan ke penyetuju baru' : null,
        ]);

        return redirect()->route('hris.approvals.index')->with('status', 'Alur '.mb_strtolower(EmployeeRequests::TYPES[$data['request_type']]).' disimpan.'
            .($notes ? ' '.ucfirst(implode('; ', $notes)).'.' : ' Pengajuan yang sedang menunggu sudah mengikuti alur ini.'));
    }

    /** @return array<string, array<string, string>> group => actor => label */
    private function actors(): array
    {
        return [
            'Mengikuti karyawan' => ['manager' => 'Atasan langsung', 'manager_2' => 'Atasan dari atasan'],
            'Siapa pun dengan role' => Role::orderBy('id')->where('name', '!=', 'Karyawan')->pluck('name')->mapWithKeys(fn (string $name) => ["role:{$name}" => $name])->all(),
            'Orang tertentu' => User::orderBy('name')->get(['id', 'name', 'username'])->mapWithKeys(fn (User $user) => ["user:{$user->id}" => "{$user->name} ({$user->username})"])->all(),
        ];
    }
}
