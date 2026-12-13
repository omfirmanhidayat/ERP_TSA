@php
    use App\Services\ProjectFieldWork;

    $canPlan = auth()->user()->can('project.plan.manage');
    $qty = fn ($milli) => ProjectFieldWork::quantity($milli);
    $openForm = $errors->any() ? old('_form') : null;
    $componentGroups = $components->groupBy('group');
    $blankArea = ['_method' => 'POST', 'area_id' => '', 'code' => '', 'name' => '', 'notes' => '', 'heading' => 'Tambah area / cluster'];
    $blankItem = ['_method' => 'POST', 'item_id' => '', 'project_area_id' => '', 'name' => '', 'unit' => '', 'target' => '', 'production_target' => '', 'production_period' => 'day', 'heading' => 'Tambah pekerjaan'];
    $grouped = $workItems->groupBy(fn ($item) => $item->project_area_id ?? 0);
    $itemCounts = $workItems->countBy(fn ($item) => $item->project_area_id ?? 0);
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan pekerjaan">
    <x-stat label="Progres fisik" icon="check" suffix="%" :value="$physical ?? 0" :order="0">{{ $physical === null ? 'Belum ada target volume' : 'Rata-rata capaian volume' }}</x-stat>
    <x-stat label="Daftar pekerjaan" icon="list" :value="$workItems->count()" :order="1">{{ $workItems->where('percent', 100)->count() }} sudah tuntas</x-stat>
    <x-stat label="Area / cluster" icon="pin" :value="$areas->count()" :order="2">Pembagian wilayah kerja</x-stat>
    <x-stat label="Di bawah target produksi" icon="report" :value="$workItems->filter(fn ($item) => $item->production_target_milli && $item->percent < 100 && $item->period_milli < $item->production_target_milli)->count()" :order="3"
        :alert="$workItems->contains(fn ($item) => $item->production_target_milli && $item->percent < 100 && $item->period_milli < $item->production_target_milli)">Hari ini / minggu ini</x-stat>
</section>

@error('area')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror
@error('item')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror
@error('targets')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror

<section class="panel mb-4">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Area / cluster</h2>
            <p class="text-xs text-muted">Bagi lokasi project menjadi area atau cluster, lalu susun pekerjaan di tiap area.</p>
        </div>
        @if ($canPlan)
            <button type="button" class="btn" data-open="area-dialog" data-action="{{ route('project.areas.store', $project) }}" data-fill="{{ json_encode($blankArea) }}"><x-icon name="plus" class="size-4" />Tambah area</button>
        @endif
    </div>
    @if ($areas->isEmpty())
        <p class="p-5 text-center text-sm text-muted">Belum ada area. Pekerjaan tetap bisa dicatat tanpa area.</p>
    @else
        <ul class="flex flex-wrap gap-2 p-4">
            @foreach ($areas as $area)
                <li class="flex items-center gap-1.5 rounded-md bg-mist py-1 pr-1 pl-2.5 text-sm ring-1 ring-line-2">
                    <span><span class="num font-semibold">{{ $area->code }}</span> · {{ $area->name }} <span class="text-xs text-muted">({{ $itemCounts[$area->id] ?? 0 }} pekerjaan)</span></span>
                    @if ($canPlan)
                        <button type="button" class="btn-icon size-7" aria-label="Ubah {{ $area->name }}" data-open="area-dialog" data-action="{{ route('project.areas.update', [$project, $area->id]) }}"
                            data-fill="{{ json_encode(['_method' => 'PUT', 'area_id' => $area->id, 'code' => $area->code, 'name' => $area->name, 'notes' => $area->notes, 'heading' => 'Ubah '.$area->name]) }}"><x-icon name="edit" class="size-3.5" /></button>
                        <form method="POST" action="{{ route('project.areas.destroy', [$project, $area->id]) }}" data-confirm="Hapus area {{ $area->name }}?">
                            @csrf @method('DELETE')
                            <button class="btn-icon size-7" aria-label="Hapus {{ $area->name }}"><x-icon name="trash" class="size-3.5" /></button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>

