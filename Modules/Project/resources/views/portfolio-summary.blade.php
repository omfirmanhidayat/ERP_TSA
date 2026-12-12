@php
    use App\Models\Project;
    $total = $counts->sum();
    $colors = ['planning' => 'bg-soft', 'active' => 'bg-fiber', 'on_hold' => 'bg-amber', 'completed' => 'bg-ok', 'cancelled' => 'bg-danger'];
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Ringkasan portofolio">
    <x-stat label="Total Project" icon="flow" :value="$total" :href="route('project.projects')">Semua status</x-stat>
    <x-stat label="Berjalan" icon="activity" :value="$counts['active'] ?? 0" :href="route('project.projects', ['status' => 'active'])" :order="1">Sedang dikerjakan</x-stat>
    <x-stat label="Perencanaan" icon="calendar" :value="$counts['planning'] ?? 0" :href="route('project.projects', ['status' => 'planning'])" :order="2">Dalam persiapan</x-stat>
    <x-stat label="Selesai" icon="check" :value="$counts['completed'] ?? 0" :href="route('project.projects', ['status' => 'completed'])" :order="3">Pekerjaan ditutup</x-stat>
</section>

<div class="mb-3 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    <section class="panel min-w-0">
        <div class="panel-head"><h2 class="panel-title">Distribusi status</h2><span class="text-xs text-muted">Seluruh portofolio</span></div>
        <div class="grid gap-3 p-4">
            @foreach (Project::STATUSES as $key => $label)
                @php
                    $count = $counts[$key] ?? 0;
                @endphp
                <a class="group grid min-w-0 grid-cols-[5.75rem_minmax(0,1fr)_2rem] items-center gap-3 text-sm" href="{{ route('project.projects', ['status' => $key]) }}">
                    <span class="text-muted group-hover:text-fiber-ink">{{ $label }}</span>
                    <span class="flex h-2.5 rounded-full bg-mist ring-1 ring-line-2" aria-hidden="true">
                        <span class="rounded-full {{ $colors[$key] }}" style="width: {{ $total ? round(100 * $count / $total, 2) : 0 }}%"></span>
                    </span>
                    <strong class="num text-right">{{ $count }}</strong>
                </a>
            @endforeach
        </div>
    </section>

    <section class="panel min-w-0">
        <div class="panel-head"><h2 class="panel-title">Agenda 30 hari</h2><x-icon name="calendar" class="size-4 text-fiber" /></div>
        <ul class="divide-y divide-line-2">
            @forelse ($agenda as $item)
                @php
                    $due = \Carbon\CarbonImmutable::parse($item->due_on);
                @endphp
                <li>
                    <a href="{{ route('project.show', [$item->project_id, 'tab' => 'calendar', 'month' => $due->format('Y-m')]) }}" class="flex items-center gap-3 px-4 py-2.5 hover:bg-mist">
                        <time datetime="{{ $item->due_on }}" class="flex w-12 shrink-0 flex-col items-center rounded-md bg-fiber-soft py-1 text-fiber-ink">
                            <span class="num text-base font-semibold leading-tight">{{ $due->day }}</span>
                            <span class="text-xs">{{ $due->translatedFormat('M') }}</span>
                        </time>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold">{{ $item->name }}</span>
                            <span class="block truncate text-xs text-muted">{{ $item->project_name }} · {{ \App\Services\ProjectSchedule::KINDS[$item->kind] }}</span>
                        </span>
                        <x-icon name="right" class="size-4 text-muted" />
                    </a>
                </li>
            @empty
                <li class="px-4 py-6 text-sm text-muted">Belum ada agenda atau target dalam 30 hari ke depan.</li>
            @endforelse
        </ul>
    </section>
</div>


