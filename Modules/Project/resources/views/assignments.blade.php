@php
    $isTeam = $tab === 'employees';
    $canAssign = auth()->user()->can($isTeam ? 'hris.employee.manage' : 'asset.projects.manage');
    $records = $isTeam ? $employees : $assets;
    $options = $isTeam ? $employeeChoices : $assetChoices;
    $field = $isTeam ? 'employee_id' : 'asset_id';
    $label = $isTeam ? 'Karyawan' : 'Aset';
@endphp
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">{{ $isTeam ? 'Tim project' : 'Aset project' }}</h2>
        <a class="btn" href="{{ route($isTeam ? 'hris.employees.index' : 'asset.assets.index', ['project_id' => $project->id]) }}">{{ $isTeam ? 'Buka HRIS' : 'Buka Modul Aset' }}</a>
    </div>
    @if ($canAssign && $options)
        <form method="POST" action="{{ route('project.'.$tab.'.assign', $project) }}" class="flex flex-wrap items-end gap-3 border-b border-line-2 p-4">
            @csrf
            <x-field :name="$field" :label="$label"><x-select :name="$field" :options="$options" :empty="'Pilih '.mb_strtolower($label)" required /></x-field>
            <button class="btn btn-primary"><x-icon name="plus" class="size-4" />{{ $isTeam ? 'Tugaskan karyawan' : 'Tautkan aset' }}</button>
        </form>
    @endif
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{{ $label }}</th><th>Status</th>@if ($canAssign)<th>Aksi</th>@endif</tr></thead>
        <tbody>
            @forelse ($records as $record)
                <tr>
                    <td>
                        <a class="link font-semibold" href="{{ $isTeam ? route('hris.employees.show', $record) : route('asset.assets.show', $record) }}">{{ $isTeam ? $record->full_name : $record->item->name }}</a>
                        <span class="block text-xs text-muted">{{ $isTeam ? $record->employee_number : $record->asset_tag }}</span>
                    </td>
                    <td>{{ $isTeam ? (\App\Models\Employee::STATUSES[$record->employment_status] ?? $record->employment_status) : $record->statusLabel() }}</td>
                    @if ($canAssign)
                        <td><form method="POST" action="{{ route('project.'.$tab.'.release', [$project, $record]) }}" data-confirm="Lepas hubungan dengan project ini?">
                            @csrf @method('DELETE')
                            <button class="btn">Lepas</button>
                        </form></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canAssign ? 3 : 2 }}" class="text-muted">Belum ada {{ mb_strtolower($label) }} yang terhubung.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if ($records->hasPages())<div class="p-4">{{ $records->links() }}</div>@endif
