@php
    use App\Http\Controllers\HrisEmployeeController;
    use App\Models\Employee;
    $missing = HrisEmployeeController::GAPS[request('missing')] ?? null;
    $isFiltered = request()->anyFilled(['q', 'unit', 'type', 'missing', 'project_id']);
    $heading = $isTeamView ? 'Tim saya' : 'Karyawan';
@endphp
<x-layouts.app :title="$heading">
    <x-page-head :title="$heading">
        @can('create', Employee::class)
            <a href="{{ route('hris.employees.export', request()->only(['q', 'unit', 'type', 'missing', 'project_id'])) }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
            <a href="{{ route('hris.employees.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Tambah karyawan</a>
        @endcan
    </x-page-head>

    <div class="panel">
        <nav class="tabs" aria-label="Status karyawan">
            @foreach (Employee::STATUSES as $key => $label)
                <a class="tab" href="{{ route('hris.employees.index', [...request()->except(['page', 'status']), 'status' => $key]) }}" @if ($status === $key) aria-current="true" @endif>{{ $label }} <span class="num">{{ $counts[$key] ?? 0 }}</span></a>
            @endforeach
        </nav>
        <form method="GET" data-filter class="flex flex-wrap gap-2 border-b border-line-2 px-4 py-3">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="missing" value="{{ request('missing') }}">
            <label class="relative w-full sm:w-72"><span class="sr-only">Cari karyawan</span><x-icon name="search" class="absolute top-2.5 left-3 size-4 text-muted" /><input name="q" type="search" value="{{ request('q') }}" placeholder="Nama, nomor, jabatan, telepon" class="input input-sm pl-9"></label>
            <select name="unit" aria-label="Unit" class="input input-sm w-auto max-w-48">
                <option value="">Semua unit</option>
                @foreach ($units as $unit)<option value="{{ $unit->id }}" @selected(request('unit') == $unit->id)>{{ $unit->name }}</option>@endforeach
            </select>
            <select name="type" aria-label="Jenis kepegawaian" class="input input-sm w-auto">
                <option value="">Semua jenis</option>
                @foreach (Employee::TYPES as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endforeach
            </select>
            <select name="sort" aria-label="Urutkan" class="input input-sm w-auto">
                <option value="name" @selected($sort === 'name')>Urut nama</option>
                <option value="number" @selected($sort === 'number')>Urut nomor</option>
                <option value="join" @selected($sort === 'join')>Terbaru bergabung</option>
            </select>
            @php($projectOptions = \App\Models\Project::references(auth()->user(), false, 'hris'))
            @if ($projectOptions)
                <x-select name="project_id" :options="$projectOptions" :value="request('project_id')" empty="Semua project" aria-label="Project" class="input-sm w-auto max-w-full" />
            @endif
            @if ($isFiltered)
                <a href="{{ route('hris.employees.index', ['status' => $status]) }}" class="btn border-transparent text-muted">Hapus saringan</a>
            @endif
        </form>
        @if ($missing)
            <p class="border-b border-line-2 bg-amber-soft px-4 py-2 text-[13px] text-amber-ink">Menampilkan karyawan yang {{ $missing }}.</p>
        @endif
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Karyawan</th><th>Jabatan</th><th>Atasan</th><th>Lokasi absen</th><th>Jenis</th><th>Masa kerja</th></tr></thead>
                <tbody>
                    @forelse ($employees as $employee)
                        @php($left = $employee->contractDaysLeft())
                        <tr data-row>
                            <td>
                                <div class="flex items-center gap-3">
                                    <x-avatar :employee="$employee" />
                                    <div>
                                        <a data-main href="{{ route('hris.employees.show', $employee) }}" class="font-semibold whitespace-nowrap hover:underline">{{ $employee->full_name }}</a>
                                        <span class="num block text-xs text-muted">{{ $employee->employee_number }}</span>
                                    </div>
                                </div>
                            </td>
                            <td>{{ $employee->job_title ?? '–' }}<span class="block text-xs text-muted">{{ $employee->unit?->name ?? 'Tanpa unit' }}</span></td>
                            <td class="whitespace-nowrap">{{ $employee->manager?->full_name ?? '–' }}</td>
                            <td>
                                @if ($employee->currentSites->isEmpty())
                                    <span class="text-muted">Belum diatur</span>
                                @else
                                    {{ $employee->currentSites->pluck('name')->join(', ') }}
                                @endif
                            </td>
                            <td class="whitespace-nowrap">
                                {{ Employee::TYPES[$employee->employment_type] ?? $employee->employment_type }}
                                @if ($left !== null && $left <= 45)
                                    <span class="num block text-xs font-semibold {{ $left <= 14 ? 'text-danger' : 'text-amber-ink' }}">{{ $left < 0 ? 'Kontrak lewat '.abs($left).' hari' : 'Berakhir '.$left.' hari lagi' }}</span>
                                @endif
                            </td>
                            <td class="num whitespace-nowrap">{{ $employee->tenure() }}<span class="block text-xs text-muted">sejak {{ $employee->join_date->translatedFormat('M Y') }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12! text-center text-muted">
                                @if ($isFiltered)
                                    Tidak ada karyawan yang cocok. <a class="link" href="{{ route('hris.employees.index', ['status' => $status]) }}">Hapus saringan</a>
                                @elseif ($isTeamView && $status === 'active')
                                    Belum ada bawahan yang terhubung dengan Anda.
                                @else
                                    Tidak ada karyawan dengan status ini.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $employees->links() }}
    </div>
</x-layouts.app>
