@php
    $canFees = auth()->user()->can('project.fees.manage');
    $showAmounts = auth()->user()->can('project.amounts.view');
    $rupiah = fn ($value) => $showAmounts ? 'Rp'.number_format((int) $value, 0, ',', '.') : 'Rp •••';
@endphp
@error('fees')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror
<form method="GET" data-filter class="panel mb-3 flex flex-wrap items-center gap-2 p-3">
    <input type="hidden" name="tab" value="fees">
    <label class="text-[13px] font-semibold" for="fee-month">Bulan</label>
    <input id="fee-month" type="month" name="month" value="{{ $month->format('Y-m') }}" class="input input-sm w-auto">
    <button class="btn">Tampilkan</button>
</form>
<div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_20rem]">
    <section class="panel min-w-0">
        <div class="panel-head"><div><h2 class="panel-title">Rekap fee teknisi {{ $month->translatedFormat('F Y') }}</h2>
            <p class="text-xs text-muted">WO valid dari rekon yang disepakati (atau WO lulus QC bila belum ada rekon) dikurangi {{ $project->reject_deduction ?? 1 }} WO per reject QC/ISP. Fee mengikuti skema Bonus WO project di Payroll HRIS.</p></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Teknisi</th><th class="text-right">Valid</th><th class="text-right">Reject</th><th class="text-right">WO dibayar</th><th class="text-right">Estimasi fee</th></tr></thead>
            <tbody>
                @forelse ($fees as $row)
                    <tr><td>{{ $row->name }}</td><td class="num text-right">{{ $row->valid }}</td><td @class(['num text-right', 'text-danger' => $row->rejects > 0])>{{ $row->rejects }}</td><td class="num text-right font-semibold">{{ $row->net }}</td><td class="num text-right">{{ $scheme ? $rupiah($row->fee) : '—' }}</td></tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada WO selesai milik teknisi pada bulan ini.</td></tr>
                @endforelse
            </tbody>
            @if ($fees->isNotEmpty())
                <tfoot><tr><th>Total</th><th class="num text-right">{{ $fees->sum('valid') }}</th><th class="num text-right">{{ $fees->sum('rejects') }}</th><th class="num text-right">{{ $fees->sum('net') }}</th><th class="num text-right">{{ $scheme ? $rupiah($fees->sum('fee')) : '—' }}</th></tr></tfoot>
            @endif
        </table></div>
    </section>
    <section class="panel self-start">
        <div class="panel-head"><h2 class="panel-title">Kirim ke Payroll</h2></div>
        <div class="grid gap-3 p-4 text-sm">
            <p class="text-muted">Jumlah WO dibayar masuk ke Bonus WO periode gaji, lalu mengikuti persetujuan Payroll dan tampil di slip gaji.</p>
            @if (! $scheme)<p class="text-amber-ink">Skema Bonus WO project ini belum disimpan di Payroll HRIS.</p>@endif
            @if ($canFees && $periods)
                <form method="POST" action="{{ route('project.fees.send', $project) }}" class="grid gap-3" data-confirm="Kirim jumlah WO ke periode gaji yang dipilih? Jumlah sebelumnya di periode itu diganti.">
                    @csrf
                    <x-field name="payroll_period_id" label="Periode gaji"><x-select name="payroll_period_id" :options="$periods" required /></x-field>
                    <button class="btn btn-primary justify-center" @disabled(! $scheme)><x-icon name="send" class="size-4" />Kirim jumlah WO</button>
                </form>
            @elseif (! $periods)
                <p class="text-muted">Tidak ada periode gaji draf, atau Modul HRIS belum terhubung dengan Project.</p>
            @endif
        </div>
    </section>
</div>
