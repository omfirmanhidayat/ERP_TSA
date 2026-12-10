<x-layouts.app title="Data dummy">
    <x-page-head title="Data dummy" meta="Bersihkan data simulasi per modul saat beralih ke data aktual.">
        <a class="btn" href="{{ route('superuser.database-backups') }}"><x-icon name="database" /> Backup database</a>
    </x-page-head>

    <p class="mb-5 text-sm text-muted">Data yang masih terkait dengan transaksi lain, akun Super Admin, atau dokumen SPK tetap tersimpan. Untuk melepas relasi antarmodul, periksa Accounting dan Aset sebelum membersihkan Project atau HRIS.</p>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($previews as $module => $preview)
            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">{{ $preview['label'] }}</h2></div>
                <div class="space-y-4 p-5">
                    <dl class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <dt class="text-muted">Siap dihapus</dt>
                            <dd class="mt-1 text-2xl tabular-nums">{{ number_format($preview['eligible'], 0, ',', '.') }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted">Dilindungi</dt>
                            <dd class="mt-1 text-2xl tabular-nums">{{ number_format($preview['blocked'], 0, ',', '.') }}</dd>
                        </div>
                    </dl>
                    @if ($preview['eligible'])
                        <form action="{{ route('superuser.demo-data.destroy', $module) }}" method="post"
                              class="flex flex-wrap items-end gap-3" autocomplete="off"
                              data-confirm="Hapus data dummy {{ $preview['label'] }}? Penghapusan ini permanen.">
                            @csrf
                            @method('DELETE')
                            <div class="grow">
                                <label class="label" for="confirmation-{{ $module }}">Ketik <strong>{{ $module }}</strong> untuk konfirmasi</label>
                                <input class="input w-full" id="confirmation-{{ $module }}" name="confirmation" required spellcheck="false">
                            </div>
                            <button class="btn btn-danger" type="submit"><x-icon name="trash" /> Hapus data dummy</button>
                        </form>
                    @endif
                </div>
            </section>
        @endforeach
    </div>

    <p class="mt-5 text-sm text-muted">Persediaan mengikuti data Accounting. Modul Laporan mengikuti data dari modul sumber.</p>
</x-layouts.app>

