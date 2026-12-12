@php
    use App\Services\ProjectFinance;
    use App\Services\ProjectRab;

    $user = auth()->user();
    $canRequest = $user->can('project.funds.request') && in_array($project->status, \App\Models\Project::OPEN, true);
    $canDecide = $user->can('project.funds.approve');
    $formatDate = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y') : '—';
    $openForm = $errors->any() ? old('_form') : null;
    $total = fn (string $status) => (int) ($fundTotals[$status]->amount ?? 0);
    $count = fn (string $status) => (int) ($fundTotals[$status]->total ?? 0);
    $tone = ['submitted' => 'bg-amber-soft text-amber-ink', 'approved' => 'bg-fiber-soft text-fiber-ink', 'rejected' => 'bg-mist text-muted', 'disbursed' => 'bg-ok-soft text-ok'];
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan dana">
    <x-stat label="Menunggu persetujuan" icon="list" prefix="Rp" :value="$total('submitted')" :href="route('project.show', [$project, 'tab' => 'funds', 'status' => 'submitted'])" :order="0" :alert="$count('submitted') > 0">{{ $count('submitted') }} pengajuan</x-stat>
    <x-stat label="Menunggu pencairan" icon="wallet" prefix="Rp" :value="$total('approved')" :href="route('project.show', [$project, 'tab' => 'funds', 'status' => 'approved'])" :order="1">{{ $count('approved') }} pengajuan disetujui</x-stat>
    <x-stat label="Sudah dicairkan" icon="check" prefix="Rp" :value="$total('disbursed')" :href="route('project.show', [$project, 'tab' => 'funds', 'status' => 'disbursed'])" :order="2">{{ $count('disbursed') }} pengajuan</x-stat>
    <x-stat label="Pagu project" icon="scale" prefix="Rp" :value="(int) $project->budget" :order="3">{{ $project->budget ? round(100 * $total('disbursed') / $project->budget).'% sudah dicairkan' : 'Pagu belum diisi' }}</x-stat>
</section>

@error('fund')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror

