@php
    use App\Models\Project;
    $money = fn ($value) => \App\Services\AmountVisibility::rupiah($value, 'project');
    $metrics ??= null;
@endphp
<x-layouts.app :title="$title">
    <x-page-head :title="$title" :meta="$recent ? 'Posisi per '.$today->translatedFormat('j F Y') : null">
        @if ($recent && auth()->user()->can('report.access') && app(\App\Services\ModuleRegistry::class)->isActive('report'))
            <a class="btn" href="{{ route('report.projects') }}"><x-icon name="report" class="size-4" />Laporan Project</a>
        @endif
        @if (! ($report ?? false) && auth()->user()->can('project.manage'))
            <a class="btn btn-primary" href="{{ route('project.create') }}"><x-icon name="plus" class="size-4" />Tambah Project</a>
        @endif
    </x-page-head>

    @if ($recent)
        @include('project::portfolio-summary')
    @endif
    <section class="panel">
        @if ($recent)
            <div class="panel-head"><h2 class="panel-title">Portofolio project</h2><a class="btn" href="{{ route('project.projects') }}">Lihat daftar</a></div>
        @endif
        <form method="GET" class="flex flex-wrap items-end gap-3 border-b border-line-2 p-4">
            <x-field name="search" label="Cari project" optional><x-input name="search" type="search" :value="$filters['search'] ?? null" placeholder="Kode, nama, atau klien" maxlength="100" /></x-field>
            <x-field name="status" label="Status" optional><x-select name="status" :options="Project::STATUSES" :value="$filters['status'] ?? null" empty="Semua status" /></x-field>
            @if ($clientFilters->isNotEmpty())
                <x-field name="project_client_id" label="Client" optional><x-select name="project_client_id" :options="$clientFilters" :value="$filters['project_client_id'] ?? null" empty="Semua Client" /></x-field>
            @endif
            <x-field name="project_type_id" label="Jenis Project" optional><x-select name="project_type_id" :options="$typeFilters" :value="$filters['project_type_id'] ?? null" empty="Semua jenis" /></x-field>
            @if ($report ?? false)
                <x-project-field :value="$filters['project_id'] ?? null" all empty="Semua project" />
            @endif
            <button class="btn">Tampilkan</button>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Project / Client</th><th>Jenis</th><th>Jadwal</th><th>Status</th>@if ($metrics)<th class="text-right">Fisik / rencana</th><th class="text-right">WO berjalan</th>@endif @if ($access['employees'])<th class="text-right">Karyawan aktif</th>@endif @if ($access['assets'])<th class="text-right">Aset siap/pakai</th>@endif @if ($access['finance'])<th class="text-right">Anggaran</th><th class="text-right">Beban aktual</th>@if ($metrics)<th class="text-right">Pendapatan</th><th class="text-right">Margin</th>@endif @endif</tr></thead>
                <tbody>
                    @forelse ($projects as $project)
                        <tr data-row>
                            <td class="min-w-48"><a data-main class="link font-semibold" href="{{ route('project.show', $project) }}">{{ $project->name }}</a>
                                <span class="block text-xs text-muted">{{ $project->code }}{{ $project->displayedClient() ? ' · '.$project->displayedClient() : '' }}</span>
                                @if ($project->displayedLocation())<span class="block text-xs text-muted">{{ $project->displayedLocation() }}</span>@endif
                                @if ($project->is_demo)<span class="text-xs text-fiber-ink">Simulasi</span>@endif
                            </td>
                            <td class="whitespace-nowrap">{{ $project->projectType?->code ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $project->starts_on->translatedFormat('j M Y') }}<span class="block text-xs text-muted">{{ $project->ends_on?->translatedFormat('j M Y') ?? 'Belum ditentukan' }}</span></td>
                            <td>{{ Project::STATUSES[$project->status] }}</td>
                            @if ($metrics)
                                @php($metric = $metrics[$project->id])
                                <td class="num text-right whitespace-nowrap">
                                    {{ $metric['physical'] === null ? '—' : $metric['physical'].'%' }} <span class="text-muted">/ {{ $metric['planned'] === null ? '—' : $metric['planned'].'%' }}</span>
                                    @if ($metric['physical'] !== null && $metric['planned'] !== null && $metric['physical'] - $metric['planned'] < -10)<span class="block text-xs text-danger">Terlambat {{ $metric['planned'] - $metric['physical'] }}%</span>@endif
                                </td>
                                <td class="num text-right">{{ $metric['open_orders'] }}</td>
                            @endif
                            @if ($access['employees'])<td class="num text-right">{{ $project->team_count }}</td>@endif
                            @if ($access['assets'])<td class="num text-right">{{ $project->asset_count }}</td>@endif
                            @if ($access['finance'])
                                <td class="num text-right whitespace-nowrap">{{ $money($project->budget) }}</td>
                                <td class="num text-right whitespace-nowrap">{{ $money($project->expense) }}</td>
                                @if ($metrics)
                                    <td class="num text-right whitespace-nowrap">{{ $money($metric['revenue']) }}</td>
                                    <td @class(['num text-right', 'text-danger' => $metric['revenue'] < $project->expense])>{{ $metric['revenue'] > 0 ? round(100 * ($metric['revenue'] - $project->expense) / $metric['revenue']).'%' : '—' }}</td>
                                @endif
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ 4 + (int) $access['employees'] + (int) $access['assets'] + 2 * (int) $access['finance'] + ($metrics ? 2 + 2 * (int) $access['finance'] : 0) }}" class="py-8! text-center text-muted">Belum ada project yang sesuai.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($projects->hasPages())<div class="p-4">{{ $projects->links() }}</div>@endif
    </section>
</x-layouts.app>
