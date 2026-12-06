@php use App\Models\Position; @endphp
<x-layouts.app title="Rank jabatan">
    <x-page-head title="Rank jabatan" meta="Urutan jabatan dari yang paling tinggi (rank 1) beserta karyawan aktif yang memegangnya. Rank dan atasan default diatur di HRIS › Pengaturan › Jabatan.">
        @can('hris.settings.manage')<a href="{{ route('hris.positions.index') }}" class="btn"><x-icon name="sliders" class="size-4" />Atur jabatan</a>@endcan
        <a href="{{ route('report.ranks.export') }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
    </x-page-head>

    <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Jabatan" icon="tag" :value="$stats['positions']" :order="0">dalam {{ $stats['ranks'] }} tingkat rank</x-stat>
        <x-stat label="Jabatan terisi" icon="users" :value="$stats['filled']" :order="1">punya pemegang aktif</x-stat>
        <x-stat label="Jabatan kosong" icon="warn" :value="$stats['positions'] - $stats['filled']" :order="2">belum ada pemegang</x-stat>
        <x-stat label="Tanpa jabatan" icon="user" :value="$stats['unassigned']" :order="3" :alert="$stats['unassigned'] > 0" :href="route('report.structure.positions')">karyawan aktif, jabatan lama</x-stat>
    </div>

    <div class="grid gap-3">
        @forelse ($ranks as $rank => $positions)
            <section class="panel">
                <div class="panel-head">
                    <h2 class="panel-title flex items-center gap-2.5"><span class="num inline-flex size-7 items-center justify-center rounded-full bg-navy-2 text-[13px] font-bold text-white">{{ $rank }}</span>{{ Position::rankLabel($rank) }}</h2>
                    <span class="num text-[13px] text-muted">{{ $positions->count() }} jabatan · {{ $positions->sum(fn ($position) => $position->employees->count()) }} orang</span>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th class="w-64">Jabatan</th><th class="w-56">Atasan default</th><th>Pemegang</th></tr></thead>
                        <tbody>
                            @foreach ($positions as $position)
                                <tr @class(['text-muted' => ! $position->is_active])>
                                    <td><b>{{ $position->name }}</b><span class="block text-xs text-muted">{{ $position->code }}{{ $position->is_active ? '' : ' · tidak dipakai' }}</span></td>
                                    <td>{{ $position->parent?->name ?? '–' }}</td>
                                    <td>
                                        @forelse ($position->employees as $employee)
                                            <a href="{{ route('report.structure.employees', ['employee' => $employee->id]) }}" class="mr-1.5 mb-1 inline-flex items-center gap-1.5 rounded-full border border-line-2 py-0.5 pr-2.5 pl-0.5 text-[13px] hover:border-fiber/50"><x-avatar :employee="$employee" class="size-6! text-[10px]!" />{{ $employee->full_name }}</a>
                                        @empty
                                            <span class="text-[13px] text-muted">Belum ada pemegang</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @empty
            <p class="panel px-4 py-12 text-center text-[13px] text-muted">Belum ada jabatan.</p>
        @endforelse
    </div>
</x-layouts.app>
