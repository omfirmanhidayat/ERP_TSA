@php
    $canCustomers = auth()->user()->can('project.customers.manage');
    $month = fn ($value) => \Carbon\CarbonImmutable::parse($value)->translatedFormat('F Y');
    $number = fn ($value) => number_format((int) $value, 0, ',', '.');
@endphp
<div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_20rem]">
    <section class="panel min-w-0">
        <div class="panel-head"><div><h2 class="panel-title">Basis pelanggan aktif</h2><p class="text-xs text-muted">Snapshot bulanan dari ISP. Kontrak flat ditagih dari jumlah ini × tarif per pelanggan{{ $project->flat_rate ? ' (Rp'.number_format($project->flat_rate, 0, ',', '.').')' : '' }}.</p></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Bulan</th><th class="text-right">Pelanggan aktif</th><th class="text-right">Selisih</th><th>Sumber</th>@if ($canCustomers)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
            <tbody>
                @forelse ($snapshots as $snapshot)
                    <tr @class(['bg-fiber-soft/40' => $current && $current->id === $snapshot->id])>
                        <td><a class="link font-semibold" href="{{ route('project.show', [$project, 'tab' => 'customers', 'snapshot' => $snapshot->id]) }}">{{ $month($snapshot->period) }}</a></td>
                        <td class="num text-right">{{ $number($snapshot->active_count) }}</td>
                        <td @class(['num text-right', 'text-ok' => $snapshot->change > 0, 'text-danger' => $snapshot->change < 0])>{{ $snapshot->change === null ? '—' : ($snapshot->change > 0 ? '+' : '').$number($snapshot->change) }}</td>
                        <td class="text-sm">{{ $snapshot->file_name ?? 'Diisi manual' }}@if ($snapshot->notes)<span class="block text-xs text-muted">{{ $snapshot->notes }}</span>@endif</td>
                        @if ($canCustomers)
                            <td><form method="POST" action="{{ route('project.customers.destroy', [$project, $snapshot->id]) }}" data-confirm="Hapus snapshot {{ $month($snapshot->period) }}?" class="flex justify-end">@csrf @method('DELETE')<button class="btn-icon" aria-label="Hapus snapshot"><x-icon name="trash" class="size-4" /></button></form></td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada snapshot pelanggan aktif.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($diff)
            <div class="grid gap-3 border-t border-line-2 p-4 md:grid-cols-2">
                @foreach (['new' => 'Pelanggan baru', 'gone' => 'Berhenti / tidak aktif'] as $key => $label)
                    <div><h3 class="text-[13px] font-bold">{{ $label }} <span class="num text-muted">({{ $diff[$key]->count() }}{{ $diff[$key]->count() >= 200 ? '+' : '' }})</span></h3>
                        <ul class="mt-1 max-h-60 overflow-y-auto text-sm">
                            @forelse ($diff[$key] as $row)<li class="border-b border-line-2 py-1"><span class="num">{{ $row->service_id }}</span> {{ $row->customer }}<span class="text-xs text-muted"> {{ $row->area }}</span></li>@empty<li class="text-muted">Tidak ada.</li>@endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
    @if ($canCustomers)
        <section class="panel self-start">
            <div class="panel-head"><h2 class="panel-title">Simpan snapshot</h2></div>
            <form method="POST" action="{{ route('project.customers.store', $project) }}" enctype="multipart/form-data" class="grid gap-3 p-4">
                @csrf
                <x-field name="period" label="Bulan"><x-input name="period" type="month" :value="today()->format('Y-m')" required /></x-field>
                <x-field name="file" label="File pelanggan aktif dari ISP" optional hint="Kolom ID Layanan wajib; Pelanggan, Area, Paket bila ada. Bulan yang sama ditimpa."><input id="file" name="file" type="file" accept=".xlsx,.xls,.csv" class="input min-w-0 py-1.5 text-sm"></x-field>
                <x-field name="active_count" label="Atau isi jumlahnya" optional><x-input name="active_count" type="number" min="0" /></x-field>
                <x-field name="notes" label="Catatan" optional><x-input name="notes" maxlength="255" /></x-field>
                <button class="btn btn-primary justify-center"><x-icon name="check" class="size-4" />Simpan</button>
            </form>
        </section>
    @endif
</div>
