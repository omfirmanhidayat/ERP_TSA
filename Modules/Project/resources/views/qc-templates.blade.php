@php
    use App\Http\Controllers\ProjectSettingsController;

    $editing = $record !== null;
    $items = $editing ? implode("\n", json_decode($record->items, true) ?: []) : '';
@endphp
<x-layouts.app title="Pengaturan Project">
    <x-page-head title="Pengaturan Project" />
    <nav class="tabs panel mb-3" aria-label="Pengaturan Project">
        @foreach (ProjectSettingsController::SECTIONS as $key => [$name])
            <a class="tab" href="{{ route('project.settings', $key) }}">{{ $name }}</a>
        @endforeach
        <a class="tab" href="{{ route('project.settings.qc') }}" aria-current="page">Checklist QC</a>
    </nav>

    <div class="grid grid-cols-1 gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(16rem,24rem)]">
        <section class="panel min-w-0 self-start">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Daftar checklist QC</h2>
                    <p class="text-xs text-muted">Dipakai saat mencatat QC per Work Order atau area di tab Kualitas & BAST.</p>
                </div>
            </div>
            <div class="table-wrap"><table class="table">
                <thead><tr><th>Checklist</th><th>Butir pemeriksaan</th><th>Status</th><th class="text-right">Dipakai</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                    @forelse ($templates as $template)
                        @php($rows = json_decode($template->items, true) ?: [])
                        <tr>
                            <td class="font-semibold">{{ $template->name }}</td>
                            <td class="text-xs text-muted">{{ count($rows) }} butir · {{ \Illuminate\Support\Str::limit(implode(', ', $rows), 90) }}</td>
                            <td><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap', 'bg-ok-soft text-ok' => $template->is_active, 'bg-mist text-muted' => ! $template->is_active])>{{ $template->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="num text-right">{{ $template->checks_count }}</td>
                            <td class="text-right"><a class="btn" href="{{ route('project.settings.qc', ['edit' => $template->id]).'#form-qc' }}"><x-icon name="edit" class="size-4" />Ubah</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada checklist. Contoh: "Instalasi ODP" berisi butir redaman, label, grounding, dan kerapian kabel.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

        <form id="form-qc" method="POST" action="{{ $editing ? route('project.settings.qc.update', $record->id) : route('project.settings.qc.store') }}" class="panel min-w-0 self-start scroll-mt-16">
            @csrf
            @if ($editing) @method('PUT') @endif
            <div class="panel-head"><h2 class="panel-title">{{ $editing ? 'Ubah checklist' : 'Tambah checklist' }}</h2></div>
            <div class="grid gap-4 p-4">
                <x-field name="name" label="Nama checklist"><x-input name="name" :value="$record?->name" maxlength="120" placeholder="Instalasi ODP" required /></x-field>
                <x-field name="items" label="Butir pemeriksaan" :hint="'Satu butir per baris, maksimal '.ProjectSettingsController::MAX_QC_ITEMS.' butir. Mengubah butir tidak mengubah QC yang sudah dicatat.'">
                    <textarea id="items" name="items" class="input min-h-48" maxlength="5000" required placeholder="Redaman sesuai standar&#10;Label ODP terpasang&#10;Kabel rapi dan terikat">{{ old('items', $items) }}</textarea>
                </x-field>
                <x-field name="is_active" label="Status" hint="Checklist nonaktif tidak bisa dipilih untuk QC baru.">
                    <x-select name="is_active" :options="[1 => 'Aktif', 0 => 'Nonaktif']" :value="(int) ($record->is_active ?? 1)" required />
                </x-field>
                <div class="flex flex-wrap justify-end gap-2">
                    @if ($editing)<a class="btn" href="{{ route('project.settings.qc') }}">Batal</a>@endif
                    <button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button>
                </div>
            </div>
        </form>
    </div>
</x-layouts.app>
