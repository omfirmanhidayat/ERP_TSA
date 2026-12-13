@php
    use App\Http\Controllers\ProjectSettingsController;

    $editing = $record->exists;
@endphp
<x-layouts.app title="Pengaturan Project">
    <x-page-head title="Pengaturan Project">
        @can('hris.work_sites.manage')
            <a class="btn" href="{{ route('hris.work-sites.index') }}"><x-icon name="pin" class="size-4" />Lokasi Kerja HRIS</a>
        @endcan
    </x-page-head>
    <nav class="tabs panel mb-3" aria-label="Pengaturan Project">
        @foreach (ProjectSettingsController::SECTIONS as $key => [$name])
            <a class="tab" href="{{ route('project.settings', $key) }}" @if ($section === $key) aria-current="page" @endif>{{ $name }}</a>
        @endforeach
        <a class="tab" href="{{ route('project.settings.qc') }}">Checklist QC</a>
    </nav>

    @php
        $blank = ['_method' => 'POST', 'record_id' => '', 'code' => '', 'name' => '', 'category' => '', 'is_ftth' => '0', 'is_active' => '1', 'heading' => 'Tambah '.$label];
        $formErrors = $errors->any() && ! $errors->has('delete');
        $reopen = $formErrors || $editing;
        $recordId = $formErrors ? old('record_id') : ($editing ? $record->id : null);
    @endphp
    <section class="panel min-w-0">
        <div class="panel-head">
            <h2 class="panel-title">Daftar {{ $label }}</h2>
            <button type="button" class="btn btn-primary" data-open="setting-dialog" data-action="{{ route('project.settings.store', $section) }}" data-fill="{{ json_encode($blank) }}"><x-icon name="plus" class="size-4" />Tambah {{ $label }}</button>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>{{ $label }}</th>@if ($section === 'types')<th>Alur kerja</th><th>Komponen pekerjaan</th><th>Template jadwal</th>@endif<th>Status</th><th class="text-right">Project</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                    @forelse ($records as $item)
                        <tr>
                            <td>
                                <strong>{{ $item->name }}</strong>
                                @if ($item->code && $item->code !== $item->name)
                                    <span class="num block text-xs text-muted">{{ $item->code }}</span>
                                @endif
                            </td>
                            @if ($section === 'types')
                                <td>{{ \App\Services\ProjectWorkflow::TYPES[$item->category ?? 'nro'] ?? '—' }}@if ($item->is_ftth)<span class="ml-1.5 rounded-full bg-fiber-soft px-1.5 text-[11px] font-semibold text-fiber-ink">FTTH</span>@endif</td>
                                <td><a class="link whitespace-nowrap" href="{{ route('project.settings.components', $item) }}">{{ (int) ($componentCounts[$item->id] ?? 0) }} komponen · Atur</a></td>
                                <td><a class="link whitespace-nowrap" href="{{ route('project.settings.template', $item) }}">{{ (int) ($templateCounts[$item->id] ?? 0) }} baris · Atur</a></td>
                            @endif
                            <td><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap', 'bg-ok-soft text-ok' => $item->is_active, 'bg-mist text-muted' => ! $item->is_active])>{{ $item->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="num text-right">{{ $item->projects_count }}</td>
                            <td class="text-right">
                                <button type="button" class="btn-icon" aria-label="Ubah {{ $item->name }}" data-open="setting-dialog" data-action="{{ route('project.settings.update', [$section, $item->id]) }}"
                                    data-fill="{{ json_encode(['_method' => 'PUT', 'record_id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'category' => $item->category ?? '', 'is_ftth' => (int) $item->is_ftth, 'is_active' => (int) $item->is_active, 'heading' => 'Ubah '.$item->name]) }}"><x-icon name="edit" class="size-4" /></button>
                                @if ($item->projects_count === 0)
                                    <form method="POST" action="{{ route('project.settings.destroy', [$section, $item->id]) }}" class="inline" data-confirm="Hapus {{ $label }} {{ $item->name }}? Data yang dihapus tidak bisa dikembalikan.">
                                        @csrf @method('DELETE')
                                        <button class="btn-icon" aria-label="Hapus {{ $item->name }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $section === 'types' ? 7 : 4 }}" class="py-8! text-center text-muted">Belum ada {{ $label }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($records->hasPages())<div class="border-t border-line-2 p-4">{{ $records->links() }}</div>@endif
    </section>

    <dialog id="setting-dialog" class="box max-w-lg" aria-label="{{ $label }}" @if ($reopen) data-autoopen @endif>
        <form method="POST" action="{{ $recordId ? route('project.settings.update', [$section, (int) $recordId]) : route('project.settings.store', $section) }}" class="p-4">
            @csrf
            <input type="hidden" name="_method" value="{{ $recordId ? 'PUT' : 'POST' }}">
            <input type="hidden" name="record_id" value="{{ $recordId }}">
            <h2 class="text-base font-bold" data-text="heading">{{ $recordId ? 'Ubah '.$label : 'Tambah '.$label }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="code" :label="$section === 'clients' ? 'Kode client' : 'Kode jenis'">
                    <x-input name="code" :value="$record->code" maxlength="30" :placeholder="$section === 'clients' ? 'Contoh CLT-01' : 'Contoh IKR'" required />
                </x-field>
                <x-field name="is_active" label="Status" hint="Data nonaktif tetap tampil pada Project yang sudah memakainya.">
                    <x-select name="is_active" :options="[1 => 'Aktif', 0 => 'Nonaktif']" :value="(int) $record->is_active" required />
                </x-field>
                <x-field name="name" :label="'Nama '.$label" class="sm:col-span-2"><x-input name="name" :value="$record->name" maxlength="120" required /></x-field>
                @if ($section === 'types')
                    <x-field name="category" label="Alur kerja" optional hint="Menentukan tahapan, tab, dan jenis WO project. Kosong berarti NRO.">
                        <x-select name="category" :options="\App\Models\ProjectType::CATEGORIES" :value="$record->category" empty="NRO (bawaan)" />
                    </x-field>
                    <x-field name="is_ftth" label="Jaringan FTTH" hint="Menampilkan tab FTTH: homepass, ODC/ODP, dan peta.">
                        <x-select name="is_ftth" :options="[0 => 'Bukan FTTH', 1 => 'Project FTTH']" :value="(int) $record->is_ftth" required />
                    </x-field>
                @endif
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button></div>
        </form>
    </dialog>
</x-layouts.app>
