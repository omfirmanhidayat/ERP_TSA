@php use App\Services\DataArchiver; use App\Services\DatabaseBrowser; @endphp
<x-layouts.app title="Arsip data">
    <x-page-head title="Arsip data" meta="Pindahkan data lama ke file ZIP supaya database tetap ringan. Data yang diarsipkan dikemas sebagai CSV (bisa dibuka di Excel) lalu dihapus dari database." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <div class="grid content-start gap-3">
            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">1. Pilih periode</h2><span class="text-xs text-muted">Data sebelum {{ $cutoff->translatedFormat('j F Y') }}</span></div>
                <div class="grid gap-4 p-5">
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Pilihan cepat">
                        @foreach (DataArchiver::PERIODS as $choice => $label)
                            <a href="{{ route('superuser.data-archive', ['months' => $choice]) }}" @class(['btn', 'btn-primary' => $months === $choice]) @if ($months === $choice) aria-current="true" @endif>Lebih dari {{ $label }}</a>
                        @endforeach
                    </div>
                    <form method="GET" action="{{ route('superuser.data-archive') }}" class="flex flex-wrap items-end gap-2">
                        <x-field name="months" label="Atau tulis jumlah bulan" input-id="custom_months">
                            <div class="flex items-center gap-2">
                                <input id="custom_months" type="number" name="months" min="1" max="{{ DataArchiver::MAX_MONTHS }}" value="{{ $months }}" class="input w-28" required>
                                <span class="text-sm text-muted">bulan</span>
                            </div>
                        </x-field>
                        <button class="btn">Hitung</button>
                    </form>
                </div>
            </section>

            <form method="POST" action="{{ route('superuser.data-archive.store') }}" class="panel" data-confirm="Arsipkan data yang lebih dari {{ $months }} bulan? Data itu dihapus dari database setelah file ZIP dibuat.">
                @csrf
                <input type="hidden" name="months" value="{{ $months }}">
                <div class="panel-head"><h2 class="panel-title">2. Pilih data yang diarsipkan</h2><span class="text-xs text-muted">Lebih dari {{ $months }} bulan</span></div>
                <fieldset class="grid gap-2 p-5">
                    <legend class="sr-only">Jenis data</legend>
                    @foreach (DataArchiver::DATASETS as $key => $set)
                        <label class="choice">
                            <input type="checkbox" class="check" name="datasets[]" value="{{ $key }}" @checked(in_array($key, old('datasets', array_keys(DataArchiver::DATASETS)), true))>
                            <span class="flex-1"><span class="block font-medium">{{ $set['label'] }}</span><span class="block text-xs text-muted">{{ $set['detail'] }}</span></span>
                            <span class="num text-xs text-muted">{{ number_format($counts[$key], 0, ',', '.') }} baris</span>
                        </label>
                    @endforeach
                    @error('datasets')<p class="error">{{ $message }}</p>@enderror
                    <p class="hint mt-1">Jurnal, stok, transaksi aset, dan payroll tidak ditawarkan di sini karena saldo dan laporan dihitung dari data itu.</p>
                </fieldset>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-2 px-5 py-3">
                    <p class="text-sm text-muted">Simpan file ZIP-nya di tempat aman sebelum menghapusnya dari server.</p>
                    <button class="btn btn-danger" @disabled(array_sum($counts) === 0)><x-icon name="download" class="size-4" />Arsipkan & hapus</button>
                </div>
            </form>
        </div>

        <section class="panel content-start">
            <div class="panel-head"><h2 class="panel-title">File arsip</h2></div>
            @forelse ($archives as $archive)
                <div class="flex flex-wrap items-center gap-3 border-b border-line-2 px-5 py-3 last:border-b-0">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium">{{ $archive['name'] }}</span>
                        <span class="block text-xs text-muted">{{ $archive['at']->translatedFormat('j F Y, H.i') }} · lebih dari {{ $archive['months'] }} bulan · {{ DatabaseBrowser::size($archive['bytes']) }}</span>
                    </span>
                    <a class="btn" href="{{ route('superuser.data-archive.download', $archive['name']) }}" aria-label="Unduh {{ $archive['name'] }}"><x-icon name="download" class="size-4" />Unduh</a>
                    <form method="POST" action="{{ route('superuser.data-archive.destroy', $archive['name']) }}" data-confirm="Hapus file {{ $archive['name'] }} dari server? Isinya tidak bisa dikembalikan lagi.">
                        @csrf
                        @method('DELETE')
                        <button class="btn-icon" aria-label="Hapus {{ $archive['name'] }}"><x-icon name="trash" class="size-4" /></button>
                    </form>
                </div>
            @empty
                <p class="p-5 text-sm text-muted">Belum ada file arsip.</p>
            @endforelse
        </section>
    </div>
</x-layouts.app>
