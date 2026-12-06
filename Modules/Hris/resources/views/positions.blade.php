@php
    use App\Models\OrganizationalUnit;
    use App\Models\Position;
    $editing = old('position_id');
    $parentOptions = $positions->mapWithKeys(fn ($position) => [$position->id => $position->name.' · rank '.$position->rank]);
    $unitOptions = $units->where('is_active', true)->pluck('name', 'id');
    $unitFill = fn (?OrganizationalUnit $unit) => json_encode($unit ? [
        '_method' => 'PUT', 'unit_id' => $unit->id, 'heading' => 'Ubah '.$unit->name, 'code' => $unit->code, 'name' => $unit->name, 'unit_type' => $unit->unit_type, 'parent_id' => $unit->parent_id ?? '', 'is_active' => $unit->is_active,
    ] : ['_method' => 'POST', 'unit_id' => '', 'heading' => 'Tambah unit', 'code' => '', 'name' => '', 'unit_type' => 'department', 'parent_id' => '', 'is_active' => true]);
    $rankOptions = collect(range(1, Position::LOWEST_RANK))->mapWithKeys(fn (int $rank) => [$rank => $rank.' · '.Position::rankLabel($rank)]);
    $fill = fn (?Position $position) => json_encode($position ? [
        '_method' => 'PUT', 'position_id' => $position->id, 'heading' => 'Ubah '.$position->name, 'name' => $position->name, 'rank' => $position->rank,
        'sort_order' => $position->sort_order, 'parent_id' => $position->parent_id ?? '', 'organizational_unit_id' => $position->organizational_unit_id ?? '', 'description' => $position->description ?? '', 'is_active' => $position->is_active,
    ] : [
        '_method' => 'POST', 'position_id' => '', 'heading' => 'Tambah jabatan', 'name' => '', 'rank' => 5,
        'sort_order' => ($positions->max('sort_order') ?? 0) + 1, 'parent_id' => '', 'organizational_unit_id' => '', 'description' => '', 'is_active' => true,
    ]);
