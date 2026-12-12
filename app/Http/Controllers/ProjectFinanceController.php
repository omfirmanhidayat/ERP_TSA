<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\AccountingLedger;
use App\Services\ProjectFinance;
use App\Services\ProjectRab;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Subcontractor and foreman contracts of a project, and fund requests that the project approves and Accounting
 * disburses. Bills and the disbursement journal are Accounting records; this controller only keeps the link.
 */
class ProjectFinanceController extends Controller
{
    public function storeSubcontract(Request $request, Project $project): RedirectResponse
    {
        $data = $this->validatedSubcontract($request, $project);
        try {
            DB::table('project_subcontracts')->insert($data + ['project_id' => $project->id, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['number' => 'Nomor kontrak ini sudah tercatat pada project ini.']);
        }

        return $this->toContracts($project, 'Kontrak subkon disimpan.');
    }

    public function updateSubcontract(Request $request, Project $project, int $subcontract): RedirectResponse
    {
        abort_unless(DB::table('project_subcontracts')->where('project_id', $project->id)->where('id', $subcontract)->exists(), 404);
        $data = $this->validatedSubcontract($request, $project, $subcontract);
        DB::table('project_subcontracts')->where('id', $subcontract)->update($data + ['updated_at' => now()]);

        return $this->toContracts($project, 'Kontrak subkon disimpan.');
    }

    public function destroySubcontract(Project $project, int $subcontract): RedirectResponse
    {
        abort_unless(DB::table('project_subcontracts')->where('project_id', $project->id)->where('id', $subcontract)->exists(), 404);
        if (DB::table('accounting_documents')->where('project_subcontract_id', $subcontract)->exists()) {
            throw ValidationException::withMessages(['subcontract' => 'Kontrak ini sudah memiliki tagihan di Accounting. Tandai selesai alih-alih menghapus.']);
        }
        DB::table('project_subcontracts')->where('id', $subcontract)->delete();

        return $this->toContracts($project, 'Kontrak subkon dihapus.');
    }

    public function storeFund(Request $request, Project $project, ProjectFinance $finance): RedirectResponse
    {
        abort_unless(in_array($project->status, Project::OPEN, true), 403);
        $this->normalizeMoney($request, 'amount');
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(ProjectRab::CATEGORIES))],
            'purpose' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'needed_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], ['needed_on.after_or_equal' => 'Tanggal dibutuhkan tidak boleh sebelum hari ini.'], ['purpose' => 'Keperluan', 'amount' => 'Nominal', 'needed_on' => 'Dibutuhkan']);

        for ($attempt = 1; ; $attempt++) {
            try {
                DB::table('project_fund_requests')->insert($data + [
                    'project_id' => $project->id, 'number' => $finance->nextFundNumber($project), 'requested_on' => today()->toDateString(),
                    'status' => 'submitted', 'requested_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                break;
            } catch (UniqueConstraintViolationException $error) {
                if ($attempt >= 3) {
                    throw $error;
                }
            }
        }

        return $this->toFunds($project, 'Pengajuan dana dikirim untuk disetujui.');
    }

    public function decideFund(Request $request, Project $project, int $fund): RedirectResponse
    {
        $record = $this->fund($project, $fund, ['submitted']);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'decision_note' => ['nullable', 'required_if:decision,rejected', 'string', 'max:255'],
        ], ['decision_note.required_if' => 'Tulis alasan penolakan.'], ['decision_note' => 'Catatan']);
        if ((int) $record->requested_by === $request->user()->id && ! $request->user()->hasRole('Super Admin')) {
            throw ValidationException::withMessages(['fund' => 'Pengajuan Anda sendiri harus disetujui pengelola project lain.']);
        }
        DB::table('project_fund_requests')->where('id', $record->id)->where('status', 'submitted')->update([
            'status' => $data['decision'], 'decision_note' => $data['decision_note'] ?? null,
            'decided_by' => $request->user()->id, 'decided_at' => now(), 'updated_at' => now(),
        ]);

