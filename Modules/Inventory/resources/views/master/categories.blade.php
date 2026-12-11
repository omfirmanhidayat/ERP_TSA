@php $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage'); @endphp
<x-layouts.app title="Kategori & Sub-kategori">
    <x-page-head title="Kategori & Sub-kategori" meta="Kelompokkan barang menjadi kategori induk dan sub-kategori agar pelaporan persediaan lebih terstruktur.">
        @if ($canManage)
            <button type="button" class="btn btn-primary" data-open="inv-category"><x-icon name="plus" class="size-4" />Tambah kategori</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Daftar Kategori &amp; Sub-kategori</h2>
            <span class="num text-[13px] text-muted">{{ $allCategories->count() }} kategori</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama Kategori</th>
                        <th>Induk</th>
                        <th class="text-right">Jumlah Item</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($allCategories as $cat)
                        <tr>
                            <td class="font-mono text-xs whitespace-nowrap">{{ $cat->code }}</td>
                            <td class="font-medium">{{ $cat->parent ? '↳ '.$cat->name : $cat->name }}</td>
                            <td class="text-muted">{{ $cat->parent?->name ?? 'Kategori Utama' }}</td>
                            <td class="num text-right">{{ $cat->items_count }}</td>
                            <td><span @class(['pill', 'bg-ok-soft text-ok' => $cat->is_active])>{{ $cat->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-12! text-center text-muted">Belum ada kategori.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($canManage)
        <dialog id="inv-category" class="box max-w-lg" aria-label="Tambah kategori Inventory" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.master.categories.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Tambah kategori</h2>
                <div class="mt-4 grid gap-3">
                    <x-field name="code" label="Kode kategori"><input id="code" name="code" class="input font-mono uppercase" value="{{ old('code') }}" placeholder="OPT" required></x-field>
                    <x-field name="name" label="Nama kategori / sub-kategori"><input id="name" name="name" class="input" value="{{ old('name') }}" placeholder="Perangkat Fiber Optik" required></x-field>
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
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan kategori</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
