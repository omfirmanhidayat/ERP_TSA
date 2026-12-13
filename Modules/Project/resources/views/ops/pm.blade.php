@php
    use App\Services\ProjectFieldWork;

    $canPlan = auth()->user()->can('project.orders.dispatch') && in_array($project->status, \App\Models\Project::OPEN, true);
    $date = fn ($value) => \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y');
    $statusTone = ['open' => 'bg-mist text-muted', 'in_progress' => 'bg-fiber-soft text-fiber-ink', 'submitted' => 'bg-fiber-soft text-fiber-ink', 'rejected' => 'bg-danger/10 text-danger', 'pending' => 'bg-amber-soft text-amber-ink', 'done' => 'bg-ok-soft text-ok', 'cancelled' => 'bg-mist text-muted line-through'];
@endphp
@error('repeats')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror
<section class="panel mb-3">
    <div class="panel-head">
        <div><h2 class="panel-title">Rencana vs realisasi</h2><p class="text-xs text-muted">Kunjungan preventive per bulan. Tiap kunjungan dikerjakan dan di-closing lewat WO Saya dengan checklist dan foto.</p></div>
        @if ($canPlan)<button type="button" class="btn btn-primary" data-open="pm-dialog"><x-icon name="plus" class="size-4" />Jadwalkan PM</button>@endif
    </div>
    <div class="grid grid-cols-3 gap-2 p-4 sm:grid-cols-6">
        @foreach (range(5, 0) as $back)
            @php($key = $month->subMonths($back)->format('Y-m'))
            @php($row = $plan[$key] ?? ['planned' => 0, 'done' => 0])
            <a href="{{ route('project.show', [$project, 'tab' => 'pm', 'month' => $key]) }}" @class(['rounded-md p-2.5 ring-1 ring-line-2 hover:bg-mist/60', 'bg-fiber-soft/50' => $back === 0])>
                <span class="block text-xs text-muted">{{ $month->subMonths($back)->translatedFormat('M Y') }}</span>
                <span class="num block text-lg font-bold">{{ $row['planned'] ? (int) round(100 * $row['done'] / $row['planned']) : 0 }}%</span>
                <span class="num block text-xs">{{ $row['done'] }}/{{ $row['planned'] }} kunjungan</span>
            </a>
        @endforeach
    </div>
</section>
<section class="panel">
    <div class="panel-head"><h2 class="panel-title">Kunjungan {{ $month->translatedFormat('F Y') }}</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Kunjungan</th><th>Jadwal</th><th>Regu</th><th>Status</th></tr></thead>
        <tbody>
            @forelse ($visits as $visit)
                <tr>
                    <td><a class="num link font-semibold" href="{{ route('project.orders.show', [$project, $visit->id]) }}">{{ $visit->number }}</a><span class="block">{{ $visit->title }}</span><span class="block text-xs text-muted">{{ implode(' · ', array_filter([$visit->area_code, $visit->point_code ? strtoupper($visit->point_type).' '.$visit->point_code : null])) }}</span></td>
                    <td class="whitespace-nowrap">{{ $date($visit->scheduled_on) }}@if ($visit->status !== 'done' && $visit->status !== 'cancelled' && $visit->scheduled_on < today()->toDateString())<span class="block text-xs font-semibold text-danger">Terlambat</span>@endif</td>
                    <td class="text-sm">{{ $visit->team_name ?? '—' }}</td>
                    <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $statusTone[$visit->status] ?? '' }}">{{ ProjectFieldWork::ORDER_STATUSES[$visit->status] ?? $visit->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-8! text-center text-muted">Belum ada kunjungan preventive bulan ini.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@if ($canPlan)
    <dialog id="pm-dialog" class="box max-w-xl" aria-label="Jadwalkan preventive maintenance" @if ($errors->hasAny(['title', 'points', 'starts_on', 'every_days', 'repeats'])) data-autoopen @endif>
        <form method="POST" action="{{ route('project.pm.store', $project) }}" class="p-4">
            @csrf
            <h2 class="text-base font-bold">Jadwalkan preventive maintenance</h2>
            <p class="mt-1 text-sm text-muted">Satu kunjungan dibuat untuk tiap ODP/ODC dan tiap pengulangan. Tanpa titik, kunjungan dibuat per area.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="title" label="Kegiatan" class="sm:col-span-2"><x-input name="title" maxlength="160" value="Pemeliharaan rutin" required /></x-field>
                @if ($points)
                    <x-field name="points" label="ODP / ODC" optional class="sm:col-span-2" hint="Tahan Ctrl untuk memilih beberapa."><select id="points" name="points[]" multiple size="6" class="input">@foreach ($points as $id => $label)<option value="{{ $id }}" @selected(in_array((string) $id, (array) old('points', []), true))>{{ $label }}</option>@endforeach</select></x-field>
                @endif
                <x-field name="project_area_id" label="Area" optional><x-select name="project_area_id" :options="$areaChoices" empty="Tanpa area" /></x-field>
                <x-field name="project_team_id" label="Regu" optional><x-select name="project_team_id" :options="$teamChoices" empty="Pilih saat dispatch" /></x-field>
                <x-field name="project_qc_template_id" label="Checklist" optional><x-select name="project_qc_template_id" :options="$qcTemplates" empty="Tanpa checklist" /></x-field>
                @if ($pmRates)<x-field name="project_rate_id" label="Tarif" optional><x-select name="project_rate_id" :options="$pmRates" empty="Tanpa tarif" /></x-field>@endif
                <x-field name="starts_on" label="Kunjungan pertama"><x-input name="starts_on" type="date" :value="today()->toDateString()" required /></x-field>
                <x-field name="every_days" label="Ulangi tiap (hari)"><x-input name="every_days" type="number" min="1" max="365" value="30" required /></x-field>
                <x-field name="repeats" label="Jumlah kunjungan"><x-input name="repeats" type="number" min="1" max="24" value="3" required /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Jadwalkan</button></div>
        </form>
    </dialog>
@endif
