<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">{{ $month->translatedFormat('F Y') }}</h2>
        <div class="flex flex-wrap items-center gap-2">
            <a class="btn-icon" href="{{ route('project.show', [$project, 'tab' => 'calendar', 'month' => $month->subMonth()->format('Y-m')]) }}" aria-label="Bulan sebelumnya"><x-icon name="left" /></a>
            <a class="btn-icon" href="{{ route('project.show', [$project, 'tab' => 'calendar', 'month' => $month->addMonth()->format('Y-m')]) }}" aria-label="Bulan berikutnya"><x-icon name="right" /></a>
            @can('project.plan.manage')<a class="btn" href="{{ route('project.show', [$project, 'tab' => 'timeline']) }}">Atur jadwal</a>@endcan
        </div>
    </div>
    <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-line-2 p-4">
        <input type="hidden" name="tab" value="calendar">
        <x-field name="month" label="Pilih bulan"><x-input name="month" type="month" :value="$month->format('Y-m')" required /></x-field>
        <button class="btn">Tampilkan</button>
    </form>

    <div class="hidden lg:block">
        <div class="grid grid-cols-7 border-b border-line-2 bg-mist">
            @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $weekday)<div class="p-2 text-center text-xs font-semibold text-muted">{{ $weekday }}</div>@endforeach
        </div>
        @foreach ($weeks as $week)
            <div class="grid grid-cols-7 gap-px border-b border-line-2 bg-line-2">
                @foreach ($week as $day)
                    @php($events = $eventsByDay->get($day->toDateString(), collect()))
                    <div @class(['min-h-24 min-w-0 bg-surface p-2', 'text-muted' => ! $day->isSameMonth($month)])>
                        <time datetime="{{ $day->toDateString() }}" @if ($day->isSameDay($today)) aria-current="date" @endif
                            @class(['num mb-1 inline-flex size-6 items-center justify-center rounded-full text-xs', 'bg-fiber text-white' => $day->isSameDay($today)])>{{ $day->day }}</time>
                        @foreach ($events->take(3) as [, $label])
                            <a href="#agenda-{{ $day->toDateString() }}" class="mb-1 block truncate rounded bg-fiber-soft px-1.5 py-0.5 text-xs text-fiber-ink" title="{{ $label }}">{{ $label }}</a>
                        @endforeach
                        @if ($events->count() > 3)
                            <a href="#agenda-{{ $day->toDateString() }}" class="link text-xs">+{{ $events->count() - 3 }} lainnya</a>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    <div class="divide-y divide-line-2">
        @forelse ($eventsByDay as $date => $events)
            <div id="agenda-{{ $date }}" class="grid scroll-mt-16 gap-2 px-4 py-3 sm:grid-cols-[10rem_1fr]">
                <time class="text-sm font-semibold" datetime="{{ $date }}">{{ \Carbon\CarbonImmutable::parse($date)->translatedFormat('D, j M Y') }}</time>
                <ul class="space-y-1 text-sm">
                    @foreach ($events as [, $label, $kind, $id])
                        <li class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-fiber-soft px-2 py-0.5 text-xs text-fiber-ink">{{ \App\Services\ProjectSchedule::KINDS[$kind] }}</span>
                            <span>{{ $label }}</span>
                            @if ($id && auth()->user()->can('project.plan.manage'))
                                <a class="link text-xs" href="{{ route('project.milestones.edit', [$project, $id]) }}">Ubah</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <p class="p-4 text-sm text-muted">Belum ada agenda atau target pada bulan ini.</p>
        @endforelse
    </div>
</section>
