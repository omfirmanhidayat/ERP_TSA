@php
    $started = $project->starts_on->toDateString();
    $projectPeriod = ['project_id' => $project->id, 'from' => $started, 'to' => max(today()->toDateString(), $started)];
@endphp
<div class="mb-3 flex flex-wrap justify-end gap-2">
    <a class="btn" href="{{ route('project.rab.index', ['project_id' => $project->id, 'tab' => 'comparison']) }}"><x-icon name="wallet" class="size-4" />RAB vs Aktual</a>
</div>
<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
    @foreach (['Pagu anggaran' => $project->budget, 'Beban aktual' => $expense, 'Sisa pagu' => $project->budget - $expense, 'Kas keluar operasional & investasi' => $cashOut] as $label => $amount)
        <div class="panel min-w-0 p-4"><p class="text-sm text-muted">{{ $label }}</p><strong class="num mt-1 block break-words text-xl">{{ $money($amount) }}</strong></div>
    @endforeach
</div>
<section class="panel mb-4">
    <div class="panel-head">
        <div><h2 class="panel-title">Biaya per kategori</h2><p class="text-xs text-muted">Jurnal beban project dikelompokkan menurut kategori RAB dari akun bebannya.</p></div>
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Kategori</th><th class="text-right">RAB</th><th class="text-right">Aktual</th><th class="text-right">Selisih</th><th class="w-40">Serapan</th></tr></thead>
        <tbody>
            @forelse ($costCategories as $row)
                @php($used = $row['planned'] > 0 ? (int) round(100 * $row['actual'] / $row['planned']) : null)
                <tr>
                    <td class="font-semibold">{{ $row['label'] }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $money($row['planned']) }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $money($row['actual']) }}</td>
                    <td @class(['num text-right whitespace-nowrap', 'font-semibold text-danger' => $row['actual'] > $row['planned']])>{{ $money($row['planned'] - $row['actual']) }}</td>
                    <td>@if ($used !== null)<div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-mist"><div @class(['h-1.5 rounded-full', 'bg-danger' => $used > 100, 'bg-fiber' => $used <= 100]) style="width: {{ min(100, $used) }}%"></div></div><span class="num text-xs">{{ $used }}%</span></div>@else<span class="text-xs text-muted">Tanpa RAB</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada RAB maupun beban yang diposting ke project ini.</td></tr>
            @endforelse
        </tbody>
        @if ($costCategories->isNotEmpty())
            <tfoot><tr class="font-semibold"><td>Total</td><td class="num text-right">{{ $money($costCategories->sum('planned')) }}</td><td class="num text-right">{{ $money($costCategories->sum('actual')) }}</td><td class="num text-right">{{ $money($costCategories->sum('planned') - $costCategories->sum('actual')) }}</td><td></td></tr></tfoot>
        @endif
    </table></div>
</section>
<section class="panel mb-4">
    <div class="panel-head"><h2 class="panel-title">Jurnal terposting</h2><a class="btn" href="{{ route('accounting.section', ['ledger', ...$projectPeriod]) }}">Buka General Ledger</a></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Sumber</th><th class="text-right">Nominal jurnal</th></tr></thead>
        <tbody>
            @forelse ($journals as $journal)
                <tr><td class="whitespace-nowrap">{{ $journal->date }}</td><td>{{ $journal->description }}</td><td>{{ $journal->source }}</td><td class="num text-right">{{ $money($journal->total) }}</td></tr>
            @empty
                <tr><td colspan="4" class="text-muted">Belum ada jurnal yang diposting ke project ini.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if ($journals->hasPages())<div class="p-4">{{ $journals->links() }}</div>@endif
</section>
<section class="panel">
    <div class="panel-head"><h2 class="panel-title">Anggaran per akun</h2><a class="btn" href="{{ route('accounting.section', ['budgeting', ...$projectPeriod]) }}">Buka Budgeting</a></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Bulan</th><th>Akun</th><th class="text-right">Anggaran</th></tr></thead>
        <tbody>
            @forelse ($budgets as $row)
                <tr><td>{{ substr($row->month, 0, 7) }}</td><td>{{ $row->code }} · {{ $row->name }}</td><td class="num text-right">{{ $money($row->amount) }}</td></tr>
            @empty
                <tr><td colspan="3" class="text-muted">Belum ada anggaran per akun untuk project ini.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