@if (! empty($attention))
    @php
        $tones = ['fiber' => 'bg-fiber-soft text-fiber-ink', 'amber' => 'bg-amber-soft text-amber-ink', 'danger' => 'bg-danger/10 text-danger', 'muted' => 'bg-mist text-muted'];
    @endphp
    <section class="panel mb-3">
        <div class="panel-head"><h2 class="panel-title">Perlu tindakan</h2><span class="text-xs text-muted">Project perencanaan dan berjalan</span></div>
        <ul class="divide-y divide-line-2">
            @foreach ($attention as $row)
                <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <span class="num inline-flex h-7 min-w-7 items-center justify-center rounded-full px-2 text-sm font-bold {{ $tones[$row['tone']] }}">{{ $row['total'] }}</span>
                    <span class="min-w-44 flex-1"><span class="block text-sm font-semibold">{{ $row['label'] }}</span><span class="block text-xs text-muted">{{ $row['hint'] }}</span></span>
                    <span class="flex flex-wrap gap-1.5">
                        @foreach ($row['projects'] as $item)
                            <a class="rounded bg-mist px-2 py-0.5 text-xs font-semibold ring-1 ring-line-2 hover:bg-line-2" href="{{ route('project.show', [$item->project_id, ...$row['tab']]) }}" title="{{ $item->name }}">{{ $item->code }}@if ($item->total) · {{ $item->total }}@endif</a>
                        @endforeach
                        @if ($row['more'])<span class="self-center text-xs text-muted">+{{ $row['more'] }} project lain</span>@endif
                    </span>
                </li>
            @endforeach
        </ul>
    </section>
@endif

@if ($access['finance'] || $access['employees'] || $access['assets'])
    <div @class(['mb-3 grid grid-cols-1 gap-3', 'xl:grid-cols-2' => $access['finance'] && ($access['employees'] || $access['assets'])])>
        @if ($access['finance'])
            @php
                $percent = $budget > 0 ? (int) round(100 * $expense / $budget) : null;
                $over = $budget > 0 && $expense > $budget;
            @endphp
            <section class="panel min-w-0">
                <div class="panel-head"><h2 class="panel-title">Realisasi anggaran</h2><x-icon name="wallet" class="size-4 text-fiber" /></div>
                <div class="space-y-3 p-4 text-sm">
                    <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
                        <strong @class(['num text-lg', 'text-danger' => $over])>{{ $money($expense) }}</strong>
                        <span class="text-muted">dari pagu {{ $money($budget) }}</span>
                    </div>
                    @if ($percent !== null)
                        <div class="flex h-2.5 rounded-full bg-mist ring-1 ring-line-2" aria-hidden="true">
                            <span @class(['rounded-full', 'bg-danger' => $over, 'bg-fiber' => ! $over]) style="width: {{ min(100, max(0, $percent)) }}%"></span>
                        </div>
                        <p class="text-xs text-muted">{{ $percent }}% terealisasi · {{ $over ? 'Melebihi pagu '.$money($expense - $budget) : 'Sisa pagu '.$money($budget - $expense) }}</p>
                    @else
                        <p class="text-xs text-muted">Belum ada pagu yang ditetapkan.</p>
                    @endif
                </div>
            </section>
        @endif
        @if ($access['employees'] || $access['assets'])
            <section class="panel min-w-0">
                <div class="panel-head"><h2 class="panel-title">Sumber daya</h2><span class="text-xs text-muted">Project terbuka</span></div>
                <dl class="grid grid-cols-2 divide-x divide-line-2">
                    @if ($access['employees'])
                        <div class="min-w-0 p-4"><dt class="flex items-center gap-2 text-sm text-muted"><x-icon name="users" class="size-4 text-fiber" />Karyawan aktif</dt><dd class="num mt-1 text-2xl font-semibold">{{ $team }}</dd></div>
                    @endif
                    @if ($access['assets'])
                        <div class="min-w-0 p-4"><dt class="flex items-center gap-2 text-sm text-muted"><x-icon name="box" class="size-4 text-fiber" />Aset siap/pakai</dt><dd class="num mt-1 text-2xl font-semibold">{{ $assets }}</dd></div>
                    @endif
                </dl>
            </section>
        @endif
    </div>
@endif
