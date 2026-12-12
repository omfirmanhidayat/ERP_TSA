@php
    use App\Models\Asset;
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $statusOptions = ['held' => 'Masih dimiliki'] + Asset::STATUSES;
@endphp
<x-layouts.app title="Daftar aset">
    <x-page-head title="Daftar aset" meta="Setiap unit punya nomor aset sendiri. Lokasi, pemakai, kondisi dan nilainya hanya berubah lewat transaksi.">
        @can('asset.export')<a href="{{ route('asset.assets.export', request()->query()) }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>@endcan
        @can('asset.transactions.in.record')<a href="{{ route('asset.transactions.create', 'in') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Catat aset masuk</a>@endcan
    </x-page-head>

    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <label class="relative w-full sm:w-64"><span class="sr-only">Cari</span><x-icon name="search" class="absolute top-2.5 left-3 size-4 text-muted" /><input name="q" type="search" value="{{ request('q') }}" placeholder="Nomor aset, seri, barang, pemakai" class="input input-sm pl-9"></label>
            <select name="branch" aria-label="Cabang" class="input input-sm w-auto">
                <option value="">Semua cabang</option>
                @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((string) request('branch') === (string) $branch->id)>{{ $branch->name }}</option>@endforeach
            </select>
            <select name="category" aria-label="Kategori" class="input input-sm w-auto">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)<option value="{{ $category->id }}" @selected((string) request('category') === (string) $category->id)>{{ $category->name }}</option>@endforeach
            </select>
            <select name="status" aria-label="Status" class="input input-sm w-auto">
                <option value="">Semua status</option>
                @foreach ($statusOptions as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
            </select>
            @php($projectOptions = \App\Models\Project::references(auth()->user(), false, 'asset'))
            @if ($projectOptions)
                <x-select name="project_id" :options="$projectOptions" :value="request('project_id')" empty="Semua project" aria-label="Project" class="input-sm w-auto max-w-full" />
            @endif
            @if (request('item'))<input type="hidden" name="item" value="{{ request('item') }}">@endif
            @if (request()->hasAny(['q', 'branch', 'category', 'status', 'item', 'project_id']))<a href="{{ route('asset.assets.index') }}" class="text-[13px] font-semibold text-fiber hover:underline">Hapus saringan</a>@endif
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $assets->total() }} unit</span>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Nomor aset</th><th>Barang</th><th>Cabang</th><th>Status</th><th>Pemakai</th><th>Diperoleh</th><th class="text-right">Harga perolehan</th><th class="text-right">Nilai buku</th></tr></thead>
                <tbody>
                    @forelse ($assets as $asset)
                        <tr data-row>
                            <td class="whitespace-nowrap"><a class="link num font-semibold" data-main href="{{ route('asset.assets.show', $asset) }}">{{ $asset->asset_tag }}</a>@if ($asset->serial_number)<span class="num block text-xs text-muted">SN {{ $asset->serial_number }}</span>@endif</td>
                            <td class="min-w-48"><b>{{ $asset->item->name }}</b><span class="block text-xs text-muted">{{ $asset->item->category->name }}{{ $asset->item->brand ? ', '.trim($asset->item->brand.' '.$asset->item->model) : '' }}</span></td>
                            <td class="whitespace-nowrap">{{ $asset->branch->name }}</td>
                            <td><x-asset-status :status="$asset->status" />@if ($asset->condition !== 'good')<span class="block text-xs text-amber-ink">{{ Asset::CONDITIONS[$asset->condition] }}</span>@endif</td>
                            <td class="min-w-36">{{ $asset->holder?->full_name ?? '–' }}@if ($asset->assigned_at)<span class="num block text-xs text-muted">sejak {{ $asset->assigned_at->translatedFormat('j M Y') }}</span>@endif</td>
                            <td class="num whitespace-nowrap">{{ $asset->acquired_on->translatedFormat('j M Y') }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($asset->acquisition_cost) }}</td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ $rupiah($asset->bookValue()) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-12! text-center text-muted">Tidak ada aset yang cocok dengan saringan ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($assets->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $assets->links() }}</div>@endif
    </div>
</x-layouts.app>
