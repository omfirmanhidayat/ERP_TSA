@php $subtitle = "Berdasarkan jabatan"; @endphp
<x-layouts.app title="Struktur organisasi per jabatan">
    <x-page-head title="Struktur organisasi per jabatan" meta="Jabatan di rank jabatan, disusun menurut atasan defaultnya. R1 berarti rank 1, yang paling tinggi; angka di kanan kartu adalah jumlah karyawan aktif yang memegangnya.">
        <a href="{{ route('report.structure.employees') }}" class="btn"><x-icon name="users" class="size-4" />Per nama karyawan</a>
        <a href="{{ route('report.ranks.export') }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
    </x-page-head>

    <section class="panel">
        @if ($roots->isEmpty())
            <p class="px-4 py-12 text-center text-[13px] text-muted">Belum ada jabatan. Tambahkan di HRIS › Pengaturan › Jabatan.</p>
        @else
            <div class="org-board m-3">
                @include('report::organization._board-head', ['subtitle' => $subtitle])
                <div class="relative z-10 overflow-x-auto" data-org-scroll>
                <div class="org-tree">
                    <ul>
                        @foreach ($roots as $position)
                            @include('report::organization._position-node', ['position' => $position])
                        @endforeach
                    </ul>
                </div>
                </div>
            </div>
        @endif
    </section>

    @if ($unassigned->isNotEmpty())
        <section class="panel mt-3">
            <div class="panel-head"><h2 class="panel-title">Belum memilih jabatan</h2><span class="num text-[13px] text-muted">{{ $unassigned->count() }} karyawan aktif</span></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Karyawan</th><th>Jabatan lama</th><th>Unit</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                    <tbody>
                        @foreach ($unassigned as $employee)
                            <tr>
                                <td><b>{{ $employee->full_name }}</b><span class="block text-xs text-muted">{{ $employee->employee_number }}</span></td>
                                <td>{{ $employee->job_title ?? '–' }}</td>
                                <td>{{ $employee->unit?->name ?? '–' }}</td>
                                <td class="text-right">@can('update', $employee)<a class="link" href="{{ route('hris.employees.edit', $employee) }}">Pilih jabatan</a>@endcan</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.app>
