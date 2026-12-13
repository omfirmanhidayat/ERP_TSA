@php
    use App\Services\ProjectOrders;

    $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j F Y') : '—';
@endphp
<x-layouts.app :title="'BA Pengembalian '.$handover->number">
    <div class="no-print mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3">
        <a href="{{ route('project.show', [$project, 'tab' => 'inventory']) }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink"><x-icon name="left" class="size-4" />Material</a>
        <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    <article class="panel print-sheet accounting-print mx-auto max-w-3xl text-[13px]">
        @include('accounting::print-letterhead', ['heading' => 'Berita Acara Pengembalian Perangkat', 'number' => $handover->number])
        <p class="p-5 sm:px-8">Pada {{ $date($handover->handed_on) }} pelaksana menyerahkan perangkat hasil dismantle project <b>{{ $project->code }} · {{ $project->name }}</b> kepada {{ $project->displayedClient() ?? 'client' }}, diterima oleh <b>{{ $handover->receiver }}</b>, dengan rincian:</p>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>No</th><th>WO</th><th>Pelanggan</th><th>Perangkat & SN</th><th>Status</th><th>Kondisi</th></tr></thead>
            <tbody>
                @foreach ($devices as $index => $device)
                    <tr><td class="num">{{ $index + 1 }}</td><td class="num">{{ $device->number }}</td><td>{{ $device->customer ?? '—' }}@if ($device->service_id)<span class="block text-xs text-muted">{{ $device->service_id }}</span>@endif</td>
                        <td>{{ $device->device }} <span class="num">{{ $device->serial }}</span></td><td>{{ ProjectOrders::DEVICE_STATUSES[$device->status] ?? $device->status }}</td><td>{{ $device->condition ?? '—' }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr><th colspan="6">{{ $devices->count() }} unit</th></tr></tfoot>
        </table></div>
        @if ($handover->notes)<p class="border-t border-line-2 px-5 py-3 sm:px-8"><span class="text-muted">Catatan:</span> {{ $handover->notes }}</p>@endif
        <div class="grid grid-cols-2 gap-8 p-5 text-center sm:px-8">
            @foreach (['Yang menyerahkan' => config('app.name'), 'Yang menerima' => $handover->receiver] as $role => $party)
                <div><p class="text-muted">{{ $role }}</p><p class="font-semibold">{{ $party }}</p><div class="h-20"></div><p class="mx-auto w-48 border-t border-ink pt-1 text-xs text-muted">Nama &amp; jabatan</p></div>
            @endforeach
        </div>
    </article>
</x-layouts.app>
