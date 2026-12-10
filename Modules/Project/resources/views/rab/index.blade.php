@php
    use App\Services\ProjectRab;

    $money = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
    $categoryAccounts = collect(ProjectRab::DEFAULT_ACCOUNTS)->map(fn ($code) => $defaults[$code] ?? null)->filter();
    $tabs = ['estimate' => 'Simulasi RAB', 'comparison' => 'RAB vs Aktual'];
@endphp
<x-layouts.app title="RAB Project">
    <x-page-head title="RAB Project">
        @if ($project)<a class="btn" href="{{ route('project.show', [$project, 'tab' => 'finance']) }}">Keuangan Project</a>@endif
    </x-page-head>

    <form method="GET" class="panel mb-3 flex flex-wrap items-end gap-3 p-4">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <x-field name="project_id" label="Project">
            <x-select name="project_id" :value="$project?->id" :options="\App\Models\Project::references(auth()->user(), false)" empty="Pilih project" required />
        </x-field>
        @if ($tab === 'comparison')
            <x-field name="as_of" label="Aktual sampai tanggal"><x-input name="as_of" type="date" :value="$asOf" max="{{ today()->toDateString() }}" required /></x-field>
        @endif
        <button class="btn">Tampilkan</button>
    </form>
    <nav class="tabs panel mb-3" aria-label="Bagian RAB">
        @foreach ($tabs as $name => $label)
            <a class="tab" href="{{ route('project.rab.index', ['project_id' => $project?->id, 'tab' => $name]) }}" @if ($tab === $name) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if (! $project)
        <div class="panel p-5 text-sm text-muted">Pilih project untuk melihat atau menyusun RAB.</div>
    @elseif ($tab === 'comparison')
        @include('project::rab.comparison')
    @elseif ($canEdit)
        @php
            $saved = $items->map(fn ($row) => [
                'category' => $row->category, 'description' => $row->description, 'unit' => $row->unit,
                'account_id' => $row->account_id, 'quantity' => rtrim(rtrim(number_format($row->quantity_milli / 1000, 3, ',', ''), '0'), ','),
                'unit_price' => $row->unit_price,
            ])->all();
            $oldRows = old('items', $saved);
            $rows = array_slice(array_values(is_array($oldRows) ? $oldRows : $saved), 0, ProjectRab::MAX_ROWS) ?: [[]];
        @endphp
        <form method="POST" action="{{ route('project.rab.update', $project) }}" data-rab-form data-rab-accounts="{{ json_encode($categoryAccounts) }}" data-rab-limit="{{ ProjectRab::MAX_ROWS }}">
            @csrf @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $project->rab_revision) }}">
            <section class="panel">
                <div class="panel-head">
                    <h2 class="panel-title">Komponen RAB</h2>
                    <button class="btn" type="button" data-rab-add><x-icon name="plus" class="size-4" />Tambah komponen</button>
                </div>
                <div class="grid gap-3 p-3" data-rab-rows>
                    @foreach ($rows as $index => $row)
                        @include('project::rab.row', ['entry' => is_array($row) ? $row : []])
                    @endforeach
                </div>
                <template data-rab-template>@include('project::rab.row', ['entry' => [], 'index' => ProjectRab::MAX_ROWS])</template>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-2 px-4 py-3">
                    <div><span class="block text-sm text-muted">Total simulasi RAB</span><strong class="num text-xl" data-rab-total aria-live="polite">{{ $money($items->sum('subtotal')) }}</strong></div>
                    <button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan RAB</button>
                </div>
            </section>
        </form>
    @else
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Komponen RAB tersimpan</h2><strong class="num">{{ $money($items->sum('subtotal')) }}</strong></div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Komponen</th><th>Volume</th><th class="text-right">Harga satuan</th><th class="text-right">Jumlah</th></tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr><td>{{ $item->description }}</td><td class="num">{{ rtrim(rtrim(number_format($item->quantity_milli / 1000, 3, ',', '.'), '0'), ',') }} {{ $item->unit }}</td><td class="num text-right">{{ $money($item->unit_price) }}</td><td class="num text-right">{{ $money($item->subtotal) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-muted">Belum ada RAB yang disimpan untuk project ini.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
    @endif
</x-layouts.app>
