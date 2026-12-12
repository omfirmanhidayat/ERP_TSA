@php
    use App\Http\Controllers\ProjectSettingsController;

    $editing = $record->exists;
    $title = $editing ? 'Ubah '.$label : 'Tambah '.$label;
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

    <div class="grid grid-cols-1 gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(16rem,22rem)]">
        <section class="panel min-w-0 self-start">
            <div class="panel-head"><h2 class="panel-title">Daftar {{ $label }}</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>{{ $label }}</th>@if ($section === 'types')<th>Kategori</th><th>Template jadwal</th>@endif<th>Status</th><th class="text-right">Project</th><th><span class="sr-only">Aksi</span></th></tr></thead>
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
                                    <td>{{ \App\Models\ProjectType::CATEGORIES[$item->category] ?? '—' }}@if ($item->is_ftth)<span class="ml-1.5 rounded-full bg-fiber-soft px-1.5 text-[11px] font-semibold text-fiber-ink">FTTH</span>@endif</td>
                                    <td><a class="link whitespace-nowrap" href="{{ route('project.settings.template', $item) }}">{{ (int) ($templateCounts[$item->id] ?? 0) }} baris · Atur</a></td>
                                @endif
                                <td><span @class(['rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap', 'bg-ok-soft text-ok' => $item->is_active, 'bg-mist text-muted' => ! $item->is_active])>{{ $item->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td class="num text-right">{{ $item->projects_count }}</td>
                                <td class="text-right">
                                    <a class="btn" href="{{ route('project.settings', [$section, 'edit' => $item->id]).'#form-pengaturan' }}">
                                        <x-icon name="edit" class="size-4" />Ubah
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $section === 'types' ? 6 : 4 }}" class="py-8! text-center text-muted">Belum ada {{ $label }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($records->hasPages())<div class="border-t border-line-2 p-4">{{ $records->links() }}</div>@endif
        </section>

        <form id="form-pengaturan" method="POST" action="{{ $editing ? route('project.settings.update', [$section, $record->id]) : route('project.settings.store', $section) }}" class="panel min-w-0 self-start scroll-mt-16">
            @csrf
            @if ($editing) @method('PUT') @endif
            <div class="panel-head"><h2 class="panel-title">{{ $title }}</h2></div>
            <div class="grid gap-4 p-4">
                <x-field name="code" :label="$section === 'clients' ? 'Kode client' : 'Kode jenis'">
                    <x-input name="code" :value="$record->code" maxlength="30" :placeholder="$section === 'clients' ? 'Contoh CLT-01' : 'Contoh IKR'" required />
                </x-field>
                <x-field name="name" :label="'Nama '.$label"><x-input name="name" :value="$record->name" maxlength="120" required /></x-field>
                @if ($section === 'types')
                    <x-field name="category" label="Kategori" optional hint="Deployment, maintenance, atau dismantle. Dipakai untuk rekap WO dan laporan.">
                        <x-select name="category" :options="\App\Models\ProjectType::CATEGORIES" :value="$record->category" empty="Pilih kategori" />
                    </x-field>
                    <x-field name="is_ftth" label="Jaringan FTTH" hint="Project berjenis ini menampilkan tab FTTH: homepass per cluster, ODC/ODP, dan peta jaringan.">
                        <x-select name="is_ftth" :options="[0 => 'Bukan FTTH', 1 => 'Project FTTH']" :value="(int) $record->is_ftth" required />
                    </x-field>
                @endif
                <x-field name="is_active" label="Status" hint="Data nonaktif tetap tampil pada Project yang sudah menggunakannya.">
                    <x-select name="is_active" :options="[1 => 'Aktif', 0 => 'Nonaktif']" :value="(int) $record->is_active" required />
                </x-field>
                <div class="flex flex-wrap justify-end gap-2">
                    @if ($editing)<a class="btn" href="{{ route('project.settings', $section) }}">Batal</a>@endif
                    <button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button>
                </div>
            </div>
        </form>
    </div>
</x-layouts.app>
