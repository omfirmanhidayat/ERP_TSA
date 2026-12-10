@php
    use App\Models\PayrollPeriod;
    $money = fn (?int $amount): string => $amount === null ? '—' : 'Rp '.number_format($amount, 0, ',', '.');
    $format = fn (int|float $value): string => number_format((float) $value, 0, ',', '.');
    $projectCount = $summary['project_entries']->pluck('project_id')->unique()->count();
    $individualTotalCount = $summary['individual_count'] + $summary['legacy_count'];
@endphp

<x-page-head :title="'Bonus WO '.$period->title()" :back="route('hris.payroll.show', $period)" :back-label="'Gaji '.$period->title()"
    meta="1. Atur skema project atau individu · 2. Catat jumlah WO periode ini · 3. Hitung gaji agar masuk ke slip.">
    <x-payroll-status :status="$period->status" />
    @if ($canEdit && $period->isOpen() && ($summary['recipients'] > 0 || $summary['has_payroll_items']))
        <form method="POST" action="{{ route('hris.payroll.calculate', $period) }}">
            @csrf
            <button class="btn {{ $period->status === 'draft' ? 'btn-primary' : '' }}" type="submit">
                <x-icon name="check" class="size-4" />
                {{ $period->status === 'draft' && ! $summary['has_payroll_items'] ? 'Hitung gaji' : 'Hitung ulang gaji' }}
            </button>
        </form>
    @endif
</x-page-head>

@if (! $period->isOpen())
    <div class="panel mb-4 flex flex-wrap items-center justify-between gap-3 border-amber/35 bg-amber-soft/60 px-5 py-3 text-[13px]" role="status">
        <div class="flex items-center gap-2.5">
            <x-icon name="lock" class="size-4 shrink-0 text-amber-ink" />
            <span>Periode gaji berstatus <b>{{ PayrollPeriod::STATUSES[$period->status] ?? $period->status }}</b> sehingga catatan Bonus WO terkunci.</span>
        </div>
        <a class="link font-medium" href="{{ route('hris.payroll.show', $period) }}">Buka halaman periode gaji</a>
    </div>
@elseif ($period->status === 'draft' && $summary['has_payroll_items'])
    <div class="panel mb-4 flex flex-wrap items-center justify-between gap-3 border-amber/35 bg-amber-soft/60 px-5 py-3 text-[13px]" role="status">
        <div class="flex items-center gap-2.5">
            <x-icon name="warn" class="size-4 shrink-0 text-amber-ink" />
            <span>Data Bonus WO berubah setelah perhitungan terakhir. Jalankan <b>Hitung ulang gaji</b> agar slip gaji periode ini diperbarui.</span>
        </div>
        @if ($canEdit)
            <form method="POST" action="{{ route('hris.payroll.calculate', $period) }}">
                @csrf
                <button class="btn btn-primary" type="submit"><x-icon name="check" class="size-4" /> Hitung ulang sekarang</button>
            </form>
        @endif
    </div>
@endif

<section class="panel mb-4">
    <dl class="grid grid-cols-2 divide-y divide-line-2 sm:grid-cols-4 sm:divide-x sm:divide-y-0">
        <div class="px-5 py-3.5">
            <dt class="text-xs font-medium text-muted">Penerima aktif</dt>
            <dd class="num mt-0.5 text-lg font-semibold">{{ $format($summary['recipients']) }} <span class="text-xs font-normal text-muted">karyawan</span></dd>
            <span class="block text-xs text-muted">{{ $summary['tier_base_count'] > 0 ? $format($summary['tier_base_count']).' pakai gaji pokok tier' : 'Gaji pokok reguler' }}</span>
        </div>
        <div class="px-5 py-3.5">
            <dt class="text-xs font-medium text-muted">Total WO periode ini</dt>
            <dd class="num mt-0.5 text-lg font-semibold">{{ $format($summary['total_wo']) }} <span class="text-xs font-normal text-muted">WO</span></dd>
            <span class="block text-xs text-muted">{{ $projectCount }} project · {{ $format($summary['individual_count']) }} individu</span>
        </div>
        <div class="px-5 py-3.5">
            <dt class="text-xs font-medium text-muted">Total Bonus WO</dt>
            <dd class="num mt-0.5 text-lg font-semibold text-fiber-ink">{{ $money($summary['total_bonus']) }}</dd>
            <span class="block text-xs text-muted">Masuk komponen penghasilan</span>
        </div>
        <div class="px-5 py-3.5">
            <dt class="text-xs font-medium text-muted">Rincian sumber</dt>
            <dd class="num mt-0.5 text-sm font-semibold">Project: {{ $money($summary['project_bonus']) }}</dd>
            <span class="num block text-xs text-muted">Per karyawan: {{ $money($summary['individual_bonus']) }}</span>
        </div>
    </dl>
    <nav class="tabs border-t border-line-2" aria-label="Mode pencatatan Bonus WO">
        <a class="tab" href="{{ route('hris.payroll.wo-bonuses.index', $period) }}" @if ($mode === 'project') aria-current="page" @endif>
            <x-icon name="flow" class="size-4" />
            <span>Per Project</span>
            <span class="num rounded-full bg-pill px-2 py-0.5 text-xs">{{ $projectCount }}</span>
        </a>
        <a class="tab" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'legacy' => 1]) }}" @if ($mode === 'individual') aria-current="page" @endif>
            <x-icon name="user" class="size-4" />
            <span>Per Karyawan (Non-Project)</span>
            <span class="num rounded-full bg-pill px-2 py-0.5 text-xs">{{ $individualTotalCount }}</span>
        </a>
    </nav>
</section>
