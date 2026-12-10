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
