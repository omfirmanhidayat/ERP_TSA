@php
    use App\Http\Controllers\Report\RequestReportController;
    $filters = ['q', 'unit', 'position', 'status', 'kind'];
    $unit = $type === 'overtime' ? 'jam' : 'hari';
    $meta = [
        'leave' => 'Semua pengajuan cuti yang tanggalnya jatuh di bulan ini, dari web dan aplikasi, apa pun statusnya.',
        'permit' => 'Semua pengajuan izin yang tanggalnya jatuh di bulan ini, dari web dan aplikasi, apa pun statusnya.',
        'overtime' => 'Semua pengajuan lembur di bulan ini. Jam yang disetujui dibayar lewat komponen Upah Lembur saat gaji dihitung.',
    ][$type];
@endphp
<x-layouts.app :title="'Laporan '.strtolower($title)">
    <x-page-head :title="'Laporan '.strtolower($title).' '.$month->translatedFormat('F Y')" :meta="$meta">
        <x-month-nav :month="$month" route="report.requests" :params="['type' => $type]" />
        <a href="{{ route('report.requests.export', [$type, ...request()->only($filters), 'month' => $month->format('Y-m')]) }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
    </x-page-head>

    <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Pengajuan" :icon="['leave' => 'calendar', 'permit' => 'door', 'overtime' => 'moon'][$type]" :value="$stats['total']" :order="0">{{ $stats['pending'] }} menunggu keputusan</x-stat>
        <x-stat label="Disetujui" icon="check" :value="$stats['approved']" :order="1" :href="route('report.requests', [$type, 'month' => $month->format('Y-m'), 'status' => 'approved'])">{{ $stats['people'] }} karyawan</x-stat>
        <x-stat :label="ucfirst($unit).' disetujui'" icon="clock" :value="$stats['size']" :suffix="$unit" :order="2">total {{ strtolower($title) }}</x-stat>
        <x-stat label="Ditolak atau batal" icon="x" :value="$stats['rejected']" :order="3" :href="route('report.requests', [$type, 'month' => $month->format('Y-m'), 'status' => 'rejected'])">tidak berlaku</x-stat>
    </div>

    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            @include('report::_employee-filters')
            <select name="kind" aria-label="Jenis" class="input input-sm w-auto max-w-52">
                <option value="">{{ $type === 'overtime' ? 'Semua jenis hari' : 'Semua jenis '.strtolower($title) }}</option>
                @foreach ($kinds as $key => $name)<option value="{{ $key }}" @selected((string) request('kind') === (string) $key)>{{ $name }}</option>@endforeach
            </select>
            <select name="status" aria-label="Status" class="input input-sm w-auto">
                <option value="">Semua status</option>
                @foreach (RequestReportController::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
            </select>
            @if (request()->hasAny($filters))<a href="{{ route('report.requests', [$type, 'month' => $month->format('Y-m')]) }}" class="text-[13px] font-semibold text-fiber hover:underline">Hapus saringan</a>@endif
            <span class="num text-[13px] text-muted sm:ml-auto">{{ $rows->count() }} pengajuan</span>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Karyawan</th><th>{{ $type === 'overtime' ? 'Jenis hari' : 'Jenis' }}</th><th>Tanggal</th><th class="text-right">{{ ucfirst($unit) }}</th><th>Alasan</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="min-w-44"><b class="font-semibold">{{ $row->full_name }}</b><span class="block text-xs text-muted">{{ $row->position_name ?? $row->job_title ?? 'Tanpa jabatan' }} · {{ $row->unit_name ?? 'Tanpa unit' }}</span></td>
                            <td class="min-w-36">{{ $row->kind }}</td>
                            <td class="num whitespace-nowrap">{{ $row->period }}</td>
                            <td class="num text-right">{{ rtrim(rtrim(number_format($row->size, 2, ',', '.'), '0'), ',') }}</td>
                            <td class="max-w-sm">
                                <span class="line-clamp-2 text-[13px]" title="{{ $row->reason }}">{{ $row->reason }}</span>
                                @if ($row->has_attachment)<a class="link text-xs" href="{{ route('hris.requests.attachment', [$type, $row->id]) }}" target="_blank" rel="noopener">Lihat lampiran</a>@endif
                            </td>
                            <td><x-request-status :status="$row->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada pengajuan {{ strtolower($title) }}{{ request()->hasAny($filters) ? ' yang cocok dengan saringan' : ' di bulan ini' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.app>