<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Pengajuan dana project</h2>
            <p class="text-xs text-muted">Tim mengajukan, pengelola project menyetujui, lalu Accounting mencairkan dan jurnalnya tercatat di buku besar project ini.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('project.show', $project) }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="funds">
                <label class="sr-only" for="fund_status">Status</label>
                <select id="fund_status" name="status" class="input input-sm" onchange="this.form.requestSubmit()">
                    <option value="">Semua status</option>
                    @foreach (ProjectFinance::FUND_STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected($fundStatus === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
            @if ($canRequest)
                <button type="button" class="btn btn-primary" data-open="fund-dialog"><x-icon name="plus" class="size-4" />Ajukan dana</button>
            @endif
        </div>
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Pengajuan</th><th>Keperluan</th><th class="text-right">Nominal</th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
        <tbody>
            @forelse ($fundRequests as $fund)
                <tr>
                    <td class="whitespace-nowrap"><span class="num font-semibold">{{ $fund->number }}</span><span class="block text-xs text-muted">{{ $formatDate($fund->requested_on) }} · {{ $fund->requester ?? '—' }}</span></td>
                    <td class="min-w-56">{{ $fund->purpose }}<span class="block text-xs text-muted">{{ ProjectRab::CATEGORIES[$fund->category] ?? $fund->category }}@if ($fund->needed_on) · dibutuhkan {{ $formatDate($fund->needed_on) }}@endif</span></td>
                    <td class="num text-right font-semibold whitespace-nowrap">{{ $money($fund->amount) }}</td>
                    <td class="min-w-40">
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap {{ $tone[$fund->status] ?? '' }}">{{ ProjectFinance::FUND_STATUSES[$fund->status] ?? $fund->status }}</span>
                        @if ($fund->decider)<span class="mt-1 block text-xs text-muted">{{ $fund->decider }}@if ($fund->decision_note) · {{ $fund->decision_note }}@endif</span>@endif
                        @if ($fund->disbursed_on)<span class="block text-xs text-muted">Cair {{ $formatDate($fund->disbursed_on) }}</span>@endif
                    </td>
                    <td class="text-right whitespace-nowrap">
                        @if ($fund->status === 'submitted' && $canDecide)
                            <button type="button" class="btn" data-open="decide-dialog" data-action="{{ route('project.funds.decide', [$project, $fund->id]) }}"
                                data-fill="{{ json_encode(['fund_id' => $fund->id, 'heading' => $fund->number.' · '.$money($fund->amount).' · '.$fund->purpose, 'decision' => 'approved', 'decision_note' => '']) }}">Putuskan</button>
                        @elseif ($fund->status === 'approved' && $canDisburse)
                            <button type="button" class="btn btn-primary" data-open="disburse-dialog" data-action="{{ route('project.funds.disburse', [$project, $fund->id]) }}"
                                data-fill="{{ json_encode(['fund_id' => $fund->id, 'heading' => $fund->number.' · '.$money($fund->amount).' · '.$fund->purpose, 'debit_account_id' => $defaultDebitAccounts[ProjectRab::DEFAULT_ACCOUNTS[$fund->category] ?? ''] ?? '']) }}"><x-icon name="wallet" class="size-4" />Cairkan</button>
                        @endif
                        @if (in_array($fund->status, ['submitted', 'rejected'], true) && ((int) $fund->requested_by === $user->id || $canDecide))
                            <form method="POST" action="{{ route('project.funds.destroy', [$project, $fund->id]) }}" class="inline" data-confirm="Hapus pengajuan {{ $fund->number }}?">
                                @csrf @method('DELETE')
                                <button class="btn-icon" aria-label="Hapus {{ $fund->number }}"><x-icon name="trash" class="size-4" /></button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8! text-center text-muted">{{ $fundStatus ? 'Tidak ada pengajuan dengan status ini.' : 'Belum ada pengajuan dana untuk project ini.' }}</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if ($fundRequests->hasPages())<div class="border-t border-line-2 p-4">{{ $fundRequests->links() }}</div>@endif
</section>

@if ($canRequest)
    <dialog id="fund-dialog" class="box max-w-xl" aria-label="Ajukan dana project" @if ($openForm === 'fund') data-autoopen @endif>
        <form method="POST" action="{{ route('project.funds.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="fund">
            <h2 class="text-base font-bold">Ajukan dana project</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="category" label="Kategori biaya"><x-select name="category" :options="ProjectRab::CATEGORIES" value="material" required /></x-field>
                <x-field name="amount" label="Nominal (Rp)"><x-money name="amount" maxlength="15" required /></x-field>
                <x-field name="purpose" label="Keperluan" class="sm:col-span-2"><x-input name="purpose" maxlength="255" placeholder="Sewa crane tanam tiang cluster A" required /></x-field>
                <x-field name="needed_on" label="Dibutuhkan tanggal" optional><x-input name="needed_on" type="date" :min="today()->toDateString()" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Kirim pengajuan</button></div>
        </form>
    </dialog>
@endif

@if ($canDecide)
    <dialog id="decide-dialog" class="box" aria-label="Putuskan pengajuan dana" @if ($openForm === 'decide') data-autoopen @endif>
        <form method="POST" action="{{ old('fund_id') ? route('project.funds.decide', [$project, (int) old('fund_id')]) : '#' }}" class="p-4">
            @csrf @method('PUT')
            <input type="hidden" name="_form" value="decide">
            <input type="hidden" name="fund_id" value="{{ old('fund_id') }}">
            <h2 class="text-base font-bold">Putuskan pengajuan dana</h2>
            <p class="text-sm text-muted" data-text="heading"></p>
            <div class="mt-4 grid gap-4">
                <fieldset class="flex flex-wrap gap-4 text-sm">
                    <legend class="label">Keputusan</legend>
                    <label class="inline-flex items-center gap-1.5"><input type="radio" name="decision" value="approved" @checked(old('decision', 'approved') === 'approved')>Setujui</label>
                    <label class="inline-flex items-center gap-1.5"><input type="radio" name="decision" value="rejected" @checked(old('decision') === 'rejected')>Tolak</label>
                </fieldset>
                <x-field name="decision_note" label="Catatan" optional hint="Wajib bila menolak."><x-input name="decision_note" maxlength="255" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan keputusan</button></div>
        </form>
    </dialog>
@endif

@if ($canDisburse)
    <dialog id="disburse-dialog" class="box" aria-label="Cairkan dana project" @if ($openForm === 'disburse') data-autoopen @endif>
        <form method="POST" action="{{ old('fund_id') ? route('project.funds.disburse', [$project, (int) old('fund_id')]) : '#' }}" class="p-4" data-confirm="Posting jurnal pencairan dana ke Accounting?">
            @csrf @method('PUT')
            <input type="hidden" name="_form" value="disburse">
            <input type="hidden" name="fund_id" value="{{ old('fund_id') }}">
            <h2 class="text-base font-bold">Cairkan dana</h2>
            <p class="text-sm text-muted" data-text="heading"></p>
            <div class="mt-4 grid gap-4">
                <x-field name="disbursed_on" label="Tanggal cair"><x-input name="disbursed_on" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                <x-field name="cash_account_id" label="Dibayar dari"><x-select name="cash_account_id" :options="$cashAccounts" :value="array_key_first($cashAccounts)" required /></x-field>
                <x-field name="debit_account_id" label="Akun pembebanan" hint="Akun beban sesuai kategori, atau akun uang muka bila dana masih harus dipertanggungjawabkan.">
                    <x-select name="debit_account_id" :options="$debitAccounts" empty="Pilih akun" required />
                </x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="wallet" class="size-4" />Cairkan & posting</button></div>
        </form>
    </dialog>
@endif