        return $this->toFunds($project, $data['decision'] === 'approved' ? 'Pengajuan dana disetujui dan menunggu pencairan Accounting.' : 'Pengajuan dana ditolak.');
    }

    public function disburseFund(Request $request, Project $project, int $fund, ProjectFinance $finance, AccountingLedger $ledger): RedirectResponse
    {
        abort_unless($finance->linked(), 403);
        $data = $request->validate([
            'disbursed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'cash_account_id' => ['required', 'integer', Rule::exists('accounting_accounts', 'id')->where('is_cash', true)],
            'debit_account_id' => ['required', 'integer', Rule::exists('accounting_accounts', 'id')->where('is_cash', false)->where('is_control', false)->whereIn('type', ['expense', 'asset'])],
        ], [], ['disbursed_on' => 'Tanggal cair', 'cash_account_id' => 'Dibayar dari', 'debit_account_id' => 'Akun pembebanan']);

        DB::transaction(function () use ($request, $project, $fund, $data, $ledger) {
            $record = DB::table('project_fund_requests')->where('project_id', $project->id)->where('id', $fund)->lockForUpdate()->first();
            abort_unless($record, 404);
            if ($record->status !== 'approved') {
                throw ValidationException::withMessages(['fund' => 'Hanya pengajuan yang sudah disetujui yang bisa dicairkan.']);
            }
            if ($data['disbursed_on'] < $record->requested_on) {
                throw ValidationException::withMessages(['disbursed_on' => 'Tanggal cair tidak boleh sebelum tanggal pengajuan.']);
            }
            $journal = $ledger->post([
                'date' => $data['disbursed_on'], 'description' => 'Pencairan '.$record->number.' · '.$project->code.' · '.$record->purpose,
                'project_id' => $project->id, 'cash_flow' => 'operating',
            ], [[(int) $data['debit_account_id'], (int) $record->amount, 0], [(int) $data['cash_account_id'], 0, (int) $record->amount]], 'project_fund', $request->user()->id);
            DB::table('project_fund_requests')->where('id', $record->id)->update([
                'status' => 'disbursed', 'journal_id' => $journal, 'disbursed_on' => $data['disbursed_on'], 'updated_at' => now(),
            ]);
        });

        return $this->toFunds($project, 'Dana dicairkan dan jurnalnya diposting di Accounting.');
    }

    public function destroyFund(Request $request, Project $project, int $fund): RedirectResponse
    {
        $record = $this->fund($project, $fund, ['submitted', 'rejected']);
        abort_unless((int) $record->requested_by === $request->user()->id || $request->user()->can('project.funds.approve'), 403);
        DB::table('project_fund_requests')->where('id', $record->id)->delete();

        return $this->toFunds($project, 'Pengajuan dana dihapus.');
    }

    /** @return array<string, mixed> */
    private function validatedSubcontract(Request $request, Project $project, ?int $ignore = null): array
    {
        $this->normalizeMoney($request, 'value');

        return $request->validate([
            'number' => ['required', 'string', 'max:60', Rule::unique('project_subcontracts')->where('project_id', $project->id)->ignore($ignore)],
            'vendor' => ['required', 'string', 'max:150'],
            'scope' => ['required', 'string', 'max:255'],
            'signed_on' => ['required', 'date_format:Y-m-d'],
            'value' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'retention_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'status' => ['required', Rule::in(array_keys(ProjectFinance::SUBCONTRACT_STATUSES))],
        ], ['number.unique' => 'Nomor kontrak ini sudah tercatat pada project ini.'], [
            'number' => 'Nomor kontrak', 'vendor' => 'Subkon / mandor', 'scope' => 'Lingkup pekerjaan', 'signed_on' => 'Tanggal', 'value' => 'Nilai kontrak', 'retention_percent' => 'Retensi',
        ]);
    }

    /** @param list<string> $statuses */
    private function fund(Project $project, int $fund, array $statuses): object
    {
        $record = DB::table('project_fund_requests')->where('project_id', $project->id)->where('id', $fund)->first();
        abort_unless($record, 404);
        if (! in_array($record->status, $statuses, true)) {
            throw ValidationException::withMessages(['fund' => 'Pengajuan '.$record->number.' sudah '.mb_strtolower(ProjectFinance::FUND_STATUSES[$record->status]).'.']);
        }

        return $record;
    }

    private function normalizeMoney(Request $request, string $field): void
    {
        $value = $request->input($field);
        if (is_string($value) && preg_match('/^\d{1,3}(?:\.\d{3})+$/D', $value)) {
            $request->merge([$field => str_replace('.', '', $value)]);
        }
    }

    private function toContracts(Project $project, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'contract', 'section' => 'subcontracts'])->with('status', $status);
    }

    private function toFunds(Project $project, string $status): RedirectResponse
    {
        return redirect()->route('project.show', [$project, 'tab' => 'funds'])->with('status', $status);
    }
}
