@php
    use App\Services\ProjectClosing;
    use App\Services\ProjectOrders;

    $date = fn ($value) => \Carbon\CarbonImmutable::parse($value)->translatedFormat('j F Y');
    $rupiah = fn ($value) => 'Rp'.number_format((int) $value, 0, ',', '.');
    $model = ProjectOrders::billingModel($project);
    $client = $project->displayedClient() ?? 'Client';
@endphp
<x-layouts.app :title="'BA Rekonsiliasi '.$recon->number">
    <div class="no-print mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3">
        <a href="{{ route('project.show', [$project, 'tab' => 'recon', 'recon' => $recon->id]) }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink"><x-icon name="left" class="size-4" />Rekonsiliasi</a>
        <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    <article class="panel print-sheet accounting-print mx-auto max-w-3xl text-[13px]">
        @include('accounting::print-letterhead', ['heading' => 'Berita Acara Rekonsiliasi', 'number' => $recon->number])
        <div class="grid gap-3 p-5 sm:px-8">
            <p>Rekonsiliasi pekerjaan <b>{{ $project->code }} · {{ $project->name }}</b> antara {{ $client }} dan pelaksana untuk periode <b>{{ $date($recon->period_start) }}</b> sampai <b>{{ $date($recon->period_end) }}</b> (cut-off), model penagihan {{ ProjectOrders::BILLING_MODELS[$model] }}.</p>
            @if ($recon->status !== 'agreed')<p class="rounded bg-amber-soft p-2 text-amber-ink">Draf: belum disepakati client.</p>@endif
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Hasil</th><th class="text-right">Jumlah</th><th class="text-right">Nilai</th><th class="text-right">Denda / penalti</th></tr></thead>
            <tbody>
                @if ($model === 'flat_active')
                    <tr><td>Pelanggan aktif</td><td class="num text-right">{{ number_format((int) $recon->active_count, 0, ',', '.') }}</td><td class="num text-right">{{ $invoice ? $rupiah($invoice['gross']) : '—' }}</td><td class="num text-right">{{ $invoice ? $rupiah($invoice['penalty']) : '—' }}</td></tr>
                @endif
                @foreach (ProjectClosing::RESULTS as $key => $label)
                    @if ($summary->has($key))
                        <tr><td>{{ $label }}</td><td class="num text-right">{{ $summary[$key]->total }}</td><td class="num text-right">{{ $key === 'valid' ? $rupiah($summary[$key]->amount) : '—' }}</td><td class="num text-right">{{ $key === 'valid' ? $rupiah($summary[$key]->penalty) : '—' }}</td></tr>
                    @endif
                @endforeach
            </tbody>
            @if ($invoice)
                <tfoot><tr><th>Nilai ditagih</th><th></th><th class="num text-right">{{ $rupiah($invoice['gross']) }}</th><th class="num text-right">{{ $rupiah($invoice['net']) }} bersih</th></tr></tfoot>
            @endif
        </table></div>
        @if ($sla['tickets'])
            <p class="border-t border-line-2 px-5 py-3 sm:px-8">SLA periode ini: {{ $sla['tickets'] }} tiket, {{ $sla['closed'] }} ditutup, MTTR {{ $sla['mttr_hours'] ?? '—' }} jam, kepatuhan penyelesaian {{ $sla['resolution_percent'] ?? '—' }}%{{ $project->sla_target_percent ? ' (target '.(float) $project->sla_target_percent.'%)' : '' }}, {{ $sla['late'] }} tiket lewat SLA.</p>
        @endif
        @if ($devices['devices'])
            <p class="border-t border-line-2 px-5 py-3 sm:px-8">Perangkat dismantle: {{ $devices['retrieved'] }} dari {{ $devices['devices'] }} perangkat berhasil ditarik untuk {{ $devices['orders'] }} order; {{ $devices['missing']->count() }} belum kembali{{ $devices['penalty'] ? ', penalti '.$rupiah($devices['penalty']) : '' }}.</p>
        @endif
        @if ($recon->notes)<p class="border-t border-line-2 px-5 py-3 sm:px-8"><span class="text-muted">Catatan:</span> {{ $recon->notes }}</p>@endif
        <p class="px-5 pt-3 sm:px-8">Order berstatus pending atau tidak ada di data ISP dibawa ke rekonsiliasi periode berikutnya.</p>
        <div class="grid grid-cols-2 gap-8 p-5 text-center sm:px-8">
            @foreach (['Client' => $recon->client_signer ?? $client, 'Pelaksana' => config('app.name')] as $role => $party)
                <div><p class="text-muted">{{ $role }}</p><p class="font-semibold">{{ $party }}</p><div class="h-20"></div><p class="mx-auto w-48 border-t border-ink pt-1 text-xs text-muted">{{ $recon->agreed_on ? $date($recon->agreed_on) : 'Nama & tanggal' }}</p></div>
            @endforeach
        </div>
    </article>
</x-layouts.app>
