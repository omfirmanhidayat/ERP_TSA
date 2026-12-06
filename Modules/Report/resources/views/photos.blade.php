@php
    $filters = ['q', 'unit', 'position'];
    $photo = fn ($record, string $moment) => route('hris.attendance.photo', [$record, $moment]);
@endphp
<x-layouts.app title="Foto karyawan dan absensi">
    <x-page-head title="Foto karyawan dan absensi" meta="Foto yang diambil saat absen masuk dan pulang, di web dan aplikasi Android. Lihat per tanggal, atau foto absen terakhir setiap karyawan sebagai foto karyawan.">
        <div class="flex rounded-md border border-line p-0.5 text-[13px] font-semibold">
            <a href="{{ route('report.photos', [...request()->only($filters), 'date' => $date->format('Y-m-d')]) }}" @class(['rounded px-3 py-1', 'bg-navy-2 text-white' => $view === 'day', 'text-muted hover:text-ink' => $view !== 'day'])>Per tanggal</a>
            <a href="{{ route('report.photos', [...request()->only($filters), 'view' => 'employees']) }}" @class(['rounded px-3 py-1', 'bg-navy-2 text-white' => $view === 'employees', 'text-muted hover:text-ink' => $view !== 'employees'])>Per karyawan</a>
        </div>
    </x-page-head>

    @if ($view === 'day')
        <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <x-stat label="Absen masuk" icon="clock" :value="$stats['checked_in']" :order="0">{{ $date->translatedFormat('j F Y') }}</x-stat>
            <x-stat label="Foto masuk" icon="camera" :value="$stats['in_photos']" :order="1">tersimpan</x-stat>
            <x-stat label="Foto pulang" icon="camera" :value="$stats['out_photos']" :order="2">tersimpan</x-stat>
            <x-stat label="Belum absen pulang" icon="warn" :value="$stats['not_out']" :order="3" :alert="$stats['not_out'] > 0 && ! $date->isToday()">sudah masuk, belum pulang</x-stat>
        </div>
    @endif

    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            @if ($view === 'day')
                <a class="btn-icon" href="{{ route('report.photos', [...request()->except(['date', 'page']), 'date' => $date->subDay()->format('Y-m-d')]) }}" aria-label="Hari sebelumnya"><x-icon name="left" /></a>
                <input type="date" name="date" value="{{ $date->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" aria-label="Tanggal" class="input input-sm w-auto">
                @if ($date->isToday())<span class="btn-icon pointer-events-none opacity-40"><x-icon name="right" /></span>@else<a class="btn-icon" href="{{ route('report.photos', [...request()->except(['date', 'page']), 'date' => $date->addDay()->format('Y-m-d')]) }}" aria-label="Hari berikutnya"><x-icon name="right" /></a>@endif
            @else
                <input type="hidden" name="view" value="employees">
            @endif
            @include('report::_employee-filters')
            @if (request()->hasAny($filters))<a href="{{ route('report.photos', request()->only(['view', 'date'])) }}" class="text-[13px] font-semibold text-fiber hover:underline">Hapus saringan</a>@endif
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $records->total() }} {{ $view === 'day' ? 'absensi berfoto' : 'karyawan aktif' }}</span>
        </form>

        @if ($records->isEmpty())
            <p class="px-4 py-12 text-center text-[13px] text-muted">{{ $view === 'day' ? 'Belum ada foto absen pada tanggal ini' : 'Tidak ada karyawan' }}{{ request()->hasAny($filters) ? ' yang cocok dengan saringan' : '' }}.</p>
        @else
            <div class="grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                @foreach ($records as $item)
                    @php
                        $employee = $view === 'day' ? $item->employee : $item;
                        $record = $view === 'day' ? $item : $latest->get($item->latest_record_id);
                    @endphp
                    <article class="overflow-hidden rounded-lg border border-line-2">
                        <header class="flex items-center gap-2.5 px-3 py-2">
                            <x-avatar :employee="$employee" />
                            <div class="min-w-0">
                                <b class="block truncate text-[13px]">{{ $employee->full_name }}</b>
                                <span class="block truncate text-xs text-muted">{{ $employee->position?->name ?? $employee->job_title ?? 'Tanpa jabatan' }} · {{ $employee->unit?->name ?? 'Tanpa unit' }}</span>
                            </div>
                        </header>
                        @if ($view === 'day')
                            <div class="grid grid-cols-2 gap-px bg-line-2">
                                @foreach (['in' => ['Masuk', $record->check_in_photo_path, $record->check_in_at], 'out' => ['Pulang', $record->check_out_photo_path, $record->check_out_at]] as $moment => [$label, $path, $time])
                                    <figure class="bg-surface">
                                        @if ($path)
                                            <a href="{{ $photo($record, $moment) }}" target="_blank" rel="noopener"><img src="{{ $photo($record, $moment) }}" alt="Foto {{ strtolower($label) }} {{ $employee->full_name }}" loading="lazy" class="aspect-[3/4] w-full bg-mist object-cover"></a>
                                        @else
                                            <span class="flex aspect-[3/4] w-full items-center justify-center bg-mist text-xs text-muted">Tanpa foto</span>
                                        @endif
                                        <figcaption class="px-2 py-1 text-xs"><b>{{ $label }}</b> <span class="num text-muted">{{ $time?->format('H:i') ?? '–' }}</span></figcaption>
                                    </figure>
                                @endforeach
                            </div>
                            <p class="px-3 py-1.5 text-xs text-muted">{{ $record->site?->name ?? 'Lokasi tidak tercatat' }}@if ($record->late_minutes) · <span class="text-amber-ink">terlambat {{ $record->late_minutes }} menit</span>@endif</p>
                        @elseif ($record)
                            <a href="{{ $photo($record, 'in') }}" target="_blank" rel="noopener"><img src="{{ $photo($record, 'in') }}" alt="Foto {{ $employee->full_name }}" loading="lazy" class="aspect-square w-full bg-mist object-cover"></a>
                            <p class="px-3 py-1.5 text-xs text-muted">Absen masuk {{ $record->work_date->translatedFormat('j M Y') }}, {{ $record->check_in_at?->format('H:i') }}</p>
                        @else
                            <span class="flex aspect-square w-full items-center justify-center bg-mist text-xs text-muted">Belum pernah absen dengan foto</span>
                        @endif
                    </article>
                @endforeach
            </div>
            @if ($records->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $records->links() }}</div>@endif
        @endif
    </div>
</x-layouts.app>
