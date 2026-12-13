@php
    use App\Http\Controllers\ProjectRateController;
    use App\Services\ProjectOrders;

    $model = ProjectOrders::billingModel($project);
    $showAmounts = auth()->user()->can('project.amounts.view');
    $rupiah = fn ($value) => $value === null ? '—' : ($showAmounts ? 'Rp'.number_format((int) $value, 0, ',', '.') : 'Rp •••');
    $canRates = auth()->user()->can('project.rates.manage');
    $blankRate = ['_method' => 'POST', 'rate_id' => '', 'code' => '', 'name' => '', 'kind' => match ($workflow) { 'maintenance' => 'ticket', 'dismantle' => 'dismantle', default => 'install' },
        'price' => '', 'failed_price' => '', 'response_hours' => '', 'resolution_hours' => '', 'penalty_amount' => '', 'device_penalty' => '', 'is_active' => 1, 'required_photos[]' => [], 'heading' => 'Tambah tarif'];
@endphp
<div class="grid gap-4 p-4 lg:grid-cols-[22rem_minmax(0,1fr)]">
    <section class="rounded-md p-4 ring-1 ring-line-2">
        <h3 class="text-[13px] font-bold">Model penagihan</h3>
        <p class="mt-1 text-xs text-muted">Menu Penagihan menghitung tagihan dengan rumus model ini.</p>
        @if ($canRates)
            <form method="POST" action="{{ route('project.billing-terms.update', $project) }}" class="mt-3 grid gap-3">
                @csrf @method('PUT')
                <x-field name="billing_model" label="Model"><x-select name="billing_model" :options="ProjectOrders::BILLING_MODELS" :value="$model" required /></x-field>
                <x-field name="flat_rate" label="Tarif per pelanggan aktif / bulan" hint="Untuk model flat, misalnya 7.000." optional><x-input name="flat_rate" inputmode="numeric" :value="$project->flat_rate ? number_format($project->flat_rate, 0, ',', '.') : ''" class="num" data-money /></x-field>
                <div class="grid grid-cols-2 gap-3">
                    <x-field name="cutoff_day" label="Tanggal cut-off" optional><x-input name="cutoff_day" type="number" min="1" max="31" :value="$project->cutoff_day" /></x-field>
                    <x-field name="payment_days" label="Jatuh tempo (hari)" optional><x-input name="payment_days" type="number" min="1" max="365" :value="$project->payment_days" /></x-field>
                    <x-field name="sla_target_percent" label="Target SLA (%)" optional><x-input name="sla_target_percent" inputmode="decimal" :value="$project->sla_target_percent" /></x-field>
                    <x-field name="reject_deduction" label="WO dipotong / reject" hint="Untuk fee teknisi. Kosong = 1." optional><x-input name="reject_deduction" type="number" min="0" max="10" :value="$project->reject_deduction" /></x-field>
                </div>
                <button class="btn btn-primary justify-center"><x-icon name="check" class="size-4" />Simpan model</button>
            </form>
        @else
            <dl class="mt-3 grid gap-2 text-sm">
                <div><dt class="text-xs text-muted">Model</dt><dd class="font-semibold">{{ ProjectOrders::BILLING_MODELS[$model] }}</dd></div>
                @if ($project->flat_rate)<div><dt class="text-xs text-muted">Tarif per pelanggan aktif</dt><dd class="num">{{ $rupiah($project->flat_rate) }}</dd></div>@endif
                <div><dt class="text-xs text-muted">Cut-off</dt><dd>{{ $project->cutoff_day ? 'Tanggal '.$project->cutoff_day : '—' }}</dd></div>
            </dl>
        @endif
    </section>

    <section class="min-w-0 rounded-md ring-1 ring-line-2">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-2 px-4 py-3">
            <div><h3 class="text-[13px] font-bold">Tarif per jenis WO / tiket</h3><p class="text-xs text-muted">Harga satuan, SLA respons dan penyelesaian, denda, dan foto wajib untuk QC evidence.</p></div>
            @if ($canRates)
                <button type="button" class="btn btn-primary" data-open="rate-dialog" data-action="{{ route('project.rates.store', $project) }}" data-fill="{{ json_encode($blankRate) }}"><x-icon name="plus" class="size-4" />Tambah tarif</button>
            @endif
        </div>
        @error('rate')<p role="alert" class="border-b border-line-2 px-4 py-2 text-sm text-danger">{{ $message }}</p>@enderror
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Jenis</th><th class="text-right">Harga</th><th>SLA</th><th class="text-right">Denda</th><th>Status</th>@if ($canRates)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
            <tbody>
                @forelse ($rates as $rate)
                    <tr @class(['text-muted' => ! $rate->is_active])>
                        <td><span class="font-semibold">{{ $rate->name }}</span><span class="num block text-xs text-muted">{{ $rate->code }} · {{ ProjectOrders::RATE_KINDS[$rate->kind] ?? $rate->kind }}</span></td>
                        <td class="num text-right whitespace-nowrap">{{ $rupiah($rate->price) }}@if ($rate->failed_price !== null)<span class="block text-xs text-muted">Gagal {{ $rupiah($rate->failed_price) }}</span>@endif</td>
                        <td class="whitespace-nowrap text-sm">{{ $rate->response_hours ? 'Respons '.$rate->response_hours.' jam' : '' }}@if ($rate->resolution_hours)<span class="block">Selesai {{ $rate->resolution_hours }} jam</span>@endif @if (! $rate->response_hours && ! $rate->resolution_hours)—@endif</td>
                        <td class="num text-right whitespace-nowrap">{{ $rupiah($rate->penalty_amount) }}@if ($rate->device_penalty)<span class="block text-xs text-muted">Perangkat {{ $rupiah($rate->device_penalty) }}</span>@endif</td>
                        <td>{{ $rate->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                        @if ($canRates)
                            <td>
                                <div class="flex justify-end gap-1">
                                    <button type="button" class="btn-icon" aria-label="Ubah {{ $rate->name }}" data-open="rate-dialog" data-action="{{ route('project.rates.update', [$project, $rate->id]) }}"
                                        data-fill="{{ json_encode(['_method' => 'PUT', 'rate_id' => $rate->id, 'code' => $rate->code, 'name' => $rate->name, 'kind' => $rate->kind, 'price' => number_format($rate->price, 0, ',', '.'), 'failed_price' => $rate->failed_price === null ? '' : number_format($rate->failed_price, 0, ',', '.'), 'response_hours' => $rate->response_hours, 'resolution_hours' => $rate->resolution_hours, 'penalty_amount' => $rate->penalty_amount === null ? '' : number_format($rate->penalty_amount, 0, ',', '.'), 'device_penalty' => $rate->device_penalty === null ? '' : number_format($rate->device_penalty, 0, ',', '.'), 'is_active' => (int) $rate->is_active, 'required_photos[]' => json_decode($rate->required_photos ?? '[]', true) ?: [], 'heading' => 'Ubah '.$rate->name]) }}"><x-icon name="edit" class="size-4" /></button>
                                    <form method="POST" action="{{ route('project.rates.destroy', [$project, $rate->id]) }}" data-confirm="Hapus tarif {{ $rate->name }}?">@csrf @method('DELETE')<button class="btn-icon" aria-label="Hapus {{ $rate->name }}"><x-icon name="trash" class="size-4" /></button></form>
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8! text-center text-muted">Belum ada tarif.@if (ProjectRateController::suggestions($workflow)) Contoh: {{ collect(ProjectRateController::suggestions($workflow))->pluck(1)->implode(', ') }}.@endif</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
</div>

@if ($canRates)
    <dialog id="rate-dialog" class="box max-w-xl" aria-label="Tarif" @if ($errors->any() && old('_form') === 'rate') data-autoopen @endif>
        <form method="POST" action="{{ old('rate_id') ? route('project.rates.update', [$project, (int) old('rate_id')]) : route('project.rates.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="rate"><input type="hidden" name="_method" value="{{ old('rate_id') ? 'PUT' : 'POST' }}"><input type="hidden" name="rate_id" value="{{ old('rate_id') }}">
            <h2 class="text-base font-bold" data-text="heading">Tambah tarif</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="code" label="Kode"><x-input name="code" maxlength="30" class="uppercase" placeholder="PSB-1P" required /></x-field>
                <x-field name="kind" label="Kategori"><x-select name="kind" :options="ProjectOrders::RATE_KINDS" required /></x-field>
                <x-field name="name" label="Jenis WO / tiket" class="sm:col-span-2"><x-input name="name" maxlength="120" placeholder="Pasang baru 1P" required /></x-field>
                <x-field name="price" label="Harga satuan (Rp)"><x-input name="price" inputmode="numeric" class="num" data-money required /></x-field>
                <x-field name="failed_price" label="Tarif gagal (Rp)" hint="Dismantle gagal ditarik." optional><x-input name="failed_price" inputmode="numeric" class="num" data-money /></x-field>
                <x-field name="response_hours" label="SLA respons (jam)" optional><x-input name="response_hours" type="number" min="1" max="2000" /></x-field>
                <x-field name="resolution_hours" label="SLA selesai (jam)" optional><x-input name="resolution_hours" type="number" min="1" max="2000" /></x-field>
                <x-field name="penalty_amount" label="Denda lewat SLA (Rp)" optional><x-input name="penalty_amount" inputmode="numeric" class="num" data-money /></x-field>
                <x-field name="device_penalty" label="Penalti perangkat tidak kembali (Rp)" optional><x-input name="device_penalty" inputmode="numeric" class="num" data-money /></x-field>
                <fieldset class="sm:col-span-2"><legend class="text-[13px] font-semibold">Foto wajib untuk QC</legend><p class="text-xs text-muted">Kosongkan untuk memakai foto standar kategorinya.</p>
                    <div class="mt-2 grid grid-cols-2 gap-1.5 text-sm">
                        @foreach (ProjectOrders::PHOTO_KINDS as $kind => $label)
                            <label class="flex items-center gap-2"><input type="checkbox" name="required_photos[]" value="{{ $kind }}" @checked(in_array($kind, old('required_photos', []), true))>{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <x-field name="is_active" label="Status"><x-select name="is_active" :options="[1 => 'Aktif', 0 => 'Nonaktif']" value="1" required /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan tarif</button></div>
        </form>
    </dialog>
@endif
