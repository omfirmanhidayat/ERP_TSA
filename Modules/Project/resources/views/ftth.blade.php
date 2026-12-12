@php
    use App\Services\ProjectFtth;

    $canManage = auth()->user()->can('project.network.manage');
    $canField = auth()->user()->can('project.network.manage');
    $openForm = $errors->any() ? old('_form') : null;
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    $target = (int) $clusters->sum('homepass_target');
    $passed = (int) $clusters->sum('homepassed');
    $connected = (int) $clusters->sum('connected');
    $odps = $networkPoints->where('type', 'odp');
    $ports = (int) $odps->sum('capacity');
    $usedPorts = (int) $odps->sum('used_ports');
    $areaChoices = $clusters->mapWithKeys(fn (object $area) => [$area->id => $area->code.' · '.$area->name])->all();
    $blankPoint = ['_method' => 'POST', 'point_id' => '', 'type' => 'odp', 'code' => '', 'project_area_id' => '', 'latitude' => '', 'longitude' => '', 'capacity' => '', 'used_ports' => '0', 'status' => 'planned', 'notes' => '', 'heading' => 'Tambah titik jaringan'];
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan FTTH">
    <x-stat label="Homepass" icon="pin" :value="$passed" :order="0">{{ $target ? 'dari target '.number_format($target, 0, ',', '.').' ('.round(100 * $passed / $target).'%)' : 'Target belum diisi' }}</x-stat>
    <x-stat label="Homeconnected" icon="check" :value="$connected" :order="1">{{ $passed ? 'Take-up '.round(100 * $connected / $passed).'% dari homepass' : 'WO pasang baru selesai' }}</x-stat>
    <x-stat label="ODP" icon="flow" :value="$odps->count()" :order="2">{{ $odps->where('status', 'installed')->count() }} terpasang</x-stat>
    <x-stat label="Port ODP terpakai" icon="list" suffix="%" :value="$ports ? (int) round(100 * $usedPorts / $ports) : 0" :order="3">{{ number_format($usedPorts, 0, ',', '.') }} dari {{ number_format($ports, 0, ',', '.') }} port</x-stat>
</section>

<section class="panel mb-4">
    <div class="panel-head">
        <div><h2 class="panel-title">Homepass per cluster</h2><p class="text-xs text-muted">Cluster diambil dari area di tab Pekerjaan. Homeconnected dihitung dari WO pasang baru yang selesai di cluster tersebut.</p></div>
        @if ($canManage)<a class="btn" href="{{ route('project.show', [$project, 'tab' => 'work']) }}"><x-icon name="plus" class="size-4" />Atur cluster</a>@endif
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Cluster</th><th class="text-right">Target HP</th><th class="text-right">Homepass</th><th class="w-36">Capaian</th><th class="text-right">Homeconnected</th><th class="text-right">Take-up</th><th class="text-right">ODP / port</th><th>RFS</th>@if ($canManage)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
        <tbody>
            @forelse ($clusters as $area)
                <tr>
                    <td><span class="font-semibold">{{ $area->code }}</span><span class="block text-xs text-muted">{{ $area->name }}</span></td>
                    <td class="num text-right">{{ $area->homepass_target === null ? '—' : number_format($area->homepass_target, 0, ',', '.') }}</td>
                    <td class="num text-right font-semibold">{{ number_format($area->homepassed, 0, ',', '.') }}</td>
                    <td>@if ($area->homepass_percent !== null)<div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-mist"><div class="h-1.5 rounded-full bg-fiber" style="width: {{ $area->homepass_percent }}%"></div></div><span class="num text-xs">{{ $area->homepass_percent }}%</span></div>@else<span class="text-xs text-muted">—</span>@endif</td>
                    <td class="num text-right">{{ number_format($area->connected, 0, ',', '.') }}</td>
                    <td class="num text-right">{{ $area->take_up === null ? '—' : $area->take_up.'%' }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $area->odp }} <span class="text-muted">· {{ $area->used_ports }}/{{ $area->ports }}</span></td>
                    <td class="whitespace-nowrap">{{ $area->rfs_on ? \Carbon\CarbonImmutable::parse($area->rfs_on)->translatedFormat('j M Y') : '—' }}</td>
                    @if ($canManage)
                        <td class="text-right">
                            <button type="button" class="btn-icon" aria-label="Ubah homepass {{ $area->code }}" data-open="cluster-dialog" data-action="{{ route('project.clusters.update', [$project, $area->id]) }}"
                                data-fill="{{ json_encode(['area_id' => $area->id, 'heading' => $area->code.' · '.$area->name, 'homepass_target' => $area->homepass_target, 'homepassed' => $area->homepassed, 'rfs_on' => $area->rfs_on]) }}"><x-icon name="edit" class="size-4" /></button>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ 8 + (int) $canManage }}" class="py-8! text-center text-muted">Belum ada cluster. Tambahkan area/cluster di tab Pekerjaan.</td></tr>
            @endforelse
        </tbody>
        @if ($clusters->count() > 1)
            <tfoot><tr class="font-semibold"><td>Total</td><td class="num text-right">{{ number_format($target, 0, ',', '.') }}</td><td class="num text-right">{{ number_format($passed, 0, ',', '.') }}</td><td></td><td class="num text-right">{{ number_format($connected, 0, ',', '.') }}</td><td class="num text-right">{{ $passed ? round(100 * $connected / $passed).'%' : '—' }}</td><td colspan="{{ 2 + (int) $canManage }}"></td></tr></tfoot>
        @endif
    </table></div>
