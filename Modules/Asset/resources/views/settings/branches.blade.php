@php
    $canEdit = auth()->user()->can('asset.branches.manage');
    $blank = ['code' => '', 'name' => '', 'city' => '', 'address' => '', 'pic_employee_id' => '', 'phone' => '', 'is_warehouse' => false, 'is_active' => true, 'heading' => 'Tambah cabang'];
    $editing = old('branch_id');
@endphp
<x-layouts.app title="Aset cabang">
    <x-page-head title="Aset cabang" meta="Tempat aset disimpan atau dipakai. Gudang utama menjadi asal barang yang diserahkan ke karyawan.">
        @if ($canEdit)<button type="button" class="btn btn-primary" data-open="branch" data-action="{{ route('asset.branches.store') }}" data-fill="{{ json_encode(['_method' => 'POST', 'branch_id' => ''] + $blank) }}"><x-icon name="plus" class="size-4" />Tambah cabang</button>@endif
    </x-page-head>

    <div class="panel">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Cabang</th><th>Alamat</th><th>Penanggung jawab</th><th class="text-right">Aset</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @forelse ($branches as $branch)
                        <tr @class(['text-muted' => ! $branch->is_active])>
                            <td class="min-w-48"><b>{{ $branch->name }}</b>@if ($branch->is_warehouse)<span class="ml-1.5 rounded bg-fiber-soft px-1.5 py-0.5 text-[11px] font-semibold text-fiber-ink">Gudang</span>@endif<span class="block text-xs text-muted"><span class="num">{{ $branch->code }}</span>{{ $branch->is_active ? '' : ', ditutup' }}</span></td>
                            <td class="min-w-52">{{ $branch->city ?? '–' }}@if ($branch->address)<span class="block text-xs text-muted">{{ $branch->address }}</span>@endif</td>
                            <td class="min-w-40">{{ $branch->pic?->full_name ?? '–' }}@if ($branch->phone)<span class="num block text-xs text-muted">{{ $branch->phone }}</span>@endif</td>
                            <td class="num text-right"><a class="link" href="{{ route('asset.assets.index', ['branch' => $branch->id, 'status' => 'held']) }}">{{ $branch->held_count }}</a></td>
                            <td class="text-right">
                                @if ($canEdit)<button type="button" class="btn" data-open="branch" data-action="{{ route('asset.branches.update', $branch) }}" data-fill="{{ json_encode(['_method' => 'PUT', 'branch_id' => $branch->id, 'heading' => 'Ubah '.$branch->name] + $branch->only(['code', 'name', 'city', 'address', 'pic_employee_id', 'phone', 'is_warehouse', 'is_active'])) }}">Ubah</button>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada cabang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($canEdit)
        <dialog id="branch" class="box" aria-label="Cabang" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ $editing ? route('asset.branches.update', $editing) : route('asset.branches.store') }}" class="p-4">
                @csrf
                <input type="hidden" name="_method" value="{{ $editing ? 'PUT' : 'POST' }}">
                <input type="hidden" name="branch_id" value="{{ $editing }}">
                <h2 class="text-base font-bold" data-text="heading">{{ $editing ? 'Ubah cabang' : 'Tambah cabang' }}</h2>
                <div class="mt-4 grid grid-cols-2 gap-4">
                    <x-field name="name" label="Nama cabang"><x-input name="name" required /></x-field>
                    <x-field name="code" label="Kode"><x-input name="code" required maxlength="20" class="uppercase" /></x-field>
                    <x-field name="city" label="Kota" optional><x-input name="city" /></x-field>
                    <x-field name="phone" label="Telepon" optional><x-input name="phone" maxlength="30" /></x-field>
                    <x-field name="address" label="Alamat" optional class="col-span-2"><x-input name="address" /></x-field>
                    <x-field name="pic_employee_id" label="Penanggung jawab" optional class="col-span-2"><x-select name="pic_employee_id" :options="$employees->mapWithKeys(fn ($employee) => [$employee->id => $employee->full_name.' ('.$employee->employee_number.')'])->all()" empty="Belum ditentukan" /></x-field>
                    <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_warehouse" value="1" @checked(old('is_warehouse'))> Ini gudang aset</label>
                    <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(old('_token') ? old('is_active') : true)> Cabang masih aktif</label>
                    @error('is_active')<p class="error col-span-2">{{ $message }}</p>@enderror
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan cabang</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