@endphp
<x-layouts.app title="Jabatan & unit">
    <x-page-head title="Jabatan & unit" meta="Jabatan dipilih saat menambah atau mengubah karyawan; unit karyawan otomatis mengikuti unit jabatannya. Rank 1 paling tinggi. Atasan default dipakai untuk menyarankan atasan langsung dan menyusun struktur organisasi. Jabatan bukan role akses: hak akses tetap diatur di Role & akses.">
        @if ($tab === 'positions')
            @can('report.organization.view')<a href="{{ route('report.ranks') }}" class="btn"><x-icon name="report" class="size-4" />Lihat rank jabatan</a>@endcan
            <button type="button" class="btn btn-primary" data-open="position" data-action="{{ route('hris.positions.store') }}" data-fill="{{ $fill(null) }}"><x-icon name="plus" class="size-4" />Tambah jabatan</button>
        @else
            <button type="button" class="btn btn-primary" data-open="unit" data-action="{{ route('hris.units.store') }}" data-fill="{{ $unitFill(null) }}"><x-icon name="plus" class="size-4" />Tambah unit</button>
        @endif
    </x-page-head>

    <nav class="tabs mb-4" aria-label="Bagian">
        <a class="tab" href="{{ route('hris.positions.index') }}" @if ($tab === 'positions') aria-current="true" @endif>Jabatan <span class="num text-muted">{{ $positions->count() }}</span></a>
        <a class="tab" href="{{ route('hris.positions.index', ['tab' => 'units']) }}" @if ($tab === 'units') aria-current="true" @endif>Unit organisasi <span class="num text-muted">{{ $units->count() }}</span></a>
    </nav>

    @if ($tab === 'units')
        <section class="panel">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Unit</th><th>Jenis</th><th>Di bawah</th><th>Jabatan di unit ini</th><th>Karyawan aktif</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                    <tbody>
                        @forelse ($units as $unit)
                            <tr @class(['text-muted' => ! $unit->is_active])>
                                <td><a class="font-semibold hover:underline" href="{{ route('hris.employees.index', ['unit' => $unit->id]) }}">{{ $unit->name }}</a><span class="block text-xs text-muted">{{ $unit->code }}{{ $unit->is_active ? '' : ' · tidak dipakai' }}</span></td>
                                <td>{{ OrganizationalUnit::TYPES[$unit->unit_type] ?? ucfirst($unit->unit_type) }}</td>
                                <td>{{ $unit->parent?->name ?? '–' }}</td>
                                <td class="max-w-md text-[13px]">{{ $positions->where('organizational_unit_id', $unit->id)->pluck('name')->join(', ') ?: '–' }}</td>
                                <td class="num whitespace-nowrap">{{ $unit->employees_count }} orang</td>
                                <td class="text-right whitespace-nowrap"><button type="button" class="btn" data-open="unit" data-action="{{ route('hris.units.update', $unit) }}" data-fill="{{ $unitFill($unit) }}">Ubah</button>@can('hris.settings.delete')<form method="POST" action="{{ route('hris.units.destroy', $unit) }}" class="ml-1 inline-flex align-middle" data-confirm="Hapus unit {{ $unit->name }}? Jabatan di unit ini menjadi tanpa unit. Tindakan ini tidak bisa dibatalkan.">@csrf @method('DELETE')<button class="btn-icon border-transparent text-muted hover:text-danger" aria-label="Hapus {{ $unit->name }}"><x-icon name="trash" class="size-4" /></button></form>@endcan</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada unit.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else

    @if ($unassigned > 0)
        <p class="mb-3 rounded-md border border-amber/50 bg-amber-soft px-4 py-2.5 text-[13px]"><b>{{ $unassigned }} karyawan aktif</b> belum memilih jabatan dari daftar ini; jabatan lamanya tetap tampil. <a class="link" href="{{ route('hris.employees.index') }}">Buka daftar karyawan</a> lalu ubah datanya.</p>
    @endif

    <section class="panel">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Rank</th><th>Jabatan</th><th>Unit</th><th>Atasan default</th><th>Pemegang</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @forelse ($positions as $position)
                        <tr @class(['text-muted' => ! $position->is_active])>
                            <td class="whitespace-nowrap"><b class="num">{{ $position->rank }}</b><span class="block text-xs text-muted">{{ Position::rankLabel($position->rank) }}</span></td>
                            <td class="min-w-48"><b>{{ $position->name }}</b><span class="block text-xs text-muted">{{ $position->code }}{{ $position->is_active ? '' : ' · tidak dipakai' }}</span>@if ($position->description)<span class="block max-w-md text-xs text-muted">{{ $position->description }}</span>@endif</td>
                            <td>{{ $position->unit?->name ?? '–' }}</td>
                            <td>{{ $position->parent?->name ?? '–' }}</td>
                            <td class="num whitespace-nowrap">{{ $position->employees_count }} orang</td>
                            <td class="text-right whitespace-nowrap"><button type="button" class="btn" data-open="position" data-action="{{ route('hris.positions.update', $position) }}" data-fill="{{ $fill($position) }}">Ubah</button>@can('hris.settings.delete')<form method="POST" action="{{ route('hris.positions.destroy', $position) }}" class="ml-1 inline-flex align-middle" data-confirm="Hapus {{ $position->name }}? Tindakan ini tidak bisa dibatalkan.">@csrf @method('DELETE')<button class="btn-icon border-transparent text-muted hover:text-danger" aria-label="Hapus {{ $position->name }}"><x-icon name="trash" class="size-4" /></button></form>@endcan</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada jabatan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif

    <dialog id="position" class="box" aria-label="Jabatan" @if ($tab === 'positions' && $errors->any() && ! $errors->has('delete')) data-autoopen @endif>
        <form method="POST" action="{{ $editing ? route('hris.positions.update', $editing) : route('hris.positions.store') }}" class="p-4">
            @csrf
            <input type="hidden" name="_method" value="{{ $editing ? 'PUT' : 'POST' }}">
            <input type="hidden" name="position_id" value="{{ $editing }}">
            <h2 class="text-base font-bold" data-text="heading">{{ $editing ? 'Ubah jabatan' : 'Tambah jabatan' }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <x-field name="name" label="Nama jabatan" class="col-span-2"><x-input name="name" required maxlength="100" /></x-field>
                <x-field name="rank" label="Rank" hint="1 paling tinggi."><x-select name="rank" :options="$rankOptions" :value="5" /></x-field>
                <x-field name="sort_order" label="Urutan dalam rank" optional><x-input name="sort_order" type="number" min="0" max="999" /></x-field>
                <x-field name="organizational_unit_id" label="Unit" class="col-span-2" optional hint="Unit karyawan otomatis mengikuti unit jabatannya."><x-select name="organizational_unit_id" :options="$unitOptions" empty="Belum ditentukan" /></x-field>
                <x-field name="parent_id" label="Atasan default" class="col-span-2" optional hint="Jabatan yang biasanya menjadi atasan langsung."><x-select name="parent_id" :options="$parentOptions" empty="Tanpa atasan" /></x-field>
                <x-field name="description" label="Keterangan" class="col-span-2" optional><textarea id="description" name="description" rows="2" maxlength="500" class="input">{{ old('description') }}</textarea></x-field>
                <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(! $errors->any() || old('is_active'))> Bisa dipilih saat mengisi data karyawan</label>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan jabatan</button></div>
        </form>
    </dialog>

    @php $editingUnit = old('unit_id'); @endphp
    <dialog id="unit" class="box" aria-label="Unit organisasi" @if ($tab === 'units' && $errors->any() && ! $errors->has('delete')) data-autoopen @endif>
        <form method="POST" action="{{ $editingUnit ? route('hris.units.update', $editingUnit) : route('hris.units.store') }}" class="p-4">
            @csrf
            <input type="hidden" name="_method" value="{{ $editingUnit ? 'PUT' : 'POST' }}">
            <input type="hidden" name="unit_id" value="{{ $editingUnit }}">
            <h2 class="text-base font-bold" data-text="heading">{{ $editingUnit ? 'Ubah unit' : 'Tambah unit' }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <x-field name="name" label="Nama unit" class="col-span-2"><x-input name="name" required maxlength="255" /></x-field>
                <x-field name="code" label="Kode" hint="Huruf besar dan angka, contoh CREW."><x-input name="code" required maxlength="30" class="uppercase" /></x-field>
                <x-field name="unit_type" label="Jenis"><x-select name="unit_type" :options="OrganizationalUnit::TYPES" value="department" /></x-field>
                <x-field name="parent_id" label="Di bawah unit" optional class="col-span-2"><x-select name="parent_id" :options="$units->pluck('name', 'id')" empty="Tidak ada" /></x-field>
                <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(! $errors->any() || old('is_active'))> Bisa dipilih untuk jabatan dan karyawan</label>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan unit</button></div>
        </form>
    </dialog>
</x-layouts.app>
