<x-layouts.app title="Diagram database">
    <x-page-head title="Diagram database" :meta="count($diagram['tables']).' tabel dan '.count($diagram['relations']).' relasi. Geser kotak untuk merapikan, geser latar untuk berpindah, gulir untuk memperbesar. Klik dua kali kotak untuk membuka isi tabel.'" :back="route('superuser.database.index')" back-label="Database" />

    <section class="panel overflow-hidden" data-superuser>
        <div class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-2.5">
            <label class="sr-only" for="cari-diagram">Cari tabel</label>
            <input id="cari-diagram" type="search" class="input input-sm max-w-56" placeholder="Cari tabel" list="diagram-tables" data-diagram-search>
            <datalist id="diagram-tables">
                @foreach ($diagram['tables'] as $table)<option value="{{ $table['name'] }}">{{ $table['label'] }}</option>@endforeach
            </datalist>
            <details data-menu class="relative">
                <summary class="btn"><x-icon name="sliders" class="size-4" />Kelompok</summary>
                <div class="absolute left-0 z-30 mt-1 grid w-60 gap-1 rounded-lg border border-line bg-surface p-2 shadow-lg">
                    @foreach ($groups as $group)
                        <label class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-mist"><input type="checkbox" class="check" value="{{ $group }}" checked data-diagram-group>{{ $group }}</label>
                    @endforeach
                </div>
            </details>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="check" data-diagram-keys>Kolom kunci saja</label>
            <span class="ml-auto flex items-center gap-1">
                <button type="button" class="btn-icon" data-diagram-zoom="out" aria-label="Perkecil" title="Perkecil">−</button>
                <span class="num w-12 text-center text-xs text-muted" data-diagram-scale>100%</span>
                <button type="button" class="btn-icon" data-diagram-zoom="in" aria-label="Perbesar" title="Perbesar"><x-icon name="plus" class="size-4" /></button>
                <button type="button" class="btn" data-diagram-fit>Muat layar</button>
                <button type="button" class="btn" data-diagram-reset title="Kembalikan susunan awal">Susun ulang</button>
            </span>
        </div>
        <div class="er-stage" data-diagram data-table-url="{{ route('superuser.database.show', '__table__') }}">
            <div class="er-world" data-diagram-world>
                <svg class="er-lines" data-diagram-lines aria-hidden="true"></svg>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 border-t border-line-2 px-4 py-2 text-xs text-muted">
            <span class="flex items-center gap-1.5"><span class="er-key is-pk">PK</span>Kunci utama</span>
            <span class="flex items-center gap-1.5"><span class="er-key is-fk">FK</span>Kunci tamu (merujuk tabel lain)</span>
            <span class="flex items-center gap-1.5"><svg width="34" height="10" aria-hidden="true"><path d="M2 5h26" class="er-line"/><circle cx="29" cy="5" r="3" class="er-end"/></svg>Banyak → satu</span>
            <span>Arahkan kursor ke tabel untuk menyorot relasinya. Susunan disimpan di browser ini.</span>
        </div>
    </section>

    <script type="application/json" id="diagram-data">@json($diagram)</script>
</x-layouts.app>
