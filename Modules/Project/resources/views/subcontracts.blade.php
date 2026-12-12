@php
    use App\Services\ProjectFinance;

    $canManage = auth()->user()->can('project.manage');
    $showBills = $termInvoices !== null;
    $subcontractErrors = $errors->any() && old('_form') === 'subcontract';
    $blankSubcontract = ['_method' => 'POST', 'subcontract_id' => '', 'number' => '', 'vendor' => '', 'scope' => '', 'signed_on' => today()->toDateString(), 'value' => '', 'retention_percent' => '0', 'status' => 'active', 'heading' => 'Tambah kontrak subkon'];
@endphp
<section id="subkon" class="panel mb-4 scroll-mt-16">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Subkon & mandor</h2>
            <p class="text-xs text-muted">Kontrak pekerjaan yang diserahkan ke subkontraktor atau mandor. {{ $showBills ? 'Tagihan dan pembayarannya dibaca dari Accounts Payable.' : '' }}</p>
        </div>
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="subcontract-dialog" data-action="{{ route('project.subcontracts.store', $project) }}" data-fill="{{ json_encode($blankSubcontract) }}"><x-icon name="plus" class="size-4" />Tambah subkon</button>
        @endif
    </div>
    @error('subcontract')<p role="alert" class="border-b border-line-2 px-4 py-2.5 text-sm text-danger">{{ $message }}</p>@enderror
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Subkon / mandor</th><th>Lingkup</th><th class="text-right">Nilai kontrak</th>@if ($showBills)<th class="text-right">Ditagih</th><th class="text-right">Dibayar</th><th class="text-right">Sisa kontrak</th>@endif<th><span class="sr-only">Aksi</span></th></tr></thead>
        <tbody>
            @forelse ($subcontracts as $subcontract)
                <tr>
                    <td class="min-w-44">
                        <span class="font-semibold">{{ $subcontract->vendor }}</span>
                        <span class="num block text-xs text-muted">{{ $subcontract->number }} · {{ \Carbon\CarbonImmutable::parse($subcontract->signed_on)->translatedFormat('j M Y') }}</span>
                        @if ($subcontract->status === 'closed')<span class="mt-1 inline-block rounded-full bg-mist px-2 py-0.5 text-xs font-semibold text-muted">Selesai</span>@endif
                    </td>
                    <td class="min-w-52 text-sm">{{ $subcontract->scope }}@if ((float) $subcontract->retention_percent > 0)<span class="block text-xs text-muted">Retensi {{ rtrim(rtrim(number_format((float) $subcontract->retention_percent, 2, ',', '.'), '0'), ',') }}% · {{ $money($subcontract->retention) }}</span>@endif</td>
                    <td class="num text-right whitespace-nowrap">{{ $money($subcontract->value) }}</td>
                    @if ($showBills)
                        <td class="num text-right whitespace-nowrap">{{ $money($subcontract->billed) }}<span class="block text-xs text-muted">{{ $subcontract->bills->count() }} tagihan</span></td>
                        <td class="num text-right whitespace-nowrap">{{ $money($subcontract->paid) }}@if ($subcontract->outstanding > 0)<span class="block text-xs text-amber-ink">Utang {{ $money($subcontract->outstanding) }}</span>@endif</td>
                        <td @class(['num text-right whitespace-nowrap', 'font-semibold text-danger' => $subcontract->billed > $subcontract->value])>{{ $money($subcontract->value - $subcontract->billed) }}</td>
                    @endif
                    <td class="text-right whitespace-nowrap">
                        @if ($canInvoice && $subcontract->status === 'active')
                            <a class="btn" href="{{ route('accounting.create', ['payables', 'subcontract' => $subcontract->id]) }}"><x-icon name="plus" class="size-4" />Catat tagihan</a>
                        @endif
                        @if ($canManage)
                            <button type="button" class="btn-icon" aria-label="Ubah {{ $subcontract->vendor }}" data-open="subcontract-dialog" data-action="{{ route('project.subcontracts.update', [$project, $subcontract->id]) }}"
                                data-fill="{{ json_encode(['_method' => 'PUT', 'subcontract_id' => $subcontract->id, 'number' => $subcontract->number, 'vendor' => $subcontract->vendor, 'scope' => $subcontract->scope, 'signed_on' => $subcontract->signed_on, 'value' => number_format((int) $subcontract->value, 0, ',', '.'), 'retention_percent' => (float) $subcontract->retention_percent, 'status' => $subcontract->status, 'heading' => 'Ubah '.$subcontract->vendor]) }}"><x-icon name="edit" class="size-4" /></button>
                            @if ($subcontract->bills->isEmpty())
                                <form method="POST" action="{{ route('project.subcontracts.destroy', [$project, $subcontract->id]) }}" class="inline" data-confirm="Hapus kontrak {{ $subcontract->vendor }}?">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon" aria-label="Hapus {{ $subcontract->vendor }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ $showBills ? 7 : 4 }}" class="py-8! text-center text-muted">Belum ada kontrak subkon atau mandor.</td></tr>
            @endforelse
        </tbody>
        @if ($subcontracts->isNotEmpty() && $showBills)
            <tfoot><tr class="font-semibold">
                <td colspan="2">Total</td>
                <td class="num text-right whitespace-nowrap">{{ $money($subcontracts->sum('value')) }}</td>
                <td class="num text-right whitespace-nowrap">{{ $money($subcontracts->sum('billed')) }}</td>
                <td class="num text-right whitespace-nowrap">{{ $money($subcontracts->sum('paid')) }}</td>
                <td class="num text-right whitespace-nowrap">{{ $money($subcontracts->sum('value') - $subcontracts->sum('billed')) }}</td>
                <td></td>
            </tr></tfoot>
        @endif
    </table></div>
