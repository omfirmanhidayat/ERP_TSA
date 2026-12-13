@php
    use App\Services\ProjectFieldWork;
    use App\Services\ProjectOrders;

    $canMaterials = auth()->user()->can('project.materials.manage');
    $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y') : '—';
@endphp
@foreach (['devices', 'quantity', 'minimum'] as $key)
    @error($key)<p role="alert" class="panel mt-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror
@endforeach
<div class="mt-3 grid gap-3 xl:grid-cols-2">
    <section class="panel min-w-0">
        <div class="panel-head"><div><h2 class="panel-title">Pemakaian per WO</h2><p class="text-xs text-muted">Diisi teknisi saat closing, dibandingkan dengan yang dikeluarkan Inventory ke project.</p></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Material</th><th class="text-right">Dipakai di WO</th><th class="text-right">Order</th></tr></thead>
            <tbody>
                @forelse ($orderUsage as $usage)
                    <tr><td>{{ $usage->name }}</td><td class="num text-right">{{ ProjectFieldWork::quantity($usage->quantity) }} {{ $usage->unit }}</td><td class="num text-right">{{ $usage->orders }}</td></tr>
                @empty
                    <tr><td colspan="3" class="py-6! text-center text-muted">Belum ada pemakaian material yang dicatat di WO.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>

    <section class="panel min-w-0">
        <div class="panel-head"><div><h2 class="panel-title">Stok minimum</h2><p class="text-xs text-muted">Diingatkan bila stok Inventory di bawah batas.</p></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Barang</th><th>Area</th><th class="text-right">Minimum</th><th class="text-right">Stok gudang</th>@if ($canMaterials)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
            <tbody>
                @forelse ($minimums as $minimum)
                    <tr>
                        <td>{{ $minimum->item_name }}<span class="num block text-xs text-muted">{{ $minimum->item_code }}</span></td><td class="text-sm">{{ $minimum->area_code ?? 'Semua' }}</td>
                        <td class="num text-right">{{ ProjectFieldWork::quantity($minimum->minimum_milli) }}</td>
                        <td @class(['num text-right font-semibold', 'text-danger' => $minimum->stock * 1000 < $minimum->minimum_milli])>{{ ProjectFieldWork::quantity((int) round($minimum->stock * 1000)) }}@if ($minimum->stock * 1000 < $minimum->minimum_milli)<span class="block text-xs">Perlu ditambah</span>@endif</td>
                        @if ($canMaterials)<td><form method="POST" action="{{ route('project.minimums.destroy', [$project, $minimum->id]) }}" class="flex justify-end">@csrf @method('DELETE')<button class="btn-icon" aria-label="Hapus stok minimum"><x-icon name="trash" class="size-4" /></button></form></td>@endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6! text-center text-muted">Belum ada stok minimum.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($canMaterials && $itemChoices)
            <form method="POST" action="{{ route('project.minimums.store', $project) }}" class="grid gap-2 border-t border-line-2 p-4 sm:grid-cols-[minmax(0,1fr)_9rem_7rem_auto] sm:items-end">
                @csrf
                <x-field name="inventory_item_id" label="Barang"><x-select name="inventory_item_id" :options="$itemChoices" required /></x-field>
                <x-field name="project_area_id" label="Area" optional input-id="minimum_area"><x-select name="project_area_id" id="minimum_area" :options="$areaChoices" empty="Semua" /></x-field>
                <x-field name="minimum" label="Minimum"><x-input name="minimum" inputmode="decimal" class="num" required /></x-field>
                <button class="btn">Simpan</button>
            </form>
        @endif
    </section>

    @if ($workflow === 'dismantle' || $deviceRows->isNotEmpty())
        <section class="panel min-w-0 xl:col-span-2">
            <div class="panel-head">
                <div><h2 class="panel-title">Perangkat ditarik</h2><p class="text-xs text-muted">SN dari WO dismantle. Yang berhasil ditarik atau rusak diserahkan ke ISP dengan BA pengembalian.</p></div>
                @if ($canMaterials && $deviceRows->whereNull('project_device_handover_id')->whereIn('status', ['retrieved', 'damaged'])->isNotEmpty())
                    <button type="button" class="btn btn-primary" data-open="handover-dialog"><x-icon name="handover" class="size-4" />BA pengembalian</button>
                @endif
            </div>
            <div class="flex flex-wrap gap-2 border-b border-line-2 px-4 py-2.5 text-sm">
                @foreach (ProjectOrders::DEVICE_STATUSES as $status => $label)
                    <span class="rounded-full bg-mist px-2.5 py-0.5">{{ $label }} <b class="num">{{ $deviceCounts[$status] ?? 0 }}</b></span>
                @endforeach
                <span class="rounded-full bg-ok-soft px-2.5 py-0.5 text-ok">Retrieval rate <b class="num">{{ $retrievalRate === null ? '—' : $retrievalRate.'%' }}</b></span>
            </div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>SN</th><th>WO</th><th>Status</th><th>Gudang</th><th>Ke ISP</th></tr></thead>
                <tbody>
                    @forelse ($deviceRows as $device)
                        <tr><td><span class="num font-semibold">{{ $device->serial }}</span><span class="block text-xs text-muted">{{ $device->device }}{{ $device->condition ? ' · '.$device->condition : '' }}</span></td>
                            <td><a class="num link" href="{{ route('project.orders.show', [$project, $device->project_field_order_id]) }}">{{ $device->number }}</a><span class="block text-xs text-muted">{{ $device->customer }}</span></td>
                            <td>{{ ProjectOrders::DEVICE_STATUSES[$device->status] ?? $device->status }}</td><td class="whitespace-nowrap">{{ $date($device->warehouse_on) }}</td>
                            <td class="whitespace-nowrap">@if ($device->project_device_handover_id)<a class="link" href="{{ route('project.handovers.print', [$project, $device->project_device_handover_id]) }}">{{ $date($device->sent_on) }}</a>@else — @endif</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-6! text-center text-muted">Belum ada SN. Tambahkan di detail WO dismantle atau lewat kolom SN ONT saat impor.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @endif

    <section class="panel min-w-0 xl:col-span-2">
        <div class="panel-head"><div><h2 class="panel-title">Material salvage</h2><p class="text-xs text-muted">Hasil cabutan dengan kondisi dan tujuannya: dikembalikan ke ISP, masuk stok, atau scrap.</p></div>
            @if ($canMaterials)<button type="button" class="btn" data-open="salvage-dialog"><x-icon name="plus" class="size-4" />Catat salvage</button>@endif</div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Material</th><th class="text-right">Jumlah</th><th>Kondisi</th><th>Tujuan</th><th>Tanggal</th>@if ($canMaterials)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
            <tbody>
                @forelse ($salvages as $salvage)
                    <tr><td>{{ $salvage->name }}<span class="block text-xs text-muted">{{ implode(' · ', array_filter([$salvage->order_number, $salvage->area_code, $salvage->notes])) }}</span></td>
                        <td class="num text-right">{{ ProjectFieldWork::quantity($salvage->quantity_milli) }} {{ $salvage->unit }}</td><td>{{ ProjectOrders::SALVAGE_CONDITIONS[$salvage->condition] ?? $salvage->condition }}</td>
                        <td>{{ ProjectOrders::SALVAGE_DESTINATIONS[$salvage->destination] ?? $salvage->destination }}</td><td class="whitespace-nowrap">{{ $date($salvage->recovered_on) }}</td>
                        @if ($canMaterials)<td><form method="POST" action="{{ route('project.salvages.destroy', [$project, $salvage->id]) }}" data-confirm="Hapus catatan salvage ini?" class="flex justify-end">@csrf @method('DELETE')<button class="btn-icon" aria-label="Hapus salvage"><x-icon name="trash" class="size-4" /></button></form></td>@endif</tr>
                @empty
                    <tr><td colspan="6" class="py-6! text-center text-muted">Belum ada material salvage.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
