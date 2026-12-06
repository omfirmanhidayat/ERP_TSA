@php use App\Services\DatabaseBrowser; @endphp
<x-layouts.app title="Database">
    <x-page-head title="Database" :meta="number_format($total, 0, ',', '.').' tabel · '.number_format($rows, 0, ',', '.').' baris · '.DatabaseBrowser::size($size ?: null).'. Buka tabel untuk melihat isinya dan menghapus baris yang tidak dibutuhkan.'">
        <a href="{{ route('superuser.diagram') }}" class="btn"><x-icon name="flow" class="size-4" />Diagram database</a>
    </x-page-head>

    <p class="mb-3 flex items-start gap-2.5 rounded-md border border-amber-ink/20 bg-amber-soft px-4 py-2.5 text-sm text-ink">
        <x-icon name="warn" class="mt-0.5 size-4 text-amber-ink" />
        <span>Data yang dihapus di sini <b class="font-semibold">tidak bisa dikembalikan</b>. Buat cadangan database dulu sebelum membersihkan dalam jumlah besar. Tabel bergembok hanya bisa dilihat agar akun dan akses tetap berjalan.</span>
    </p>

    <section id="bersihkan" class="panel mb-3">
        <div class="panel-head"><h2 class="panel-title">Bersihkan cepat</h2><span class="text-xs text-muted">Menghapus data lama yang aman dibuang</span></div>
        <div class="grid gap-px overflow-hidden rounded-b-lg bg-line-2 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($cleanups as $key => $cleanup)
                <form method="POST" action="{{ route('superuser.database.cleanup', $key) }}" class="flex items-start gap-3 bg-surface p-4" data-confirm="Hapus {{ number_format($cleanup['rows'], 0, ',', '.') }} baris {{ strtolower($cleanup['title']) }}? Data ini tidak bisa dikembalikan.">
                    @csrf
                    <span @class(['flex size-9 shrink-0 items-center justify-center rounded-full', 'bg-fiber-soft text-fiber-ink' => $cleanup['rows'] > 0, 'bg-mist text-muted' => $cleanup['rows'] === 0])><x-icon name="sparkle" class="size-4" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold">{{ $cleanup['title'] }}</span>
                        <span class="block text-xs text-muted">{{ $cleanup['detail'] }}</span>
                        <span class="num mt-1 block text-xs {{ $cleanup['rows'] > 0 ? 'text-ink' : 'text-muted' }}">{{ $cleanup['rows'] > 0 ? number_format($cleanup['rows'], 0, ',', '.').' baris siap dibersihkan' : 'Sudah bersih' }}</span>
                    </span>
                    <button class="btn shrink-0" @disabled($cleanup['rows'] === 0)>Bersihkan</button>
                </form>
            @endforeach
        </div>
    </section>

    <form method="GET" class="mb-3 flex max-w-md gap-2" role="search">
        <label class="sr-only" for="cari-tabel">Cari tabel</label>
        <input id="cari-tabel" type="search" name="q" value="{{ $search }}" class="input" placeholder="Cari tabel, misalnya absensi atau notifications">
        <button class="btn"><x-icon name="search" class="size-4" />Cari</button>
    </form>

    @forelse ($groups as $group => $tables)
        <section class="panel mb-3">
            <div class="panel-head"><h2 class="panel-title">{{ $group }}</h2><span class="num text-xs text-muted">{{ $tables->count() }} tabel</span></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tabel</th><th class="text-right">Baris</th><th class="hidden text-right sm:table-cell">Ukuran</th><th class="w-0"></th></tr></thead>
                    <tbody>
                        @foreach ($tables as $table)
                            <tr data-row>
                                <td>
                                    <a href="{{ route('superuser.database.show', $table->name) }}" class="font-medium" data-main>{{ $table->label }}</a>@unless ($table->known)<span class="ml-1.5 rounded-full bg-fiber-soft px-1.5 py-px text-[10px] font-semibold text-fiber-ink" title="Tabel baru, belum diberi nama di portal">Baru</span>@endunless
                                    <span class="block font-mono text-xs text-muted">{{ $table->name }}</span>
                                </td>
                                <td class="num text-right">{{ number_format($table->rows, 0, ',', '.') }}</td>
                                <td class="num hidden text-right text-muted sm:table-cell">{{ DatabaseBrowser::size($table->size) }}</td>
                                <td class="text-right whitespace-nowrap">
                                    @if ($table->locked)
                                        <span class="inline-flex items-center gap-1 text-xs text-muted" title="Hanya bisa dilihat"><x-icon name="lock" class="size-3.5" />Dikunci</span>
                                    @else
                                        <x-icon name="right" class="size-4 text-muted" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <p class="panel px-5 py-10 text-center text-sm text-muted">Tidak ada tabel yang cocok dengan "{{ $search }}".</p>
    @endforelse
</x-layouts.app>
