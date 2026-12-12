<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Gantt Chart</h2>
        @can('project.plan.manage')<a class="btn" href="{{ route('project.show', [$project, 'tab' => 'timeline']) }}">Atur jadwal</a>@endcan
    </div>
    <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-line-2 p-4">
        <input type="hidden" name="tab" value="gantt">
        <x-field name="month" label="Bulan" optional><x-input name="month" type="month" :value="$month?->format('Y-m')" /></x-field>
        <button class="btn">Tampilkan</button>
        @if ($month)<a class="btn" href="{{ route('project.show', [$project, 'tab' => 'gantt']) }}">Semua jadwal</a>@endif
    </form>
    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-xs text-muted">
        <p>{{ $from->translatedFormat('j M Y') }} – {{ $to->translatedFormat('j M Y') }}</p>
        <p class="flex flex-wrap items-center gap-2"><span class="size-2 rounded-full bg-fiber"></span> Terbuka <span class="size-2 rounded-full bg-ok"></span> Selesai</p>
    </div>
    <div class="table-wrap">
        <table class="table min-w-[42rem]">
            <thead>
                <tr>
                    <th class="w-56">Pekerjaan / milestone</th>
                    <th>
                        <div class="flex justify-between gap-3 normal-case">
                            @foreach ($ticks as $tick)<span>{{ $tick->translatedFormat('j M') }}</span>@endforeach
                        </div>
                    </th>
                </tr>
            </thead>
            <tbody>
                @forelse ($plot as $row)
                    <tr>
                        <td>
                            <span class="font-semibold">{{ $row->name }}</span>
                            <span class="block text-xs text-muted">{{ $row->starts_on ?? $row->due_on }}{{ $row->starts_on && $row->starts_on !== $row->due_on ? ' – '.$row->due_on : '' }}</span>
                        </td>
                        <td>
                            <div class="relative h-5 rounded-lg bg-mist ring-1 ring-line-2" aria-label="{{ $row->completed_on ? 'Selesai' : 'Terbuka' }}">
                                <span @class(['absolute inset-y-1 rounded-full', 'bg-ok' => $row->completed_on, 'bg-fiber' => ! $row->completed_on])
                                    style="left: {{ $row->offset }}%; width: {{ $row->width }}%; min-width: 2px"></span>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="text-muted">Belum ada pekerjaan atau milestone pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($plot->hasPages())<div class="p-4">{{ $plot->links() }}</div>@endif
</section>
