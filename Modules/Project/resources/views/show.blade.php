@php
    use App\Models\Project;
    $money = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
    $meta = implode(' · ', array_filter([$project->code, Project::STATUSES[$project->status], $project->is_demo ? 'Simulasi' : null]));
@endphp
<x-layouts.app :title="$project->name">
    <x-page-head :title="$project->name" :meta="$meta" :back="route('project.projects')" back-label="Daftar Project">
        @can('project.manage')
            <a class="btn" href="{{ route('project.edit', $project) }}"><x-icon name="edit" class="size-4" />Ubah Project</a>
        @endcan
    </x-page-head>
    <nav class="tabs panel mb-4" aria-label="Rincian project">
        @foreach ($tabs as $name => $label)
            <a class="tab" href="{{ route('project.show', [$project, 'tab' => $name]) }}" @if ($tab === $name) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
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
        @include('project::subcontracts')
        @include('project::work-orders')
        @include('project::documents')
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
    @endif
</x-layouts.app>