<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Daftar pekerjaan & target</h2>
            <p class="text-xs text-muted">Realisasi dihitung dari laporan progres harian di tab Lapangan.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('project.field.manage')
                <a class="btn" href="{{ route('project.show', [$project, 'tab' => 'field']) }}"><x-icon name="flow" class="size-4" />Lapor progres</a>
            @endcan
            @if ($canPlan && $components->isNotEmpty())
                <button type="button" class="btn" data-open="components-dialog"><x-icon name="list" class="size-4" />Ambil dari komponen</button>
            @endif
            @if ($canPlan)
                <button type="button" class="btn btn-primary" data-open="item-dialog" data-action="{{ route('project.work-items.store', $project) }}" data-fill="{{ json_encode($blankItem) }}"><x-icon name="plus" class="size-4" />Tambah pekerjaan</button>
            @endif
        </div>
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Pekerjaan</th><th class="text-right">Target</th><th class="text-right">Terpasang</th><th class="min-w-36">Capaian</th><th>Target produksi</th>@if ($canPlan)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
        @forelse ($grouped as $areaId => $rows)
            <tbody>
                <tr class="bg-mist/50"><th colspan="{{ $canPlan ? 6 : 5 }}" class="text-left text-xs font-semibold text-muted">{{ $areaId ? $rows->first()->area_code.' · '.$rows->first()->area_name : 'Tanpa area' }}</th></tr>
                @foreach ($rows as $item)
                    <tr>
                        <td><span class="font-semibold">{{ $item->name }}</span>@if ($item->component_group)<span class="block text-xs text-muted">{{ $item->component_group }}</span>@endif</td>
                        <td class="num text-right whitespace-nowrap">{{ $qty($item->target_milli) }} {{ $item->unit }}</td>
                        <td class="num text-right whitespace-nowrap">{{ $qty($item->done_milli) }} {{ $item->unit }}</td>
                        <td>
                            <div class="flex items-center gap-2">
                                <div class="flex h-2 flex-1 rounded-full bg-mist ring-1 ring-line-2" role="progressbar" aria-label="Capaian {{ $item->name }}" aria-valuenow="{{ $item->percent }}"><span @class(['rounded-full', 'bg-ok' => $item->percent >= 100, 'bg-fiber' => $item->percent < 100]) style="width: {{ $item->percent }}%"></span></div>
                                <span class="num w-10 text-right text-xs font-semibold">{{ $item->percent }}%</span>
                            </div>
                        </td>
                        <td class="whitespace-nowrap text-sm">
                            @if ($item->production_target_milli)
                                @php($behind = $item->percent < 100 && $item->period_milli < $item->production_target_milli)
                                <span class="num">{{ $qty($item->production_target_milli) }} {{ $item->unit }} {{ ProjectFieldWork::PERIODS[$item->production_period] }}</span>
                                <span @class(['block text-xs', 'text-amber-ink' => $behind, 'text-ok' => ! $behind])>{{ $item->production_period === 'week' ? 'Minggu ini' : 'Hari ini' }}: {{ $qty($item->period_milli) }}</span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        @if ($canPlan)
                            <td>
                                <div class="flex justify-end gap-1">
                                    <button type="button" class="btn-icon" aria-label="Ubah {{ $item->name }}" data-open="item-dialog" data-action="{{ route('project.work-items.update', [$project, $item->id]) }}"
                                        data-fill="{{ json_encode(['_method' => 'PUT', 'item_id' => $item->id, 'project_area_id' => $item->project_area_id, 'name' => $item->name, 'unit' => $item->unit, 'target' => ProjectFieldWork::inputQuantity($item->target_milli), 'production_target' => ProjectFieldWork::inputQuantity($item->production_target_milli), 'production_period' => $item->production_period, 'heading' => 'Ubah '.$item->name]) }}"><x-icon name="edit" class="size-4" /></button>
                                    <form method="POST" action="{{ route('project.work-items.destroy', [$project, $item->id]) }}" data-confirm="Hapus pekerjaan {{ $item->name }}?">
                                        @csrf @method('DELETE')
                                        <button class="btn-icon" aria-label="Hapus {{ $item->name }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                </div>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        @empty
            <tbody><tr><td colspan="{{ $canPlan ? 6 : 5 }}" class="py-8! text-center text-muted">Belum ada pekerjaan. {{ $components->isNotEmpty() ? 'Ambil dari komponen jenis project ini, atau tambahkan' : 'Tambahkan' }} pekerjaan seperti tarik kabel (meter), tanam tiang (batang), atau pasang ODP (unit) beserta volume targetnya.</td></tr></tbody>
        @endforelse
    </table></div>
</section>

