@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage'); @endphp
<x-layouts.app title="Kategori & Sub-kategori">
    <x-page-head title="Kategori & Sub-kategori" meta="Kelompokkan barang menjadi kategori induk dan sub-kategori agar pelaporan persediaan lebih terstruktur." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
        @if ($canManage)
            <form method="POST" action="{{ route('inventory.master.categories.store') }}" class="panel h-fit">
                @csrf
                <div class="panel-head"><h2 class="panel-title">Tambah Kategori</h2></div>
                <div class="grid gap-3 p-5">
                    <x-field name="code" label="Kode Kategori"><input id="code" name="code" class="input font-mono uppercase" value="{{ old('code') }}" placeholder="OPT" required></x-field>
                    <x-field name="name" label="Nama Kategori / Sub-kategori"><input id="name" name="name" class="input" value="{{ old('name') }}" placeholder="Perangkat Fiber Optik" required></x-field>
                    <x-field name="parent_id" label="Induk (isi bila ini Sub-kategori)" optional>
                        <select id="parent_id" name="parent_id" class="input">
                            <option value="">— Kategori Utama —</option>
                            @foreach ($parents as $parent)
                                <option value="{{ $parent->id }}" @selected(old('parent_id') == $parent->id)>{{ $parent->code }} — {{ $parent->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="description" label="Keterangan" optional><input id="description" name="description" class="input" value="{{ old('description') }}"></x-field>
                </div>
                <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary"><x-icon name="plus" class="size-4" />Simpan Kategori</button></div>
            </form>
        @endif

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Daftar Kategori & Sub-kategori</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kode</th><th>Nama</th><th>Induk</th><th class="text-right">Jumlah Item</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($allCategories as $cat)
                            <tr>
                                <td class="font-mono text-xs">{{ $cat->code }}</td>
                                <td class="font-medium">{{ $cat->parent ? '↳ '.$cat->name : $cat->name }}</td>
                                <td class="text-muted">{{ $cat->parent?->name ?? 'Kategori Utama' }}</td>
                                <td class="num text-right">{{ $cat->items_count }}</td>
                                <td><span @class(['pill', 'bg-ok-soft text-ok' => $cat->is_active])>{{ $cat->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted">Belum ada kategori.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.app>
