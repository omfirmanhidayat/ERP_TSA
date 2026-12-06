@php
    use App\Services\PaidPermits;
    $kind = old('kind', 'permit');
    $editing = old('type_id');
    $add = fn (string $kind) => json_encode(['_method' => 'POST', 'type_id' => '', 'heading' => $kind === 'permit' ? 'Tambah jenis izin' : 'Tambah jenis cuti', 'name' => '', 'pay' => 'unpaid', 'max_paid_days' => 2, 'paid_period' => 'request', 'is_paid' => true, 'annual_quota_days' => '', 'requires_attachment' => false, 'is_active' => true]);
    $edit = fn (object $type) => json_encode([
        '_method' => 'PUT', 'type_id' => $type->id, 'heading' => 'Ubah '.$type->name, 'name' => $type->name, 'is_paid' => (bool) $type->is_paid,
        'pay' => ! $type->is_paid ? 'unpaid' : (($type->max_paid_days ?? null) === null ? 'unlimited' : 'limited'), 'max_paid_days' => $type->max_paid_days ?? 2, 'paid_period' => $type->paid_period ?? 'request',
        'annual_quota_days' => isset($type->annual_quota_days) ? (float) $type->annual_quota_days : '', 'requires_attachment' => (bool) $type->requires_attachment, 'is_active' => (bool) $type->is_active,
    ]);
