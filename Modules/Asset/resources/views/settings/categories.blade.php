@php
    use App\Models\AssetCategory;
    $canEdit = auth()->user()->can('asset.categories.manage');
    $blank = ['code' => '', 'name' => '', 'description' => '', 'depreciation_method' => 'straight_line', 'fiscal_group' => '1', 'useful_life_months' => 48, 'residual_percent' => 0, 'is_active' => true, 'heading' => 'Tambah kategori'];
    $fiscal = collect(AssetCategory::FISCAL_GROUPS)->mapWithKeys(fn ($group, $key) => [$key => $group[0].' ('.$group[1].' bulan)'])->all();
    $editing = old('category_id');
@endphp
<x-layouts.app title="Kategori item">
    <x-page-head title="Kategori item" meta="Kategori menentukan cara penyusutan aset baru: metode, umur manfaat dan nilai sisa. Kelompok fiskal mengikuti PMK 72 tahun 2023.">
        @if ($canEdit)<button type="button" class="btn btn-primary" data-open="category" data-action="{{ route('asset.categories.store') }}" data-fill="{{ json_encode(['_method' => 'POST', 'category_id' => ''] + $blank) }}"><x-icon name="plus" class="size-4" />Tambah kategori</button>@endif
    </x-page-head>

    <div class="panel">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kategori</th><th>Penyusutan</th><th>Umur manfaat</th><th>Nilai sisa</th><th>Kelompok fiskal</th><th class="text-right">Item</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @forelse ($categories as $category)
                        <tr @class(['text-muted' => ! $category->is_active])>
                            <td class="min-w-52"><b>{{ $category->name }}</b><span class="block text-xs text-muted"><span class="num">{{ $category->code }}</span>{{ $category->description ? ', '.$category->description : '' }}{{ $category->is_active ? '' : ', tidak dipakai' }}</span></td>
                            <td class="whitespace-nowrap">{{ AssetCategory::METHODS[$category->depreciation_method] ?? $category->depreciation_method }}</td>
                            <td class="num whitespace-nowrap">{{ $category->depreciation_method === 'none' ? '–' : $category->useful_life_months.' bulan' }}@if ($category->depreciation_method !== 'none' && $category->useful_life_months % 12 === 0)<span class="block text-xs text-muted">{{ $category->useful_life_months / 12 }} tahun</span>@endif</td>
                            <td class="num">{{ str_replace('.', ',', (string) (float) $category->residual_percent) }}%</td>
                            <td class="whitespace-nowrap">{{ AssetCategory::FISCAL_GROUPS[$category->fiscal_group][0] ?? '–' }}</td>
                            <td class="num text-right"><a class="link" href="{{ route('asset.items', ['category' => $category->id]) }}">{{ $category->items_count }}</a></td>
                            <td class="text-right">
                                @if ($canEdit)<button type="button" class="btn" data-open="category" data-action="{{ route('asset.categories.update', $category) }}" data-fill="{{ json_encode(['_method' => 'PUT', 'category_id' => $category->id, 'heading' => 'Ubah '.$category->name] + $category->only(['code', 'name', 'description', 'depreciation_method', 'fiscal_group', 'useful_life_months', 'residual_percent', 'is_active'])) }}">Ubah</button>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12! text-center text-muted">Belum ada kategori.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($canEdit)
        <dialog id="category" class="box" aria-label="Kategori item" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ $editing ? route('asset.categories.update', $editing) : route('asset.categories.store') }}" class="p-4" data-fiscal-life>
                @csrf
                <input type="hidden" name="_method" value="{{ $editing ? 'PUT' : 'POST' }}">
                <input type="hidden" name="category_id" value="{{ $editing }}">
                <h2 class="text-base font-bold" data-text="heading">{{ $editing ? 'Ubah kategori' : 'Tambah kategori' }}</h2>
                <div class="mt-4 grid grid-cols-2 gap-4">
                    <x-field name="name" label="Nama kategori"><x-input name="name" required /></x-field>
                    <x-field name="code" label="Kode" hint="Awalan nomor aset, misalnya LPT."><x-input name="code" required maxlength="20" class="uppercase" /></x-field>
                    <x-field name="description" label="Keterangan" optional class="col-span-2"><x-input name="description" /></x-field>
                    <x-field name="depreciation_method" label="Metode penyusutan"><x-select name="depreciation_method" :options="AssetCategory::METHODS" value="straight_line" /></x-field>
                    <x-field name="fiscal_group" label="Kelompok fiskal" optional><x-select name="fiscal_group" :options="$fiscal" empty="Bukan kelompok fiskal" value="1" data-fiscal /></x-field>
                    <x-field name="useful_life_months" label="Umur manfaat (bulan)" hint="Terisi otomatis saat kelompok fiskal dipilih."><x-input name="useful_life_months" type="number" min="1" max="600" value="48" required /></x-field>
                    <x-field name="residual_percent" label="Nilai sisa (%)"><x-input name="residual_percent" type="number" min="0" max="90" step="0.01" value="0" required /></x-field>
                    <label class="col-span-2 flex items-center gap-2.5 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(old('_token') ? old('is_active') : true)> Kategori masih dipakai</label>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan kategori</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
