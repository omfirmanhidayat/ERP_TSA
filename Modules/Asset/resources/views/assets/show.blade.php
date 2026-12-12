@php
    use App\Models\Asset;
    use App\Models\AssetBranch;
    use App\Models\AssetCategory;
    use App\Models\Employee;
    use App\Services\AssetLedger;
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $branchNames = AssetBranch::pluck('name', 'id');
    $people = Employee::withTrashed()->whereIn('id', $history->flatMap(fn ($line) => [$line->employee_before_id, $line->employee_after_id])->filter()->unique())->pluck('full_name', 'id');
    $worn = $asset->acquisition_cost > 0 ? min(100, $asset->accumulated_depreciation / $asset->acquisition_cost * 100) : 0;
    $actions = match ($asset->status) {
        'available' => [['Serahkan ke karyawan', 'assignment', 'assign'], ['Mutasi cabang', 'out', 'transfer'], ['Kirim perbaikan', 'out', 'service']],
        'assigned' => [['Terima kembali', 'assignment', 'return'], ['Laporkan hilang', 'lost', 'unknown']],
        'maintenance' => [['Kembali dari perbaikan', 'in', 'service_return']],
        'in_transit' => [['Terima mutasi', 'in', 'transfer_in']],
        'loaned' => [['Kembali dari peminjaman', 'in', 'loan_return']],
        'lost' => [['Tandai ditemukan', 'adjustment', 'found']],
        default => [],
    };
