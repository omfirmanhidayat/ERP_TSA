@php
    use App\Services\ProjectSchedule;
    $isTimeline = $tab === 'timeline';
    $canEdit = $tab !== 'overview' && auth()->user()->can('project.plan.manage');
    $title = $isTimeline ? 'Timeline project' : 'Milestone';
    $formatDate = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y') : '—';
@endphp
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">{{ $title }}</h2>
        @if ($tab === 'overview')
            <a class="btn" href="{{ route('project.show', [$project, 'tab' => 'milestones']) }}">Lihat milestone</a>
        @elseif ($isTimeline && $canEdit && ($templateRows ?? 0) > 0)
            <form method="POST" action="{{ route('project.template.apply', $project) }}" data-confirm="Tambahkan {{ $templateRows }} jadwal dari template {{ $project->projectType?->label }}? Jadwal dengan nama yang sama dilewati.">
                @csrf
                <button class="btn"><x-icon name="flow" class="size-4" />Terapkan template</button>
            </form>
        @endif
    </div>
    @if ($canEdit)
        <form method="POST" action="{{ route('project.milestones.store', $project) }}" class="grid min-w-0 gap-3 border-b border-line-2 p-4 sm:grid-cols-2 lg:grid-cols-4">
            @csrf
            @include('project::schedule-fields', ['entry' => null, 'withKind' => $isTimeline])
            <div class="sm:col-span-2 lg:col-span-4">
                <button class="btn btn-primary"><x-icon name="plus" class="size-4" />{{ $isTimeline ? 'Tambah jadwal' : 'Tambah milestone' }}</button>
            </div>
        </form>
    @endif
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{{ $isTimeline ? 'Jadwal' : 'Milestone' }}</th>@if ($isTimeline)<th>Mulai</th>@endif<th>Target</th><th>Status</th>@if ($canEdit)<th>Aksi</th>@endif</tr></thead>
        <tbody>
            @forelse ($milestones as $row)
                <tr>
                    <td>
                        <span class="font-semibold">{{ $row->name }}</span>
                        @if ($isTimeline)<span class="block text-xs text-muted">{{ ProjectSchedule::KINDS[$row->kind] }}</span>@endif
                    </td>
                    @if ($isTimeline)<td class="whitespace-nowrap">{{ $formatDate($row->starts_on) }}</td>@endif
                    <td class="whitespace-nowrap">{{ $formatDate($row->due_on) }}</td>
                    <td>{{ $row->completed_on ? 'Selesai' : ($row->due_on < today()->toDateString() ? 'Lewat target' : 'Terbuka') }}</td>
                    @if ($canEdit)
                        <td>
                            <div class="flex gap-2">
                                <a class="btn" href="{{ route('project.milestones.edit', [$project, $row->id]) }}"><x-icon name="edit" class="size-4" />Ubah</a>
                                <form method="POST" action="{{ route('project.milestones.complete', [$project, $row->id]) }}">
                                    @csrf @method('PATCH')
                                    <button class="btn whitespace-nowrap" name="done" value="{{ $row->completed_on ? 0 : 1 }}">{{ $row->completed_on ? 'Buka kembali' : 'Tandai selesai' }}</button>
                                </form>
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ 3 + (int) $isTimeline + (int) $canEdit }}" class="text-muted">{{ $isTimeline ? 'Belum ada jadwal.' : 'Belum ada milestone.' }}</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if ($tab !== 'overview' && $milestones->hasPages())<div class="p-4">{{ $milestones->links() }}</div>@endif
</section>
