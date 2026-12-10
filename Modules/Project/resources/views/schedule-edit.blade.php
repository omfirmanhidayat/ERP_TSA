<x-layouts.app title="Ubah jadwal">
    <x-page-head title="Ubah jadwal" :meta="$project->label" :back="route('project.show', [$project, 'tab' => 'timeline'])" back-label="Timeline" />
    <form method="POST" action="{{ route('project.milestones.update', [$project, $entry->id]) }}" class="panel max-w-3xl">
        @csrf @method('PUT')
        <div class="panel-head"><h2 class="panel-title">Rincian jadwal</h2></div>
        <div class="grid gap-4 p-4 sm:grid-cols-2">
            @include('project::schedule-fields', ['withKind' => true])
        </div>
        <div class="flex justify-end border-t border-line-2 p-4"><button class="btn btn-primary">Simpan jadwal</button></div>
    </form>
</x-layouts.app>
