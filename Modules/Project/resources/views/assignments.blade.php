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
