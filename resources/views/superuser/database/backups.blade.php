<x-layouts.app title="Backup database">
    <x-page-head title="Backup database" meta="Jadwalkan pencadangan dan unduh salinan database yang tersimpan.">
        <form method="post" action="{{ route('superuser.database-backups.create') }}">
            @csrf
            <button class="btn btn-primary" type="submit"><x-icon name="database" /> Backup sekarang</button>
        </form>
    </x-page-head>

    <section class="panel mb-5">
        <div class="panel-head">
            <h2 class="panel-title">Jadwal otomatis</h2>
            @if ($heartbeat)
                <span class="text-sm text-muted">Terakhir diperiksa {{ \Carbon\CarbonImmutable::parse($heartbeat)->setTimezone(config('database-backup.timezone'))->format('H:i') }} WIB</span>
            @else
                <span class="text-sm text-muted">Belum ada pemeriksaan jadwal terbaru</span>
            @endif
        </div>
        <form class="p-5" method="post" action="{{ route('superuser.database-backups.settings') }}">
            @csrf
            @method('PUT')
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-field name="frequency" label="Frekuensi"><x-select name="frequency" :options="\App\Services\DatabaseBackups::FREQUENCIES" :value="$options['frequency']" required /></x-field>
                <x-field name="time" label="Jam backup (WIB)"><x-input name="time" type="time" :value="$options['time']" required /></x-field>
                <x-field name="weekday" label="Hari untuk jadwal mingguan"><x-select name="weekday" :options="\App\Services\DatabaseBackups::WEEKDAYS" :value="$options['weekday']" required /></x-field>
                <x-field name="month_day" label="Tanggal untuk jadwal bulanan"><x-select name="month_day" :options="array_combine(range(1, 28), range(1, 28))" :value="$options['month_day']" required /></x-field>
            </div>
            <div class="mt-5 flex flex-wrap items-center gap-4">
                <button class="btn btn-primary" type="submit">Simpan jadwal</button>
                <p class="text-sm text-muted">Jadwal yang terlewat diproses saat pemeriksa jadwal berjalan kembali.</p>
            </div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-head"><h2 class="panel-title">Riwayat backup</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Nama berkas</th><th>Dibuat (WIB)</th><th>Ukuran</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse ($files as $name => $file)
                        <tr>
                            <td class="font-medium">{{ $name }}</td>
                            <td>{{ $file['date']->format('d/m/Y H:i') }}</td>
                            <td>{{ \App\Services\DatabaseBrowser::size($file['size']) }}</td>
                            <td><a class="btn" href="{{ route('superuser.database-backups.download', $name) }}" aria-label="Unduh {{ $name }}"><x-icon name="download" /> Unduh</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-8 text-center text-muted">Belum ada backup database.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.app>