</section>

@if ($canManage)
    <dialog id="subcontract-dialog" class="box max-w-xl" aria-label="Kontrak subkon" @if ($subcontractErrors) data-autoopen @endif>
        <form method="POST" action="{{ old('subcontract_id') ? route('project.subcontracts.update', [$project, (int) old('subcontract_id')]) : route('project.subcontracts.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="subcontract">
            <input type="hidden" name="_method" value="{{ old('_method', 'POST') }}">
            <input type="hidden" name="subcontract_id" value="{{ old('subcontract_id') }}">
            <h2 class="text-base font-bold" data-text="heading">{{ old('_method') === 'PUT' ? 'Ubah kontrak subkon' : 'Tambah kontrak subkon' }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="vendor" label="Subkon / mandor" class="sm:col-span-2"><x-input name="vendor" maxlength="150" placeholder="CV Mitra Fiber / Pak Joko" required /></x-field>
                <x-field name="number" label="Nomor kontrak" input-id="subcontract_number"><input id="subcontract_number" name="number" class="input" maxlength="60" value="{{ $subcontractErrors ? old('number') : '' }}" required></x-field>
                <x-field name="signed_on" label="Tanggal" input-id="subcontract_signed_on"><input id="subcontract_signed_on" name="signed_on" type="date" class="input" value="{{ $subcontractErrors ? old('signed_on') : today()->toDateString() }}" required></x-field>
                <x-field name="scope" label="Lingkup pekerjaan" class="sm:col-span-2"><x-input name="scope" maxlength="255" placeholder="Tarik kabel feeder dan tanam tiang cluster A" required /></x-field>
                <x-field name="value" label="Nilai kontrak (Rp)" input-id="subcontract_value"><x-money name="value" id="subcontract_value" maxlength="15" required /></x-field>
                <x-field name="retention_percent" label="Retensi" input-id="subcontract_retention"><div class="relative"><input id="subcontract_retention" name="retention_percent" type="number" min="0" max="100" step="0.01" required value="{{ $subcontractErrors ? old('retention_percent') : 0 }}" class="input num pr-9"><span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted">%</span></div></x-field>
                <x-field name="status" label="Status" input-id="subcontract_status"><x-select name="status" id="subcontract_status" :options="ProjectFinance::SUBCONTRACT_STATUSES" value="active" required /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button></div>
        </form>
    </dialog>
@endif