</section>

<section class="panel mb-4">
    <div class="panel-head">
        <div><h2 class="panel-title">Peta & titik jaringan</h2><p class="text-xs text-muted">OLT, ODC, joint closure, ODP, dan tiang beserta koordinatnya. Klik titik untuk membuka Google Maps.</p></div>
        <div class="flex flex-wrap gap-2">
            @if ($networkPoints->whereNotNull('latitude')->isNotEmpty())
                <a class="btn" href="{{ route('project.network.kml', $project) }}"><x-icon name="download" class="size-4" />Unduh KML</a>
            @endif
            @if ($canField)
                <button type="button" class="btn btn-primary" data-open="point-dialog" data-action="{{ route('project.network.store', $project) }}" data-fill="{{ json_encode($blankPoint) }}"><x-icon name="plus" class="size-4" />Tambah titik</button>
            @endif
        </div>
    </div>
    @if ($networkMap['points'])
        <div class="overflow-x-auto border-b border-line-2 bg-mist/40 p-3">
            <svg viewBox="0 0 {{ $networkMap['width'] }} {{ $networkMap['height'] }}" class="mx-auto h-auto w-full max-w-3xl min-w-[28rem]" role="img" aria-label="Peta titik jaringan">
                <rect x="0" y="0" width="{{ $networkMap['width'] }}" height="{{ $networkMap['height'] }}" rx="8" class="fill-surface stroke-line-2" />
                @foreach ($networkMap['points'] as $point)
                    <a href="{{ $point['url'] }}" target="_blank" rel="noopener">
                        <title>{{ ProjectFtth::POINT_TYPES[$point['type']] ?? $point['type'] }} {{ $point['code'] }} · {{ ProjectFtth::POINT_STATUSES[$point['status']] ?? $point['status'] }}</title>
                        @if ($point['type'] === 'pole')
                            <rect x="{{ $point['x'] - 2.5 }}" y="{{ $point['y'] - 2.5 }}" width="5" height="5" class="{{ ProjectFtth::POINT_TONES['pole'] }}" @if ($point['status'] === 'planned') fill-opacity="0.4" @endif />
                        @else
                            <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="{{ in_array($point['type'], ['olt', 'odc'], true) ? 7 : 4.5 }}" class="{{ ProjectFtth::POINT_TONES[$point['type']] ?? 'fill-ink' }}" @if ($point['status'] === 'planned') fill-opacity="0.4" @endif />
                        @endif
                        @if ($point['type'] !== 'pole')<text x="{{ $point['x'] + 8 }}" y="{{ $point['y'] + 3 }}" class="fill-ink text-[9px]">{{ $point['code'] }}</text>@endif
                    </a>
                @endforeach
            </svg>
            <p class="mt-2 flex flex-wrap justify-center gap-3 text-xs text-muted">
                @foreach (ProjectFtth::POINT_TYPES as $type => $label)
                    <span class="inline-flex items-center gap-1"><svg class="size-2.5" viewBox="0 0 10 10"><circle cx="5" cy="5" r="5" class="{{ ProjectFtth::POINT_TONES[$type] }}" /></svg>{{ $label }}</span>
                @endforeach
                <span>· pudar = rencana</span>
            </p>
        </div>
    @endif
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Titik</th><th>Cluster</th><th>Status</th><th class="text-right">Port</th><th>Lokasi</th><th><span class="sr-only">Aksi</span></th></tr></thead>
        <tbody>
            @forelse ($networkPoints as $point)
                <tr>
                    <td><span class="num font-semibold">{{ $point->code }}</span><span class="block text-xs text-muted">{{ ProjectFtth::POINT_TYPES[$point->type] ?? $point->type }}@if ($point->notes) · {{ $point->notes }}@endif</span></td>
                    <td>{{ $point->area_code ?? '—' }}</td>
                    <td><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap', 'bg-ok-soft text-ok' => $point->status === 'installed', 'bg-mist text-muted' => $point->status !== 'installed'])>{{ ProjectFtth::POINT_STATUSES[$point->status] ?? $point->status }}</span></td>
                    <td class="num text-right">{{ $point->capacity ? $point->used_ports.'/'.$point->capacity : '—' }}</td>
                    <td>@if ($url = ProjectFtth::mapsUrl($point))<a class="link num text-sm" href="{{ $url }}" target="_blank" rel="noopener">{{ number_format((float) $point->latitude, 5, '.', '') }}, {{ number_format((float) $point->longitude, 5, '.', '') }}</a>@else<span class="text-muted">—</span>@endif</td>
                    <td class="text-right whitespace-nowrap">
                        @if ($canField)
                            <button type="button" class="btn-icon" aria-label="Ubah {{ $point->code }}" data-open="point-dialog" data-action="{{ route('project.network.update', [$project, $point->id]) }}"
                                data-fill="{{ json_encode(['_method' => 'PUT', 'point_id' => $point->id, 'type' => $point->type, 'code' => $point->code, 'project_area_id' => $point->project_area_id, 'latitude' => $point->latitude === null ? '' : (float) $point->latitude, 'longitude' => $point->longitude === null ? '' : (float) $point->longitude, 'capacity' => $point->capacity, 'used_ports' => $point->used_ports, 'status' => $point->status, 'notes' => $point->notes, 'heading' => 'Ubah '.$point->code]) }}"><x-icon name="edit" class="size-4" /></button>
                        @endif
                        @if ($canManage)
                            <form method="POST" action="{{ route('project.network.destroy', [$project, $point->id]) }}" class="inline" data-confirm="Hapus titik {{ $point->code }}?">
                                @csrf @method('DELETE')
                                <button class="btn-icon" aria-label="Hapus {{ $point->code }}"><x-icon name="trash" class="size-4" /></button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-8! text-center text-muted">Belum ada titik jaringan. Tambahkan ODC, ODP, dan tiang beserta koordinatnya.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>

