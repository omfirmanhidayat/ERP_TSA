@php
    use App\Services\ProjectComponents;
    use App\Services\ProjectFieldWork;
    use App\Services\ProjectWorkflow;

    $grouped = $rows->groupBy('group');
    $blank = ['_method' => 'POST', 'component_id' => '', 'group' => $groups->first(), 'name' => '', 'unit' => '', 'production_target' => '', 'heading' => 'Tambah komponen'];
    $editing = old('component_id');
@endphp
<x-layouts.app :title="'Komponen '.$type->name">
    <x-page-head :title="'Komponen pekerjaan · '.$type->name" :meta="'Rincian pekerjaan '.ProjectWorkflow::TYPES[$workflow].'. Tiap project berjenis ini mengambil komponen dari sini lalu mengisi volume targetnya sendiri.'"
        :back="route('project.settings', 'types')" back-label="Jenis Project" />

    <section class="panel min-w-0">
        <div class="panel-head">
            <div>
                <h2 class="panel-title">Rincian per tahap</h2>
                <span class="num text-xs text-muted">{{ $rows->count() }} / {{ ProjectComponents::MAX_ROWS }} komponen · {{ $grouped->count() }} tahap</span>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($missing > 0)
                    <form method="POST" action="{{ route('project.settings.components.defaults', $type) }}">
                        @csrf
                        <button class="btn"><x-icon name="list" class="size-4" />Tambah {{ $missing }} komponen standar</button>
                    </form>
                @endif
                <button type="button" class="btn btn-primary" data-open="component-dialog" data-action="{{ route('project.settings.components.store', $type) }}" data-fill="{{ json_encode($blank) }}"><x-icon name="plus" class="size-4" />Tambah komponen</button>
            </div>
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Komponen</th><th>Satuan</th><th class="text-right">Target produksi</th><th class="text-right">Dipakai</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            @forelse ($grouped as $group => $components)
                <tbody>
                    <tr class="bg-mist/50"><th colspan="5" class="text-left text-xs font-semibold text-muted">{{ $loop->iteration }}. {{ $group }} <span class="font-normal">· {{ $components->count() }} komponen</span></th></tr>
                    @foreach ($components as $component)
                        <tr>
                            <td class="font-semibold">{{ $component->name }}</td>
                            <td>{{ $component->unit }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $component->production_target_milli ? ProjectFieldWork::quantity($component->production_target_milli).' '.$component->unit.' per hari' : '—' }}</td>
                            <td class="num text-right whitespace-nowrap">{{ (int) ($usage[$component->id] ?? 0) }} project</td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <button type="button" class="btn-icon" aria-label="Ubah {{ $component->name }}" data-open="component-dialog" data-action="{{ route('project.settings.components.update', [$type, $component->id]) }}"
                                        data-fill="{{ json_encode(['_method' => 'PUT', 'component_id' => $component->id, 'group' => $component->group, 'name' => $component->name, 'unit' => $component->unit, 'production_target' => ProjectFieldWork::inputQuantity($component->production_target_milli), 'heading' => 'Ubah '.$component->name]) }}"><x-icon name="edit" class="size-4" /></button>
                                    <form method="POST" action="{{ route('project.settings.components.destroy', [$type, $component->id]) }}" data-confirm="Hapus {{ $component->name }} dari {{ $type->name }}? Pekerjaan di project yang sudah dibuat tetap ada.">
                                        @csrf @method('DELETE')
                                        <button class="btn-icon" aria-label="Hapus {{ $component->name }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody><tr><td colspan="5" class="py-8! text-center text-muted">Belum ada komponen. Tambahkan komponen standar {{ ProjectWorkflow::TYPES[$workflow] }} atau isi sendiri.</td></tr></tbody>
            @endforelse
        </table></div>
    </section>

    <dialog id="component-dialog" class="box max-w-lg" aria-label="Komponen pekerjaan" @if ($errors->any()) data-autoopen @endif>
        <form method="POST" action="{{ $editing ? route('project.settings.components.update', [$type, (int) $editing]) : route('project.settings.components.store', $type) }}" class="p-4">
            @csrf
            <input type="hidden" name="_method" value="{{ $editing ? 'PUT' : 'POST' }}">
            <input type="hidden" name="component_id" value="{{ $editing }}">
            <h2 class="text-base font-bold" data-text="heading">{{ $editing ? 'Ubah komponen' : 'Tambah komponen' }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="group" label="Tahap" hint="Pilih atau ketik tahap baru." class="sm:col-span-2"><x-input name="group" maxlength="60" list="component-groups" :value="$groups->first()" required /></x-field>
                <x-field name="name" label="Komponen" class="sm:col-span-2"><x-input name="name" maxlength="160" placeholder="Tarik kabel drop core" required /></x-field>
                <x-field name="unit" label="Satuan"><x-input name="unit" maxlength="24" placeholder="m" required /></x-field>
                <x-field name="production_target" label="Target produksi per hari" optional><x-input name="production_target" inputmode="decimal" maxlength="20" class="num" /></x-field>
            </div>
            <datalist id="component-groups">
                @foreach ($groups as $group)
                    <option value="{{ $group }}"></option>
                @endforeach
            </datalist>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan komponen</button></div>
        </form>
    </dialog>
</x-layouts.app>
