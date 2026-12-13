@php
    use App\Models\Project;
    $money = fn ($value) => \App\Services\AmountVisibility::rupiah($value);
    $meta = implode(' · ', array_filter([$project->code, Project::STATUSES[$project->status], $project->is_demo ? 'Simulasi' : null]));
@endphp
<x-layouts.app :title="$project->name">
    <x-page-head :title="$project->name" :meta="$meta" :back="route('project.projects')" back-label="Daftar Project">
        @can('project.manage')
            <a class="btn" href="{{ route('project.edit', $project) }}"><x-icon name="edit" class="size-4" />Ubah Project</a>
        @endcan
    </x-page-head>
    <div class="panel mb-4 overflow-hidden">
        <nav class="tabs border-0" aria-label="Tahapan project">
            @foreach ($stages as $key => [$label, $items])
                <a class="tab" href="{{ route('project.show', [$project, 'tab' => array_key_first($items)]) }}" @if ($stage === $key) aria-current="page" @endif>
                    @if (! in_array($key, ['overview', 'report'], true))<span class="num mr-1.5 inline-flex size-5 items-center justify-center rounded-full bg-mist text-[11px] font-semibold text-muted">{{ $loop->index }}</span>@endif{{ $label }}
                </a>
            @endforeach
        </nav>
        @if (count($stages[$stage][1]) > 1)
            <nav class="flex flex-wrap gap-1 border-t border-line-2 bg-mist/50 px-3 py-2" aria-label="Bagian {{ $stages[$stage][0] }}">
                @foreach ($stages[$stage][1] as $name => $label)
                    <a href="{{ route('project.show', [$project, 'tab' => $name]) }}" @class(['rounded-full px-3 py-1 text-[13px] font-medium', 'bg-surface text-fiber-ink shadow-sm ring-1 ring-fiber/20' => $tab === $name, 'text-muted hover:bg-surface hover:text-ink' => $tab !== $name]) @if ($tab === $name) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </div>
    @if ($errors->any())
        <ul role="alert" class="panel mb-4 space-y-1 p-4 text-sm text-danger">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    @if ($tab === 'overview')
        @include('project::summary')
    @endif

    @if (in_array($tab, ['overview', 'milestones', 'timeline'], true))
        @include('project::milestones')
    @elseif ($tab === 'gantt')
        @include('project::gantt')
    @elseif ($tab === 'calendar')
        @include('project::calendar')
    @elseif ($tab === 'contract')
        @include('project::contract')
    @elseif ($tab === 'employees' || $tab === 'assets')
        @include('project::assignments')
    @elseif ($tab === 'finance')
        @include('project::finance')
    @elseif ($tab === 'work')
        @include('project::work')
    @elseif ($tab === 'field')
        @include('project::field')
    @elseif ($tab === 'quality')
        @include('project::quality')
    @elseif ($tab === 'funds')
        @include('project::funds')
    @elseif ($tab === 'report')
        @include('project::report')
    @elseif ($tab === 'ftth')
        @include('project::ftth')
    @elseif ($tab === 'inventory')
        @include('project::material')
        @if ($workflow !== 'nro')
            @include('project::ops.field-materials')
        @endif
    @elseif (isset(\App\Services\ProjectOperations::TABS[$tab]))
        @include('project::ops.'.$tab)
    @endif
</x-layouts.app>