@if ($canPlan)
    <dialog id="area-dialog" class="box" aria-label="Area atau cluster" @if ($openForm === 'area') data-autoopen @endif>
        <form method="POST" action="{{ old('area_id') ? route('project.areas.update', [$project, (int) old('area_id')]) : route('project.areas.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="area">
            <input type="hidden" name="_method" value="{{ old('area_id') ? 'PUT' : 'POST' }}">
            <input type="hidden" name="area_id" value="{{ old('area_id') }}">
            <h2 class="text-base font-bold" data-text="heading">{{ old('area_id') ? 'Ubah area' : 'Tambah area / cluster' }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <x-field name="code" label="Kode"><x-input name="code" maxlength="30" placeholder="CL-01" class="uppercase" required /></x-field>
                <x-field name="name" label="Nama area"><x-input name="name" maxlength="120" placeholder="Cluster Melati" required /></x-field>
                <x-field name="notes" label="Keterangan" optional class="col-span-2"><x-input name="notes" maxlength="255" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan area</button></div>
        </form>
    </dialog>

    <dialog id="item-dialog" class="box max-w-xl" aria-label="Pekerjaan" @if ($openForm === 'item') data-autoopen @endif>
        <form method="POST" action="{{ old('item_id') ? route('project.work-items.update', [$project, (int) old('item_id')]) : route('project.work-items.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="item">
            <input type="hidden" name="_method" value="{{ old('item_id') ? 'PUT' : 'POST' }}">
            <input type="hidden" name="item_id" value="{{ old('item_id') }}">
            <h2 class="text-base font-bold" data-text="heading">{{ old('item_id') ? 'Ubah pekerjaan' : 'Tambah pekerjaan' }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="name" label="Pekerjaan" class="sm:col-span-2"><x-input name="name" maxlength="160" placeholder="Tarik kabel feeder 24 core" required /></x-field>
                <x-field name="project_area_id" label="Area / cluster" optional><x-select name="project_area_id" :options="$areaChoices" empty="Tanpa area" /></x-field>
                <x-field name="unit" label="Satuan"><x-input name="unit" maxlength="24" placeholder="meter" required /></x-field>
                <x-field name="target" label="Volume target" hint="Boleh pakai koma, misalnya 1250,5."><x-input name="target" inputmode="decimal" maxlength="20" class="num" required /></x-field>
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2">
                    <x-field name="production_target" label="Target produksi" optional><x-input name="production_target" inputmode="decimal" maxlength="20" class="num" /></x-field>
                    <x-select name="production_period" :options="ProjectFieldWork::PERIODS" value="day" aria-label="Periode target produksi" class="w-auto" />
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan pekerjaan</button></div>
        </form>
    </dialog>

    @if ($components->isNotEmpty())
        <dialog id="components-dialog" class="box max-w-2xl" aria-label="Ambil dari komponen" @if ($openForm === 'components') data-autoopen @endif>
            <form method="POST" action="{{ route('project.work-items.components', $project) }}" class="p-4">
                @csrf
                <input type="hidden" name="_form" value="components">
                <h2 class="text-base font-bold">Ambil dari komponen {{ $project->projectType?->name }}</h2>
                <p class="mt-1 text-sm text-muted">Isi volume target komponen yang dikerjakan di project ini. Komponen yang dikosongkan tidak ditambahkan. Ubah daftar komponennya di Pengaturan Project.</p>
                @if ($areaChoices !== [])
                    <x-field name="component_area_id" label="Untuk area / cluster" optional class="mt-4"><x-select name="component_area_id" :options="$areaChoices" empty="Tanpa area" /></x-field>
                @endif
                <div class="table-wrap mt-4 max-h-[55vh] overflow-y-auto"><table class="table">
                    <thead><tr><th>Komponen</th><th class="w-40 text-right">Volume target</th></tr></thead>
                    @foreach ($componentGroups as $group => $rows)
                        <tbody>
                            <tr class="bg-mist/50"><th colspan="2" class="text-left text-xs font-semibold text-muted">{{ $group }}</th></tr>
                            @foreach ($rows as $component)
                                <tr>
                                    <td>
                                        <label for="target-{{ $component->id }}" class="font-semibold">{{ $component->name }}</label>
                                        @if ($component->areas !== [])
                                            <span class="block text-xs text-muted">Sudah ada di {{ collect($component->areas)->map(fn ($area) => $area ? \Illuminate\Support\Str::before($areaChoices[$area] ?? '', ' · ') : 'Tanpa area')->implode(', ') }}</span>
                                        @endif
                                        @error('targets.'.$component->id)<span class="block text-xs text-danger">{{ $message }}</span>@enderror
                                    </td>
                                    <td>
                                        <div class="flex items-center justify-end gap-1.5">
                                            <input id="target-{{ $component->id }}" name="targets[{{ $component->id }}]" value="{{ old('targets.'.$component->id) }}" inputmode="decimal" maxlength="20" class="input num w-24 text-right" @error('targets.'.$component->id) aria-invalid="true" @enderror>
                                            <span class="w-14 text-xs text-muted">{{ $component->unit }}</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table></div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Tambahkan ke daftar pekerjaan</button></div>
            </form>
        </dialog>
    @endif
@endif