</div>

@if ($canMaterials)
    <dialog id="salvage-dialog" class="box max-w-xl" aria-label="Catat material salvage" @if ($errors->hasAny(['name', 'quantity', 'condition', 'destination', 'recovered_on']) && old('_form') === 'salvage') data-autoopen @endif>
        <form method="POST" action="{{ route('project.salvages.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="salvage">
            <h2 class="text-base font-bold">Catat material salvage</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="name" label="Material" class="sm:col-span-2" input-id="salvage_name"><input id="salvage_name" name="name" class="input" maxlength="160" placeholder="Kabel drop core" value="{{ old('_form') === 'salvage' ? old('name') : '' }}" required></x-field>
                <x-field name="quantity" label="Jumlah"><x-input name="quantity" inputmode="decimal" class="num" required /></x-field>
                <x-field name="unit" label="Satuan" input-id="salvage_unit"><input id="salvage_unit" name="unit" class="input" maxlength="24" value="m" required></x-field>
                <x-field name="condition" label="Kondisi"><x-select name="condition" :options="ProjectOrders::SALVAGE_CONDITIONS" required /></x-field>
                <x-field name="destination" label="Tujuan"><x-select name="destination" :options="ProjectOrders::SALVAGE_DESTINATIONS" required /></x-field>
                <x-field name="recovered_on" label="Tanggal"><x-input name="recovered_on" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                <x-field name="project_area_id" label="Area" optional input-id="salvage_area"><x-select name="project_area_id" id="salvage_area" :options="$areaChoices" empty="Tanpa area" /></x-field>
                <x-field name="notes" label="Catatan" optional class="sm:col-span-2" input-id="salvage_notes"><input id="salvage_notes" name="notes" class="input" maxlength="255"></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button></div>
        </form>
    </dialog>
    @php($handoverDevices = $deviceRows->whereNull('project_device_handover_id')->whereIn('status', ['retrieved', 'damaged']))
    @if ($handoverDevices->isNotEmpty())
        <dialog id="handover-dialog" class="box max-w-xl" aria-label="BA pengembalian perangkat" @if ($errors->hasAny(['devices', 'receiver', 'handed_on'])) data-autoopen @endif>
            <form method="POST" action="{{ route('project.handovers.store', $project) }}" class="p-4">
                @csrf
                <h2 class="text-base font-bold">BA pengembalian perangkat ke ISP</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-field name="handed_on" label="Tanggal serah terima"><x-input name="handed_on" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                    <x-field name="receiver" label="Penerima ISP"><x-input name="receiver" maxlength="120" required /></x-field>
                    <fieldset class="sm:col-span-2"><legend class="label">Perangkat <span class="font-normal text-muted">({{ $handoverDevices->count() }})</span></legend>
                        <div class="grid max-h-56 gap-1 overflow-y-auto rounded-md border border-line p-2 sm:grid-cols-2">
                            @foreach ($handoverDevices as $device)
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="check" name="devices[]" value="{{ $device->id }}" checked><span class="num">{{ $device->serial }}</span><span class="text-xs text-muted">{{ $device->number }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-field name="notes" label="Catatan" optional class="sm:col-span-2" input-id="handover_notes"><input id="handover_notes" name="notes" class="input" maxlength="500"></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="printer" class="size-4" />Simpan & cetak BA</button></div>
            </form>
        </dialog>
    @endif
@endif
