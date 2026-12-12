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
        @include('project::work-orders')
    @elseif ($tab === 'employees' || $tab === 'assets')
        @include('project::assignments')
    @elseif ($tab === 'finance')
        @include('project::finance')
    @elseif ($tab === 'inventory')
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Mutasi nilai persediaan</h2>
                @can('accounting.adjustments.edit')
                    <a class="btn btn-primary" href="{{ route('accounting.section', ['inventory', 'project_id' => $project->id]) }}"><x-icon name="plus" class="size-4" />Catat Persediaan</a>
                @endcan
            </div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Tanggal</th><th>Transaksi</th><th>Akun persediaan</th><th class="text-right">Masuk</th><th class="text-right">Keluar</th></tr></thead>
                <tbody>
                    @forelse ($movements as $movement)
                        <tr><td class="whitespace-nowrap">{{ $movement->date }}</td><td>{{ $movement->description }}</td><td>{{ $movement->code }} · {{ $movement->name }}</td><td class="num text-right">{{ $money($movement->debit) }}</td><td class="num text-right">{{ $money($movement->credit) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-muted">Belum ada mutasi persediaan yang diposting ke project ini.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @if ($movements->hasPages())<div class="p-4">{{ $movements->links() }}</div>@endif
        </section>
    @endif
</x-layouts.app>