@endphp
<x-layouts.app title="Jenis izin dan cuti">
    <x-page-head title="Jenis izin dan cuti" meta="Aturan bayarnya langsung dipakai saat gaji dihitung. Gaji yang sudah disetujui tidak berubah." />
    <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <section class="panel min-w-0">
            <div class="panel-head"><h2 class="panel-title">Izin</h2><button type="button" class="btn" data-open="permit-type" data-action="{{ route('hris.request-types.store', 'permit') }}" data-fill="{{ $add('permit') }}"><x-icon name="plus" class="size-4" />Tambah izin</button></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Jenis izin</th><th>Gaji</th><th>Lampiran</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                    <tbody>
                        @foreach ($permits as $type)
                            <tr @class(['text-muted' => ! $type->is_active])>
                                <td><b>{{ $type->name }}</b>@unless ($type->is_active)<span class="block text-xs">Tidak dipakai</span>@endunless</td>
                                <td>{{ $type->rule }}</td>
                                <td>{{ $type->requires_attachment ? 'Wajib' : '–' }}</td>
                                <td class="text-right"><button type="button" class="link" data-open="permit-type" data-action="{{ route('hris.request-types.update', ['permit', $type->id]) }}" data-fill="{{ $edit($type) }}">Ubah</button>@can('hris.settings.delete')<form method="POST" action="{{ route('hris.request-types.destroy', ['permit', $type->id]) }}" class="ml-1 inline-flex align-middle" data-confirm="Hapus {{ $type->name }}? Tindakan ini tidak bisa dibatalkan.">@csrf @method('DELETE')<button class="btn-icon border-transparent text-muted hover:text-danger" aria-label="Hapus {{ $type->name }}"><x-icon name="trash" class="size-4" /></button></form>@endcan</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <section class="panel min-w-0">
            <div class="panel-head"><h2 class="panel-title">Cuti</h2><button type="button" class="btn" data-open="leave-type" data-action="{{ route('hris.request-types.store', 'leave') }}" data-fill="{{ $add('leave') }}"><x-icon name="plus" class="size-4" />Tambah cuti</button></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Jenis cuti</th><th>Jatah setahun</th><th>Gaji</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                    <tbody>
                        @foreach ($leaves as $type)
                            <tr @class(['text-muted' => ! $type->is_active])>
                                <td><b>{{ $type->name }}</b>@if ($type->requires_attachment || ! $type->is_active)<span class="block text-xs text-muted">{{ $type->is_active ? 'Wajib lampiran' : 'Tidak dipakai' }}</span>@endif</td>
                                <td class="num whitespace-nowrap">{{ $type->annual_quota_days ? (float) $type->annual_quota_days.' hari' : 'Tanpa batas' }}</td>
                                <td>{{ $type->is_paid ? 'Dibayar' : 'Tidak dibayar' }}</td>
                                <td class="text-right"><button type="button" class="link" data-open="leave-type" data-action="{{ route('hris.request-types.update', ['leave', $type->id]) }}" data-fill="{{ $edit($type) }}">Ubah</button>@can('hris.settings.delete')<form method="POST" action="{{ route('hris.request-types.destroy', ['leave', $type->id]) }}" class="ml-1 inline-flex align-middle" data-confirm="Hapus {{ $type->name }}? Tindakan ini tidak bisa dibatalkan.">@csrf @method('DELETE')<button class="btn-icon border-transparent text-muted hover:text-danger" aria-label="Hapus {{ $type->name }}"><x-icon name="trash" class="size-4" /></button></form>@endcan</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <p class="mt-4 max-w-3xl text-[13px] leading-relaxed text-muted">Izin sakit, menikah, kelahiran, khitanan atau baptis, dan kematian keluarga wajib dibayar menurut Pasal 93 UU 13/2003. Jumlah hari bawaan mengikuti pasal itu dan boleh dinaikkan. Sakit lebih dari empat bulan dibayar bertahap turun, dan itu belum dihitung otomatis.</p>

    @foreach (['permit' => 'jenis izin', 'leave' => 'jenis cuti'] as $form => $text)
        @php
            $restoring = $errors->any() && ! $errors->has('delete') && $kind === $form;
            $pay = $restoring ? old('pay') : 'unpaid';
        @endphp
        <dialog id="{{ $form }}-type" class="box" aria-label="{{ ucfirst($text) }}" @if ($restoring) data-autoopen @endif>
            <form method="POST" action="{{ $restoring && $editing ? route('hris.request-types.update', [$form, $editing]) : route('hris.request-types.store', $form) }}" class="p-4">
                @csrf
                <input type="hidden" name="_method" value="{{ $restoring && $editing ? 'PUT' : 'POST' }}">
                <input type="hidden" name="kind" value="{{ $form }}">
                <input type="hidden" name="type_id" value="{{ $restoring ? $editing : '' }}">
                <h2 class="text-base font-bold" data-text="heading">{{ $restoring && $editing ? 'Ubah' : 'Tambah' }} {{ $text }}</h2>
                <div class="mt-4 grid gap-3">
                    <div>
                        <label class="label" for="{{ $form }}-name">Nama</label>
                        <input id="{{ $form }}-name" name="name" class="input" required maxlength="100" value="{{ $restoring ? old('name') : '' }}">
                        @if ($restoring && $errors->has('name'))<p class="error">{{ $errors->first('name') }}</p>@endif
                    </div>
                    @if ($form === 'permit')
                        <fieldset>
                            <legend class="label">Gaji selama izin</legend>
                            <div class="grid gap-2 text-[13px]">
                                @foreach (['unpaid' => 'Tidak dibayar', 'limited' => 'Dibayar sampai batas hari', 'unlimited' => 'Dibayar tanpa batas hari'] as $value => $name)
                                    <label class="flex items-center gap-2"><input type="radio" class="check rounded-full!" name="pay" value="{{ $value }}" @checked($pay === $value)>{{ $name }}</label>
                                @endforeach
                            </div>
                            <div class="mt-3 hidden items-center gap-2 text-[13px] in-[form:has([value=limited]:checked)]:flex">
                                <label for="max_paid_days">Paling banyak</label>
                                <input id="max_paid_days" name="max_paid_days" type="number" min="1" max="366" class="input w-20" value="{{ $restoring ? old('max_paid_days') : 2 }}">
                                <span>hari</span>
                                <select name="paid_period" class="input w-auto" aria-label="Dihitung per">@foreach (PaidPermits::PERIODS as $value => $name)<option value="{{ $value }}" @selected($restoring && old('paid_period') === $value)>{{ $name }}</option>@endforeach</select>
                            </div>
                            @if ($restoring && $errors->has('max_paid_days'))<p class="error">{{ $errors->first('max_paid_days') }}</p>@endif
                        </fieldset>
                    @else
                        <div>
                            <label class="label" for="annual_quota_days">Jatah setahun <span class="font-normal text-muted">(opsional)</span></label>
                            <div class="flex items-center gap-2 text-[13px]"><input id="annual_quota_days" name="annual_quota_days" type="number" min="1" max="366" class="input w-24" value="{{ $restoring ? old('annual_quota_days') : '' }}"> hari kerja</div>
                            <p class="hint">Kosongkan bila tidak dibatasi.</p>
                        </div>
                        <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" class="check" name="is_paid" value="1" @checked(! $restoring || old('is_paid'))> Gaji tetap dibayar</label>
                    @endif
                    <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" class="check" name="requires_attachment" value="1" @checked($restoring && old('requires_attachment'))> Wajib melampirkan bukti, misalnya surat dokter</label>
                    <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(! $restoring || old('is_active'))> Bisa dipilih karyawan</label>
                </div>
                <div class="mt-5 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan</button></div>
            </form>
        </dialog>
    @endforeach
</x-layouts.app>
