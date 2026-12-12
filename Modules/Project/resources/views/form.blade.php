@php
    use App\Models\Project;
    $editing = $project->exists;
    $title = $editing ? 'Ubah Project' : 'Tambah Project';
@endphp
<x-layouts.app :title="$title">
    <x-page-head :title="$title" :back="$editing ? route('project.show', $project) : route('project.projects')" back-label="Daftar Project">
        <a class="btn" href="{{ route('project.settings') }}"><x-icon name="sliders" class="size-4" />Client & Jenis Project</a>
    </x-page-head>
    <form method="POST" action="{{ $editing ? route('project.update', $project) : route('project.store') }}" class="grid grid-cols-1 gap-3 lg:grid-cols-[minmax(16rem,22rem)_minmax(0,1fr)]">
        @csrf
        @if ($editing) @method('PUT') @endif
        <section class="panel min-w-0 self-start">
            <div class="panel-head"><h2 class="panel-title">Identitas Project</h2></div>
            <div class="grid gap-4 p-4">
                <x-field name="code" label="Kode project"><x-input name="code" :value="$project->code" maxlength="30" placeholder="PRJ-001" required /></x-field>
                <x-field name="name" label="Nama project"><x-input name="name" :value="$project->name" maxlength="150" required /></x-field>
                <x-field name="status" label="Status"><x-select name="status" :options="Project::STATUSES" :value="$project->status" required /></x-field>
                <button class="btn btn-primary justify-center">Simpan Project</button>
            </div>
        </section>
        <section class="panel min-w-0 self-start">
            <div class="panel-head"><h2 class="panel-title">Rincian Project</h2></div>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <x-field name="project_client_id" label="Client" optional :hint="! $project->project_client_id && $project->client ? 'Client tersimpan: '.$project->client : null">
                    <x-select name="project_client_id" :options="$clients" :value="$project->project_client_id" empty="Pilih Client" />
                </x-field>
                <x-field name="project_type_id" label="Jenis Project" optional hint="Jenis menentukan alur project: NRO, IKR, Maintenance, atau Dismantle. Tahapan dan tab mengikuti alurnya.">
                    <x-select name="project_type_id" :options="$types" :value="$project->project_type_id" empty="Pilih jenis" />
                </x-field>
                @if (! $editing && $templateTypes !== [])
                    <label class="flex items-start gap-2.5 rounded-md border border-line-2 bg-mist/40 p-3 text-[13px] sm:col-span-2">
                        <input type="checkbox" class="check mt-0.5" name="use_template" value="1" @checked(old('_token') ? old('use_template') : true)>
                        <span>Isi jadwal dari template Jenis Project<span class="hint mt-0.5 block">Milestone dan pekerjaan bawaan disusun mulai tanggal mulai project. Jenis yang punya template: {{ collect($templateTypes)->map(fn ($id) => $types[$id] ?? null)->filter()->implode(', ') ?: '—' }}.</span></span>
                    </label>
                @endif
                @if ($picChoices !== null)
                    <x-field name="pic_employee_id" label="PIC project" optional hint="Penanggung jawab dari data karyawan HRIS.">
                        <x-select name="pic_employee_id" :options="$picChoices" :value="$project->pic_employee_id" empty="Pilih PIC" />
                    </x-field>
                @endif
                @if (auth()->user()->can('project.documents.view') && auth()->user()->can('project.amounts.view'))
                    <x-field name="contract_value" label="Nilai kontrak (Rp)" optional hint="Terisi otomatis dari kontrak atau addendum terbaru di tab Kontrak & SPK.">
                        <x-money name="contract_value" :value="$project->contract_value" maxlength="15" />
                    </x-field>
                @endif
                @php
                    $chosenSites = array_map('intval', old('work_sites_submitted') ? (array) old('work_site_ids', []) : $selectedWorkSites);
                @endphp
                <fieldset class="sm:col-span-2">
                    <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                        <legend class="label mb-0!">Lokasi Project <span class="font-normal text-muted">(Opsional)</span></legend>
                        <span class="num text-xs font-medium text-muted" data-checked-count="project-work-sites">{{ count($chosenSites) }} dicentang</span>
                    </div>
                    <input type="hidden" name="work_sites_submitted" value="1">
                    @if ($workSites->count() > 5)
                        <input type="search" class="input mb-2" placeholder="Cari kode atau nama lokasi..." data-filter-list="project-work-sites" aria-label="Cari lokasi kerja">
                    @endif
                    <div id="project-work-sites" class="grid max-h-56 gap-1 overflow-y-auto rounded-md border border-line bg-surface p-2 sm:grid-cols-2">
                        @forelse ($workSites as $site)
                            <label class="flex cursor-pointer items-center gap-2.5 rounded px-2 py-1.5 text-sm hover:bg-mist/70" data-filter-text="{{ mb_strtolower($site->code.' '.$site->name) }}">
                                <input type="checkbox" class="check" name="work_site_ids[]" value="{{ $site->id }}" @checked(in_array($site->id, $chosenSites, true))>
                                <span class="min-w-0 truncate">{{ $site->name }}{{ $site->is_active ? '' : ' (Nonaktif)' }} <span class="num text-xs text-muted">{{ $site->code }}</span></span>
                            </label>
                        @empty
                            <p class="px-2 py-2 text-[13px] text-muted sm:col-span-2">Belum ada lokasi kerja di HRIS.</p>
                        @endforelse
                    </div>
                    <p class="hint mt-1.5">
                        @if ($chosenSites === [] && $project->location)
                            Lokasi tersimpan: {{ $project->location }}.
                        @endif
                        Pilih satu atau lebih lokasi dari Lokasi Kerja HRIS.
                    </p>
                    @error('work_site_ids')<p class="error">{{ $message }}</p>@enderror
                    @error('work_site_ids.*')<p class="error">{{ $message }}</p>@enderror
                    @error('work_site_id')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
                <x-field name="starts_on" label="Tanggal mulai"><x-input name="starts_on" type="date" :value="$project->starts_on?->toDateString()" required /></x-field>
                <x-field name="ends_on" label="Target selesai" optional><x-input name="ends_on" type="date" :value="$project->ends_on?->toDateString()" /></x-field>
                @if (auth()->user()->can('accounting.view') && auth()->user()->can('project.amounts.view'))
                    <x-field name="budget" label="Pagu anggaran project (Rp)"><x-money name="budget" :value="$project->budget ?? 0" maxlength="15" required /></x-field>
                @endif
                <div class="sm:col-span-2">
                    <x-field name="description" label="Ruang lingkup" optional><textarea id="description" name="description" class="input" rows="5" maxlength="3000">{{ old('description', $project->description) }}</textarea></x-field>
                </div>
            </div>
        </section>
    </form>

    @if ($editing && auth()->user()->can('project.delete'))
        <section class="panel mt-3 border-danger/30" aria-label="Hapus project">
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3.5">
                <div>
                    <h2 class="panel-title text-danger">Hapus project</h2>
                    <p class="text-[13px] text-muted">Menghapus project beserta jadwal, kontrak, WO, progres, QC, opname, dana, dan dokumennya. Tidak bisa dibatalkan. Project yang sudah dipakai Accounting, Aset, Inventory, atau Payroll tidak bisa dihapus; ubah statusnya menjadi Dibatalkan.</p>
                </div>
                <button type="button" class="btn border-danger/40 text-danger" data-open="delete-project-dialog"><x-icon name="trash" class="size-4" />Hapus project</button>
            </div>
        </section>
        <dialog id="delete-project-dialog" class="box max-w-md" aria-label="Hapus project" @error('confirm_code') data-autoopen @enderror>
            <form method="POST" action="{{ route('project.destroy', $project) }}" class="p-4">
                @csrf @method('DELETE')
                <h2 class="text-base font-bold">Hapus {{ $project->code }}?</h2>
                <p class="mt-1 text-[13px] text-muted">Seluruh data project ini ikut terhapus dan tidak bisa dikembalikan.</p>
                <x-field name="confirm_code" class="mt-4" :label="'Ketik '.$project->code.' untuk menghapus'"><x-input name="confirm_code" autocomplete="off" required /></x-field>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-danger"><x-icon name="trash" class="size-4" />Hapus permanen</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