</section>
@if ($isTeam)
    @php
        $canManageTeams = auth()->user()->can('project.plan.manage') && in_array($project->status, \App\Models\Project::OPEN, true);
        $blankTeam = ['_method' => 'POST', 'team_id' => '', 'name' => '', 'leader_employee_id' => '', 'project_area_id' => '', 'member_ids[]' => [], 'heading' => 'Tambah regu'];
        $editingTeam = old('_form') === 'team' ? old('team_id') : null;
    @endphp
    <section id="regu" class="panel mt-4 scroll-mt-16">
        <div class="panel-head">
            <div>
                <h2 class="panel-title">Regu lapangan</h2>
                <p class="text-xs text-muted">Kelompokkan karyawan project menjadi regu dengan satu mandor. Regu dipakai untuk penugasan pekerjaan di lapangan.</p>
            </div>
            @if ($canManageTeams && $projectEmployees)
                <button type="button" class="btn btn-primary" data-open="team-dialog" data-action="{{ route('project.teams.store', $project) }}" data-fill="{{ json_encode($blankTeam) }}"><x-icon name="plus" class="size-4" />Tambah regu</button>
            @endif
        </div>
        @if ($teams->isEmpty())
            <p class="p-6 text-center text-sm text-muted">
                {{ $projectEmployees ? 'Belum ada regu.' : 'Tugaskan karyawan ke project ini terlebih dahulu, lalu bentuk regu dari karyawan tersebut.' }}
            </p>
        @else
            <div class="grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($teams as $team)
                    <article class="min-w-0 rounded-lg border border-line-2 bg-mist/35 p-3.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h3 class="truncate font-semibold">{{ $team->name }}</h3>
                                <p class="text-xs text-muted">Mandor: <span class="font-semibold text-ink">{{ $team->leader_name ?? 'Belum ditentukan' }}</span> · {{ $team->members->count() }} orang{{ $team->area_code ? ' · Area '.$team->area_code : '' }}</p>
                            </div>
                            @if ($canManageTeams)
                                <div class="flex shrink-0 gap-1">
                                    <button type="button" class="btn-icon" aria-label="Ubah {{ $team->name }}" data-open="team-dialog" data-action="{{ route('project.teams.update', [$project, $team->id]) }}"
                                        data-fill="{{ json_encode(['_method' => 'PUT', 'team_id' => $team->id, 'name' => $team->name, 'leader_employee_id' => $team->leader_employee_id, 'project_area_id' => $team->project_area_id, 'member_ids[]' => $team->members->pluck('id')->all(), 'heading' => 'Ubah '.$team->name]) }}"><x-icon name="edit" class="size-4" /></button>
                                    <form method="POST" action="{{ route('project.teams.destroy', [$project, $team->id]) }}" data-confirm="Hapus regu {{ $team->name }}? Karyawannya tetap ditugaskan ke project.">
                                        @csrf @method('DELETE')
                                        <button class="btn-icon" aria-label="Hapus {{ $team->name }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                </div>
                            @endif
                        </div>
                        <ul class="mt-2.5 flex flex-wrap gap-1.5">
                            @forelse ($team->members as $member)
                                <li @class(['rounded px-2 py-0.5 text-xs ring-1 ring-line-2', 'bg-fiber/10 font-semibold' => $member->id === $team->leader_employee_id, 'bg-surface' => $member->id !== $team->leader_employee_id])>{{ $member->full_name }}</li>
                            @empty
                                <li class="text-xs text-muted">Belum ada anggota.</li>
                            @endforelse
                        </ul>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    @if ($canManageTeams && $projectEmployees)
        <dialog id="team-dialog" class="box max-w-xl" aria-label="Regu lapangan" @if (old('_form') === 'team' && $errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ $editingTeam ? route('project.teams.update', [$project, (int) $editingTeam]) : route('project.teams.store', $project) }}" class="p-4">
                @csrf
                <input type="hidden" name="_form" value="team">
                <input type="hidden" name="_method" value="{{ $editingTeam ? 'PUT' : 'POST' }}">
                <input type="hidden" name="team_id" value="{{ $editingTeam }}">
                <h2 class="text-base font-bold" data-text="heading">{{ $editingTeam ? 'Ubah regu' : 'Tambah regu' }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-field name="name" label="Nama regu"><x-input name="name" maxlength="100" placeholder="Regu A · Cluster Utara" required /></x-field>
                    <x-field name="leader_employee_id" label="Mandor" optional><x-select name="leader_employee_id" :options="$projectEmployees" empty="Pilih mandor" /></x-field>
                    @if ($teamAreas ?? [])
                        <x-field name="project_area_id" label="Area kerja" optional hint="WO di area ini disarankan ke regu ini."><x-select name="project_area_id" :options="$teamAreas" empty="Semua area" /></x-field>
                    @endif
                    <fieldset class="sm:col-span-2">
                        <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                            <legend class="label mb-0!">Anggota</legend>
                            <span class="num text-xs font-medium text-muted" data-checked-count="team-members">{{ count((array) old('member_ids', [])) }} dicentang</span>
                        </div>
                        @if (count($projectEmployees) > 6)
                            <input type="search" class="input mb-2" placeholder="Cari nama atau NIK..." data-filter-list="team-members" aria-label="Cari anggota">
                        @endif
                        <div id="team-members" class="grid max-h-56 gap-1 overflow-y-auto rounded-md border border-line bg-surface p-2 sm:grid-cols-2">
                            @foreach ($projectEmployees as $id => $name)
                                <label class="flex cursor-pointer items-center gap-2.5 rounded px-2 py-1.5 text-sm hover:bg-mist/70" data-filter-text="{{ mb_strtolower($name) }}">
                                    <input type="checkbox" class="check" name="member_ids[]" value="{{ $id }}" @checked(in_array((string) $id, array_map('strval', (array) old('member_ids', [])), true))>
                                    <span class="min-w-0 truncate">{{ $name }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="hint mt-1.5">Mandor otomatis masuk regu. Satu karyawan hanya bisa berada di satu regu per project.</p>
                        @error('member_ids')<p class="error">{{ $message }}</p>@enderror
                        @error('member_ids.*')<p class="error">{{ $message }}</p>@enderror
                    </fieldset>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan regu</button></div>
            </form>
        </dialog>
    @endif
@endif