@endphp
<x-layouts.app :title="$asset->asset_tag">
    <x-page-head :title="$asset->asset_tag.' · '.$asset->item->name" :back="route('asset.assets.index')" backLabel="Daftar aset" :meta="$asset->item->category->name.($asset->item->brand ? ', '.trim($asset->item->brand.' '.$asset->item->model) : '')">
            @foreach (collect($actions)->filter(fn ($action) => \App\Services\AssetAccess::transaction(auth()->user(), $action[1], write: true)) as [$label, $type, $reason])
                <a href="{{ route('asset.transactions.create', ['type' => $type, 'reason' => $reason, 'branch' => $asset->status === 'in_transit' ? $asset->destination_branch_id : $asset->asset_branch_id, 'asset' => $asset->id]) }}" @class(['btn', 'btn-primary' => $loop->first])>{{ $label }}</a>
            @endforeach
    </x-page-head>

    <div class="grid gap-3 lg:grid-cols-[22rem_minmax(0,1fr)]">
        <div class="grid content-start gap-3">
            <section class="panel rise">
                <div class="panel-head"><h2 class="panel-title">Posisi sekarang</h2><x-asset-status :status="$asset->status" class="text-[13px] font-semibold" /></div>
                <dl class="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-2 px-4 py-3 text-[13px]">
                    <dt class="text-muted">Cabang</dt><dd>{{ $asset->branch->name }}</dd>
                    @if (\App\Models\Project::available(auth()->user(), 'asset') && $asset->project)
                        <dt class="text-muted">Project</dt><dd><a class="link" href="{{ route('project.show', $asset->project) }}">{{ $asset->project->label }}</a></dd>
                    @endif
                    @if ($asset->destination)<dt class="text-muted">Tujuan mutasi</dt><dd>{{ $asset->destination->name }}</dd>@endif
                    <dt class="text-muted">Pemakai</dt><dd>@if ($asset->holder){{ $asset->holder->full_name }}<span class="num block text-xs text-muted">{{ $asset->holder->employee_number }}, sejak {{ $asset->assigned_at?->translatedFormat('j M Y') }}</span>@else – @endif</dd>
                    <dt class="text-muted">Kondisi</dt><dd @class(['font-semibold text-amber-ink' => $asset->condition !== 'good'])>{{ Asset::CONDITIONS[$asset->condition] ?? $asset->condition }}</dd>
                    <dt class="text-muted">Nomor seri</dt><dd class="num">{{ $asset->serial_number ?? '–' }}</dd>
                </dl>
            </section>

            <section class="panel rise" style="--i: 1">
                <div class="panel-head"><h2 class="panel-title">Perolehan dan nilai</h2></div>
                <dl class="grid grid-cols-[8rem_minmax(0,1fr)] gap-x-3 gap-y-2 px-4 py-3 text-[13px]">
                    <dt class="text-muted">Tanggal</dt><dd class="num">{{ $asset->acquired_on->translatedFormat('j F Y') }}</dd>
                    <dt class="text-muted">Pemasok</dt><dd>{{ $asset->supplier ?? '–' }}@if ($asset->purchase_reference)<span class="num block text-xs text-muted">{{ $asset->purchase_reference }}</span>@endif</dd>
                    <dt class="text-muted">Garansi</dt><dd class="num">{{ $asset->warranty_until?->translatedFormat('j F Y') ?? '–' }}</dd>
                    <dt class="text-muted">Harga perolehan</dt><dd class="num">{{ $rupiah($asset->acquisition_cost) }}</dd>
                    <dt class="text-muted">Penyusutan</dt><dd>{{ AssetCategory::METHODS[$asset->depreciation_method] ?? $asset->depreciation_method }}@if ($asset->depreciation_method !== 'none')<span class="num block text-xs text-muted">{{ $asset->useful_life_months }} bulan, residu {{ $rupiah($asset->residual_value) }}</span>@endif</dd>
                    <dt class="text-muted">Akumulasi</dt><dd class="num">{{ $rupiah($asset->accumulated_depreciation) }}<span class="block text-xs text-muted">{{ $depreciated }} bulan dicatat{{ $asset->depreciated_until ? ', sampai '.$asset->depreciated_until->translatedFormat('M Y') : '' }}</span></dd>
                    <dt class="text-muted">Nilai buku</dt><dd class="num text-base font-bold">{{ $rupiah($asset->bookValue()) }}</dd>
                </dl>
                <div class="px-4 pb-4">
                    <span class="block h-1.5 overflow-hidden rounded-full bg-fiber-soft" role="img" aria-label="Sudah disusutkan {{ round($worn) }}%"><span class="grow-x block h-full rounded-full bg-fiber" style="width: {{ $worn }}%"></span></span>
                    <span class="num mt-1 block text-xs text-muted">{{ round($worn) }}% sudah disusutkan</span>
                </div>
            </section>
            @if ($asset->notes)<section class="panel rise px-4 py-3 text-[13px]" style="--i: 2"><p class="mb-1 text-xs font-semibold text-muted">Catatan</p>{{ $asset->notes }}</section>@endif
        </div>

        <div class="grid content-start gap-3">
            <section class="panel rise" style="--i: 2">
                <div class="panel-head"><h2 class="panel-title">Riwayat</h2><span class="text-xs text-muted">{{ $history->count() }} transaksi</span></div>
                @if ($history->isEmpty())
                    <p class="px-4 py-6 text-[13px] text-muted">Belum ada transaksi untuk aset ini.</p>
                @else
                    <ol class="divide-y divide-line-2">
                        @foreach ($history as $line)
                            @php
                                $transaction = $line->transaction;
                                $changes = array_filter([
                                    $line->status_before !== $line->status_after ? ($line->status_before ? (Asset::STATUSES[$line->status_before] ?? $line->status_before).' → ' : '').(Asset::STATUSES[$line->status_after] ?? $line->status_after) : null,
                                    $line->branch_before_id !== $line->branch_after_id && $line->branch_after_id ? ($line->branch_before_id ? $branchNames[$line->branch_before_id].' → ' : '').$branchNames[$line->branch_after_id] : null,
                                    $line->employee_after_id && $line->employee_after_id !== $line->employee_before_id ? 'Diserahkan ke '.$people[$line->employee_after_id] : null,
                                    $line->employee_before_id && ! $line->employee_after_id ? 'Dari '.$people[$line->employee_before_id] : null,
                                    $line->condition_before && $line->condition_before !== $line->condition_after ? 'Kondisi '.mb_strtolower(Asset::CONDITIONS[$line->condition_after] ?? '') : null,
                                    $transaction->type === 'adjustment' && $transaction->reason === 'value' ? 'Nilai buku '.$rupiah($line->value_before).' → '.$rupiah($line->value_after) : null,
                                ]);
                            @endphp
                            <li class="flex gap-3 px-4 py-2.5 text-[13px]">
                                <span class="num w-20 shrink-0 text-xs text-muted">{{ $transaction->transacted_on->translatedFormat('j M Y') }}</span>
                                <span class="min-w-0 flex-1">
                                    <b>{{ AssetLedger::TYPES[$transaction->type][2][$transaction->reason] ?? AssetLedger::TYPES[$transaction->type][0] }}</b>
                                    <a class="link num ml-1 text-xs" href="{{ route('asset.transactions.show', $transaction) }}">{{ $transaction->number }}</a>
                                    @if ($changes)<span class="block text-muted">{{ implode('. ', $changes) }}</span>@endif
                                    @if ($transaction->counterparty)<span class="block text-xs text-muted">{{ $transaction->counterparty }}</span>@endif
                                </span>
                                <span class="hidden shrink-0 text-xs text-muted sm:block">{{ $transaction->author?->name }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            @if ($schedule)
                <section class="panel rise" style="--i: 3">
                    <div class="panel-head"><h2 class="panel-title">Jadwal penyusutan per tahun</h2><span class="text-xs text-muted">{{ AssetCategory::METHODS[$asset->depreciation_method] }}</span></div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th>Tahun</th><th class="text-right">Penyusutan</th><th class="text-right">Nilai buku akhir tahun</th></tr></thead>
                            <tbody>
                                @foreach ($schedule as $row)
                                    <tr @class(['bg-fiber-soft/50 font-semibold' => $row['year'] === now()->year])>
                                        <td class="num">{{ $row['year'] }}</td>
                                        <td class="num text-right">{{ $rupiah($row['amount']) }}</td>
                                        <td class="num text-right">{{ $rupiah($row['book']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-layouts.app>
