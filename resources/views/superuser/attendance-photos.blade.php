@php use App\Services\AttendancePhotoCleaner; use App\Services\DatabaseBrowser; @endphp
<x-layouts.app title="Foto absen">
    <x-page-head title="Foto absen" meta="Foto selfie absen masuk dan pulang memakan ruang penyimpanan paling banyak. Hapus foto lama secara otomatis; jam, lokasi, dan status absennya tetap tersimpan untuk rekap dan payroll." />

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <form method="POST" action="{{ route('superuser.attendance-photos.update') }}" class="panel" data-superuser>
            @csrf
            @method('PUT')
            <div class="panel-head"><h2 class="panel-title">Hapus otomatis</h2><span class="text-xs text-muted">Berjalan setiap hari pukul 01.30</span></div>
            <fieldset class="grid gap-2 p-5">
                <legend class="sr-only">Simpan foto absen selama</legend>
                <label class="choice"><input type="radio" class="check" name="days" value="off" @checked(old('days', $days ? (string) $days : 'off') === 'off')><span class="flex-1">Jangan hapus, simpan selamanya</span></label>
                @foreach (AttendancePhotoCleaner::CHOICES as $choice => $label)
                    <label class="choice">
                        <input type="radio" class="check" name="days" value="{{ $choice }}" @checked(old('days', (string) $days) === (string) $choice)>
                        <span class="flex-1">Hapus foto yang lebih dari {{ $label }}</span>
                        <span class="num text-xs text-muted">{{ number_format($previews[$choice]['photos'], 0, ',', '.') }} foto · {{ DatabaseBrowser::size($previews[$choice]['bytes']) }}</span>
                    </label>
                @endforeach
                @error('days')<p class="error">{{ $message }}</p>@enderror
                <p class="hint mt-1">Angka di kanan: foto yang akan terhapus bila pilihan itu dijalankan hari ini. Foto yang sudah dihapus tidak bisa dikembalikan.</p>
            </fieldset>
            <div class="flex justify-end border-t border-line-2 px-5 py-3"><button class="btn btn-primary">Simpan pengaturan</button></div>
        </form>

        <div class="grid content-start gap-3">
            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Hapus sekarang</h2></div>
                <form method="POST" action="{{ route('superuser.attendance-photos.prune') }}" class="grid gap-3 p-5" data-confirm="Hapus foto absen lama sekarang? Foto yang dihapus tidak bisa dikembalikan.">
                    @csrf
                    <p class="text-sm text-muted">Tidak perlu menunggu jadwal malam. Pilih batasnya lalu hapus.</p>
                    <select name="days" class="input" aria-label="Batas umur foto">
                        @foreach (AttendancePhotoCleaner::CHOICES as $choice => $label)
                            <option value="{{ $choice }}" @selected(($days ?? 90) === $choice)>Lebih dari {{ $label }} ({{ number_format($previews[$choice]['photos'], 0, ',', '.') }} foto)</option>
                        @endforeach
                    </select>
                    <button class="btn btn-danger justify-center"><x-icon name="trash" class="size-4" />Hapus foto lama</button>
                </form>
            </section>
            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Terakhir dijalankan</h2></div>
                <div class="p-5 text-sm">
                    @if ($lastRun)
                        <p class="font-medium">{{ \Illuminate\Support\Carbon::parse($lastRun['at'])->timezone(config('app.timezone'))->translatedFormat('j F Y, H.i') }}</p>
                        <p class="text-muted">{{ number_format($lastRun['photos'], 0, ',', '.') }} foto lebih dari {{ AttendancePhotoCleaner::CHOICES[$lastRun['days']] ?? $lastRun['days'].' hari' }} dihapus · {{ DatabaseBrowser::size($lastRun['bytes']) }}</p>
                    @else
                        <p class="text-muted">Belum pernah ada foto absen yang dihapus.</p>
                    @endif
                    <p class="hint mt-3">Jadwal harian butuh penjadwal Laravel yang berjalan di server (<span class="font-mono">php artisan schedule:work</span>, atau cron <span class="font-mono">schedule:run</span> tiap menit).</p>
                </div>
            </section>
        </div>
    </div>
</x-layouts.app>
