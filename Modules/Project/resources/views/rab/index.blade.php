@php
    use App\Services\ProjectRab;

    $money = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
    $categoryAccounts = collect(ProjectRab::DEFAULT_ACCOUNTS)->map(fn ($code) => $defaults[$code] ?? null)->filter();
    $tabs = ['estimate' => 'Simulasi RAB', 'comparison' => 'RAB vs Aktual'];
@endphp
<x-layouts.app title="RAB Project">
    <x-page-head title="RAB Project" meta="Susun simulasi Rencana Anggaran Biaya per komponen dan bandingkan dengan realisasi jurnal Accounting.">
        @if ($project)<a class="btn" href="{{ route('project.show', [$project, 'tab' => 'finance']) }}"><x-icon name="bank" class="size-4" />Keuangan Project</a>@endif
    </x-page-head>

    <div class="panel mb-3">
        <nav class="tabs" aria-label="Bagian RAB">
            @foreach ($tabs as $name => $label)
                <a class="tab" href="{{ route('project.rab.index', ['project_id' => $project?->id, 'tab' => $name]) }}" @if ($tab === $name) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 px-4 py-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <select name="project_id" aria-label="Project" class="input input-sm w-auto min-w-60" required>
                <option value="">Pilih project</option>
                @foreach (\App\Models\Project::references(auth()->user(), false) as $pid => $pname)
                    <option value="{{ $pid }}" @selected((string) ($project?->id) === (string) $pid)>{{ $pname }}</option>
                @endforeach
            </select>
            @if ($tab === 'comparison')
                <input name="as_of" type="date" aria-label="Aktual sampai tanggal" value="{{ $asOf }}" max="{{ today()->toDateString() }}" class="input input-sm w-40" required>
            @endif
            <button class="btn" type="submit">Tampilkan</button>
            @if ($project)
                <span class="num text-[13px] text-muted sm:ml-auto">{{ $items->count() }} komponen · Revisi {{ (int) $project->rab_revision }}</span>
            @endif
        </form>
    </div>

    @if (! $project)
        <div class="panel p-6 text-center text-sm text-muted">Pilih project terlebih dahulu untuk menyusun atau meninjau RAB.</div>
    @elseif ($tab === 'comparison')
        @include('project::rab.comparison')
    @else
        <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-3">
            <x-stat label="Pagu Anggaran Project" icon="wallet" prefix="Rp" :value="(int) ($project->budget ?? 0)" :order="0">{{ $project->code }} · {{ $project->name }}</x-stat>
            <x-stat label="Total Simulasi RAB" icon="bank" prefix="Rp" :value="(int) $items->sum('subtotal')" :order="1" :alert="$project->budget && $items->sum('subtotal') > $project->budget">{{ $project->budget ? ($items->sum('subtotal') > $project->budget ? 'Melebihi pagu project' : 'Dalam batas pagu') : 'Belum ada pagu' }}</x-stat>
            <x-stat label="Komponen &amp; Revisi" icon="list" :value="$items->count()" :order="2">Revisi ke-{{ (int) $project->rab_revision }}</x-stat>
        </div>

        @if ($canEdit)
            @php
                $saved = $items->map(fn ($row) => [
                    'category' => $row->category, 'description' => $row->description, 'unit' => $row->unit,
                    'account_id' => $row->account_id, 'inventory_item_id' => $row->inventory_item_id, 'quantity' => rtrim(rtrim(number_format($row->quantity_milli / 1000, 3, ',', ''), '0'), ','),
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
                    <div class="grid gap-3 p-4" data-rab-rows>
                        @foreach ($rows as $index => $row)
                            @include('project::rab.row', ['entry' => is_array($row) ? $row : []])
                        @endforeach
                    </div>
                    <template data-rab-template>@include('project::rab.row', ['entry' => [], 'index' => ProjectRab::MAX_ROWS])</template>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-2 px-5 py-3.5">
                        <div><span class="block text-xs text-muted">Total simulasi RAB</span><strong class="num text-xl" data-rab-total aria-live="polite">{{ $money($items->sum('subtotal')) }}</strong></div>
                        <button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan RAB</button>
                    </div>
                </section>
            </form>
        @else
            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Komponen RAB tersimpan</h2><strong class="num">{{ $money($items->sum('subtotal')) }}</strong></div>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Kategori</th><th>Komponen</th><th>Akun Beban</th><th>Volume</th><th class="text-right">Harga satuan</th><th class="text-right">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                <td><span class="pill">{{ ProjectRab::CATEGORIES[$item->category] ?? $item->category }}</span></td>
                                <td class="font-medium">{{ $item->description }}</td>
                                <td class="text-xs text-muted">{{ $choices[$item->account_id] ?? '–' }}</td>
                                <td class="num">{{ rtrim(rtrim(number_format($item->quantity_milli / 1000, 3, ',', '.'), '0'), ',') }} {{ $item->unit }}</td>
                                <td class="num text-right whitespace-nowrap">{{ $money($item->unit_price) }}</td>
                                <td class="num text-right font-semibold whitespace-nowrap">{{ $money($item->subtotal) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada RAB yang disimpan untuk project ini.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            </section>
        @endif
    @endif
</x-layouts.app>