<div class="grid gap-4 lg:grid-cols-2">
    <section class="panel min-w-0">
        <div class="panel-head"><div><h2 class="panel-title">Rekap WO per jenis</h2><p class="text-xs text-muted">Pasang baru, maintenance, dan dismantle dari tab Lapangan.</p></div><a class="btn" href="{{ route('project.show', [$project, 'tab' => 'field', 'section' => 'orders']) }}">Daftar WO</a></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Jenis</th><th class="text-right">Berjalan</th><th class="text-right">Selesai</th><th class="text-right">Bulan ini</th><th class="text-right">Batal</th></tr></thead>
            <tbody>
                @forelse ($orderRecap as $type => $row)
                    <tr>
                        <td><a class="link font-semibold" href="{{ route('project.show', [$project, 'tab' => 'field', 'section' => 'orders', 'type' => $type]) }}">{{ $row['label'] }}</a></td>
                        <td class="num text-right">{{ $row['open'] }}</td>
                        <td class="num text-right font-semibold">{{ $row['done'] }}</td>
                        <td class="num text-right">{{ $row['this_month'] }}</td>
                        <td class="num text-right text-muted">{{ $row['cancelled'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada Work Order.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>

    @if ($segmentUsage !== null)
        <section class="panel min-w-0">
            <div class="panel-head"><div><h2 class="panel-title">Kabel & material per segmen</h2><p class="text-xs text-muted">Barang keluar Inventory dengan area/segmen ODN, dikurangi retur lapangan.</p></div></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Cluster / segmen</th><th>Barang</th><th class="text-right">Terpakai</th></tr></thead>
                <tbody>
                    @forelse ($segmentUsage as $row)
                        <tr>
                            <td>{{ $row->area_code ?? 'Tanpa segmen' }}@if ($row->area_name)<span class="block text-xs text-muted">{{ $row->area_name }}</span>@endif</td>
                            <td>{{ $row->name }}<span class="num block text-xs text-muted">{{ $row->code }}</span></td>
                            <td class="num text-right whitespace-nowrap">{{ $number($row->net) }} {{ $row->unit }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-8! text-center text-muted">Belum ada material yang keluar ke project ini. Pilih area/segmen saat mencatat barang keluar di Inventory.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @endif
</div>

@if ($canManage)
    <dialog id="cluster-dialog" class="box" aria-label="Homepass cluster" @if ($openForm === 'cluster') data-autoopen @endif>
        <form method="POST" action="{{ old('area_id') ? route('project.clusters.update', [$project, (int) old('area_id')]) : '#' }}" class="p-4">
            @csrf @method('PUT')
            <input type="hidden" name="_form" value="cluster">
            <input type="hidden" name="area_id" value="{{ old('area_id') }}">
            <h2 class="text-base font-bold">Homepass cluster</h2>
            <p class="text-sm text-muted" data-text="heading"></p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="homepass_target" label="Target homepass" optional><x-input name="homepass_target" type="number" min="0" max="1000000" /></x-field>
                <x-field name="homepassed" label="Homepass tercapai"><x-input name="homepassed" type="number" min="0" max="1000000" value="0" required /></x-field>
                <x-field name="rfs_on" label="Tanggal RFS" optional hint="Ready for service: cluster siap dijual."><x-input name="rfs_on" type="date" :max="today()->toDateString()" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button></div>
        </form>
    </dialog>
@endif

@if ($canField)
    <dialog id="point-dialog" class="box max-w-xl" aria-label="Titik jaringan" @if ($openForm === 'point') data-autoopen @endif>
        <form method="POST" action="{{ old('point_id') ? route('project.network.update', [$project, (int) old('point_id')]) : route('project.network.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="point">
            <input type="hidden" name="_method" value="{{ old('_method', 'POST') }}">
            <input type="hidden" name="point_id" value="{{ old('point_id') }}">
            <h2 class="text-base font-bold" data-text="heading">{{ old('_method') === 'PUT' ? 'Ubah titik jaringan' : 'Tambah titik jaringan' }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="type" label="Jenis"><x-select name="type" :options="ProjectFtth::POINT_TYPES" value="odp" required /></x-field>
                <x-field name="code" label="Kode"><x-input name="code" maxlength="40" placeholder="ODP-CL01-03" required /></x-field>
                <x-field name="project_area_id" label="Cluster" optional><x-select name="project_area_id" :options="$areaChoices" empty="Tanpa cluster" /></x-field>
                <x-field name="status" label="Status"><x-select name="status" :options="ProjectFtth::POINT_STATUSES" value="planned" required /></x-field>
                <div class="grid gap-2 sm:col-span-2" data-geo>
                    <div class="grid grid-cols-2 gap-3">
                        <x-field name="latitude" label="Latitude" optional><x-input name="latitude" inputmode="decimal" maxlength="12" placeholder="-6.2000000" data-geo-lat /></x-field>
                        <x-field name="longitude" label="Longitude" optional><x-input name="longitude" inputmode="decimal" maxlength="12" placeholder="106.8166660" data-geo-lng /></x-field>
                    </div>
                    <div class="flex flex-wrap items-center gap-2"><button type="button" class="btn" data-geo-button><x-icon name="pin" class="size-4" />Pakai lokasi saya</button><span class="text-xs text-muted" data-geo-status>Berdiri di titik lalu ambil lokasi, atau salin dari Google Maps.</span></div>
                </div>
                <x-field name="capacity" label="Kapasitas port" optional><x-input name="capacity" type="number" min="1" max="1024" placeholder="8" /></x-field>
                <x-field name="used_ports" label="Port terpakai" optional><x-input name="used_ports" type="number" min="0" max="1024" value="0" /></x-field>
                <x-field name="notes" label="Catatan" optional class="sm:col-span-2"><x-input name="notes" maxlength="255" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan titik</button></div>
        </form>
    </dialog>
@endif
