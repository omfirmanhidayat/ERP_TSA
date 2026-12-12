@php
    use App\Http\Controllers\ProjectSettingsController;

    $editing = $record !== null;
    $formErrors = $errors->any() && ! $errors->has('delete');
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

        <section class="panel min-w-0">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Daftar checklist QC</h2>
                    <p class="text-xs text-muted">Dipakai saat mencatat QC per Work Order atau area di tab Kualitas & BAST.</p>
                </div>
                <button type="button" class="btn btn-primary" data-open="qc-dialog" data-action="{{ route('project.settings.qc.store') }}" data-fill="{{ json_encode(['_method' => 'POST', 'record_id' => '', 'name' => '', 'items' => '', 'is_active' => '1', 'heading' => 'Tambah checklist']) }}"><x-icon name="plus" class="size-4" />Tambah checklist</button>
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
                            <td class="text-right"><button type="button" class="btn-icon" aria-label="Ubah {{ $template->name }}" data-open="qc-dialog" data-action="{{ route('project.settings.qc.update', $template->id) }}" data-fill="{{ json_encode(['_method' => 'PUT', 'record_id' => $template->id, 'name' => $template->name, 'items' => implode("\n", $rows), 'is_active' => (int) $template->is_active, 'heading' => 'Ubah '.$template->name]) }}"><x-icon name="edit" class="size-4" /></button>@if ((int) $template->checks_count === 0)<form method="POST" action="{{ route('project.settings.qc.destroy', $template->id) }}" class="inline" data-confirm="Hapus checklist {{ $template->name }}? Data yang dihapus tidak bisa dikembalikan.">@csrf @method('DELETE')<button class="btn-icon" aria-label="Hapus {{ $template->name }}"><x-icon name="trash" class="size-4" /></button></form>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada checklist. Contoh: "Instalasi ODP" berisi butir redaman, label, grounding, dan kerapian kabel.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>

    @php($recordId = $formErrors ? old('record_id') : $record?->id)
    <dialog id="qc-dialog" class="box max-w-lg" aria-label="Checklist QC" @if ($formErrors || $editing) data-autoopen @endif>
        <form method="POST" action="{{ $recordId ? route('project.settings.qc.update', (int) $recordId) : route('project.settings.qc.store') }}" class="p-4">
            @csrf
            <input type="hidden" name="_method" value="{{ $recordId ? 'PUT' : 'POST' }}">
            <input type="hidden" name="record_id" value="{{ $recordId }}">
            <h2 class="text-base font-bold" data-text="heading">{{ $recordId ? 'Ubah checklist' : 'Tambah checklist' }}</h2>
            <div class="mt-4 grid gap-4">
                <x-field name="name" label="Nama checklist"><x-input name="name" :value="$record?->name" maxlength="120" placeholder="Instalasi ODP" required /></x-field>
                <x-field name="items" label="Butir pemeriksaan" :hint="'Satu butir per baris, maksimal '.ProjectSettingsController::MAX_QC_ITEMS.' butir. Mengubah butir tidak mengubah QC yang sudah dicatat.'">
                    <textarea id="items" name="items" class="input min-h-48" maxlength="5000" required placeholder="Redaman sesuai standar&#10;Label ODP terpasang&#10;Kabel rapi dan terikat">{{ old('items', $items) }}</textarea>
                </x-field>
                <x-field name="is_active" label="Status" hint="Checklist nonaktif tidak bisa dipilih untuk QC baru.">
                    <x-select name="is_active" :options="[1 => 'Aktif', 0 => 'Nonaktif']" :value="(int) ($record->is_active ?? 1)" required />
                </x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button></div>
        </form>
    </dialog>
</x-layouts.app>
