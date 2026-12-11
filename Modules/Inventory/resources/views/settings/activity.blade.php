<x-layouts.app title="Log Aktivitas Inventory">
    <x-page-head title="Log Aktivitas Inventory (Audit Trail)" meta="Jejak setiap transaksi, perubahan master data, persetujuan mobile/web, dan pengaturan modul Inventory.">
        <a href="{{ route('inventory.settings.index') }}" class="btn">Kembali ke Pengaturan</a>
    </x-page-head>

    <section class="panel">
        <div class="panel-head"><h2 class="panel-title">Riwayat Aktivitas ({{ $logs->total() }})</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Waktu</th><th>Akun</th><th>Kanal</th><th>Aktivitas</th><th>Subjek</th><th>Hasil</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="whitespace-nowrap text-xs">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="text-sm font-medium">{{ $log->actor ?? $log->user?->name ?? 'Sistem' }}</td>
                            <td><span class="pill">{{ \App\Models\ActivityLog::CHANNELS[$log->channel] ?? $log->channel }}</span></td>
                            <td>{{ $log->description }}</td>
                            <td class="text-xs text-muted">{{ $log->subject ?: '—' }}</td>
                            <td class="text-xs text-muted">{{ $log->result ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted">Belum ada log aktivitas pada modul Inventory.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $logs->links() }}</div>@endif
    </section>
</x-layouts.app>
