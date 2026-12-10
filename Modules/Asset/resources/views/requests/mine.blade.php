@php
    use App\Models\Asset;
    use Illuminate\Support\Carbon;
    $itemOptions = $items->groupBy(fn ($item) => $item->category->name);
@endphp
<x-layouts.app title="Aset saya">
    <x-page-head title="Aset saya" :meta="'Peralatan kantor yang sedang dipegang '.$employee->full_name.' dan permintaan peralatan baru.'">
        @can('asset.mine.request')<button type="button" class="btn btn-primary" data-open="ask"><x-icon name="plus" class="size-4" />Minta aset</button>@endcan
    </x-page-head>

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_24rem]">
        <section class="panel self-start">
            <div class="panel-head"><h2 class="panel-title">Sedang saya pegang</h2><span class="text-xs text-muted">{{ $assets->count() }} unit</span></div>
            @if ($assets->isEmpty())
                <p class="px-4 py-8 text-center text-[13px] text-muted">Belum ada aset perusahaan yang diserahkan kepada Anda.</p>
            @else
                <ul class="divide-y divide-line-2">
                    @foreach ($assets as $asset)
                        <li class="flex items-center gap-3 px-4 py-2.5 text-[13px]">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-md bg-fiber-soft text-fiber"><x-icon name="box" class="size-4" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate"><b>{{ $asset->item->name }}</b>{{ $asset->item->brand ? ' · '.trim($asset->item->brand.' '.$asset->item->model) : '' }}</p>
                                <p class="num text-xs text-muted">{{ $asset->asset_tag }}{{ $asset->serial_number ? ', SN '.$asset->serial_number : '' }}</p>
                            </div>
                            <div class="shrink-0 text-right text-xs">
                                <p class="num text-muted">sejak {{ $asset->assigned_at?->translatedFormat('j M Y') }}</p>
                                <p @class(['font-semibold', 'text-amber-ink' => $asset->condition !== 'good', 'text-ok' => $asset->condition === 'good'])>{{ Asset::CONDITIONS[$asset->condition] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <p class="border-t border-line-2 px-4 py-2.5 text-xs text-muted">Jika ada aset yang rusak atau hilang, segera laporkan ke gudang. Pengembalian aset dicatat oleh petugas gudang.</p>
            @endif
        </section>

        <section class="panel self-start">
            <div class="panel-head"><h2 class="panel-title">Permintaan saya</h2></div>
            @if ($history->isEmpty())
                <p class="px-4 py-8 text-center text-[13px] text-muted">Belum ada permintaan.</p>
            @else
                <ul class="divide-y divide-line-2 text-[13px]">
                    @foreach ($history as $row)
                        <li class="px-4 py-2.5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <b>{{ $row['title'] }}</b>
                                    <p class="text-xs text-muted">{{ collect($row['facts'])->map(fn ($fact) => $fact['label'].' '.$fact['value'])->join(', ') }}</p>
                                </div>
                                <x-request-status :status="$row['status']" class="shrink-0 text-xs" />
                            </div>
                            <p class="mt-0.5 line-clamp-2 text-xs text-muted">{{ $row['reason'] }}</p>
                            <div class="mt-1 flex items-center justify-between gap-3 text-xs text-muted">
                                <span class="num">{{ Carbon::parse($row['submitted_at'])->translatedFormat('j M Y') }}{{ $row['waiting_for'] ? ', menunggu '.$row['waiting_for'] : '' }}</span>
                                @if ($row['status'] === 'pending' && auth()->user()->can('asset.mine.request'))
                                    <form method="POST" action="{{ route('asset.mine.cancel', $row['id']) }}" data-confirm="Batalkan permintaan ini?">@csrf @method('DELETE')<button class="font-semibold text-danger hover:underline">Batalkan</button></form>
                                @endif
                            </div>
                            @if ($row['note'])<p class="mt-1 rounded bg-mist px-2 py-1 text-xs">{{ $row['note'] }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    @can('asset.mine.request')
    <dialog id="ask" class="box" aria-label="Minta aset" @if ($errors->any()) data-autoopen @endif>
        <form method="POST" action="{{ route('asset.mine.store') }}" class="p-4">
            @csrf
            <h2 class="text-base font-bold">Minta aset</h2>
            <p class="mt-1 text-[13px] text-muted">Permintaan dikirim ke gudang. Setelah disetujui, petugas gudang menyerahkan barangnya dengan berita acara.</p>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <x-field name="asset_item_id" label="Barang" class="col-span-2">
                    <select id="asset_item_id" name="asset_item_id" required class="input" @error('asset_item_id') aria-invalid="true" @enderror>
                        <option value="">Pilih barang</option>
                        @foreach ($itemOptions as $category => $group)
                            <optgroup label="{{ $category }}">@foreach ($group as $item)<option value="{{ $item->id }}" @selected((string) old('asset_item_id') === (string) $item->id)>{{ $item->name }}</option>@endforeach</optgroup>
                        @endforeach
                    </select>
                </x-field>
                <x-field name="quantity" label="Jumlah"><x-input name="quantity" type="number" min="1" max="20" value="1" required /></x-field>
                <x-field name="needed_by" label="Dibutuhkan tanggal" optional><x-input name="needed_by" type="date" min="{{ today()->toDateString() }}" /></x-field>
                <x-field name="reason" label="Untuk keperluan" class="col-span-2"><textarea id="reason" name="reason" rows="3" required maxlength="2000" class="input" placeholder="Contoh: laptop lama rusak, dipakai untuk laporan proyek">{{ old('reason') }}</textarea></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Kirim permintaan</button></div>
        </form>
    </dialog>
    @endcan
</x-layouts.app>
