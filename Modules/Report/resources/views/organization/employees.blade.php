@php $subtitle = $focus ? "Mulai dari ".$focus->full_name : "Berdasarkan nama karyawan"; @endphp
<x-layouts.app title="Struktur organisasi per karyawan">
    <x-page-head title="Struktur organisasi per karyawan" meta="Siapa melapor kepada siapa, menurut atasan langsung di data karyawan. Klik nama untuk menampilkan bagan mulai dari orang itu.">
        <a href="{{ route('report.structure.positions') }}" class="btn"><x-icon name="flow" class="size-4" />Per jabatan</a>
        <a href="{{ route('report.structure.export') }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
    </x-page-head>

    <section class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <label class="flex items-center gap-2 text-[13px] text-muted">Mulai dari
                <select name="employee" class="input input-sm w-auto max-w-72">
                    <option value="">Puncak struktur</option>
                    @foreach ($everyone as $id => $label)<option value="{{ $id }}" @selected($focus?->id === $id)>{{ $label }}</option>@endforeach
                </select>
            </label>
            @if ($focus)
                @if ($focus->manager_id && $focus->manager?->employment_status === 'active')<a href="{{ route('report.structure.employees', ['employee' => $focus->manager_id]) }}" class="text-[13px] font-semibold text-fiber hover:underline">Naik ke {{ $focus->manager->full_name }}</a>@endif
                <a href="{{ route('report.structure.employees') }}" class="text-[13px] font-semibold text-fiber hover:underline">Tampilkan semua</a>
            @endif
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $total }} karyawan aktif · {{ $withoutManager }} tanpa atasan</span>
        </form>
        @if ($roots->isEmpty())
            <p class="px-4 py-12 text-center text-[13px] text-muted">Belum ada karyawan aktif.</p>
        @else
            <div class="org-board m-3">
                @include('report::organization._board-head', ['subtitle' => $subtitle])
                <div class="relative z-10 overflow-x-auto" data-org-scroll>
                <div class="org-tree">
                    <ul>
                        @foreach ($roots as $employee)
                            @include('report::organization._employee-node', ['employee' => $employee, 'seen' => []])
                        @endforeach
                    </ul>
                </div>
                </div>
            </div>
        @endif
    </section>
</x-layouts.app>
