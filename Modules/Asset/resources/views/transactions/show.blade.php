@php
    use App\Models\Asset;
    use App\Models\AssetBranch;
    use App\Services\AssetLedger;
    [$typeLabel, , $reasons] = AssetLedger::TYPES[$transaction->type];
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $key = $transaction->type.'.'.$transaction->reason;
    $branchNames = AssetBranch::pluck('name', 'id');
    $heading = match (true) {
        $key === 'assignment.assign' => 'Berita acara serah terima aset',
        $key === 'assignment.return' => 'Berita acara pengembalian aset',
        $transaction->type === 'lost' => 'Berita acara kehilangan aset',
        $key === 'out.disposal' => 'Berita acara penghapusan aset',
        default => $typeLabel.': '.mb_strtolower($reasons[$transaction->reason] ?? ''),
    };
    $previousHolders = $key === 'assignment.return' ? $transaction->lines->pluck('employeeBefore')->filter()->unique('id') : collect();
    $employee = $transaction->employee ?? ($previousHolders->count() === 1 ? $previousHolders->first() : null);
    $parties = array_filter([
        'Tanggal' => $transaction->transacted_on->translatedFormat('l, j F Y'),
        'Alasan' => $reasons[$transaction->reason] ?? null,
        (match ($key) { 'assignment.assign' => 'Diambil dari', 'assignment.return' => 'Dikembalikan ke', default => 'Cabang' }) => $transaction->branch?->name,
        'Cabang tujuan' => $transaction->destination?->name,
        'Karyawan' => $employee ? $employee->full_name.' ('.$employee->employee_number.')' : $previousHolders->map(fn ($holder) => $holder->full_name.' ('.$holder->employee_number.')')->join(', '),
        'Jabatan' => $employee ? trim(($employee->job_title ?? '').($employee->unit ? ', '.$employee->unit->name : ''), ', ') : null,
        'Pihak lain' => $transaction->counterparty,
        'Referensi' => $transaction->reference,
        'Project' => \App\Models\Project::available(auth()->user(), 'asset') ? $transaction->project?->label : null,
        'Dicatat oleh' => $transaction->author?->name,
    ]);
    $showValueChange = $key === 'adjustment.value';
    $signatures = match ($transaction->type) {
        'assignment' => $transaction->reason === 'assign'
            ? [['Diserahkan oleh', $transaction->author?->name], ['Diterima oleh', $transaction->employee?->full_name], ['Mengetahui', 'Atasan karyawan']]
            : [['Dikembalikan oleh', $employee?->full_name ?? 'Karyawan'], ['Diterima oleh', $transaction->author?->name], ['Mengetahui', 'Kepala gudang']],
        'lost' => [['Pelapor', $transaction->employee?->full_name ?? 'Pemakai'], ['Diperiksa oleh', $transaction->author?->name], ['Disetujui', 'Finance']],
        'out' => [['Dikeluarkan oleh', $transaction->author?->name], ['Diterima oleh', $transaction->counterparty ?? $transaction->destination?->name ?? ''], ['Mengetahui', 'Kepala gudang']],
        default => [['Dibuat oleh', $transaction->author?->name], ['Diperiksa oleh', ''], ['Mengetahui', 'Finance']],
    };
@endphp
<x-layouts.app :title="$transaction->number">
    <div class="no-print mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3">
        <a href="{{ $transaction->type === 'depreciation' ? route('asset.depreciation') : route('asset.transactions.index', ['type' => $transaction->type, 'month' => $transaction->transacted_on->format('Y-m')]) }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink"><x-icon name="left" class="size-4" />{{ $typeLabel }}</a>
        <button type="button" class="btn btn-primary" onclick="print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    <article class="panel print-sheet mx-auto max-w-3xl text-[13px]">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-navy p-5 sm:px-8">
            <div class="flex items-center gap-4"><x-brand-logo :height="40" /><div><p class="font-bold">{{ $brand->company() }}</p>@if ($brand->contactLine())<p class="text-xs text-muted">{{ $brand->contactLine() }}</p>@endif<h1 class="text-muted">{{ $heading }}</h1></div></div>
            <div class="text-right"><p class="num font-bold">{{ $transaction->number }}</p><p class="text-muted">{{ $transaction->created_at->translatedFormat('j M Y, H:i') }}</p></div>
        </div>

        <dl class="grid gap-x-8 gap-y-2 border-b border-line-2 p-5 sm:grid-cols-2 sm:px-8">
            @foreach ($parties as $label => $value)
                <div class="flex gap-3"><dt class="w-24 shrink-0 text-muted">{{ $label }}</dt><dd class="min-w-0 font-medium">{{ $value }}</dd></div>
            @endforeach
        </dl>

        @if ($transaction->type === 'assignment')
            @php $itemTotals = $transaction->lines->groupBy(fn ($line) => $line->asset->item->name)->map->count(); @endphp
            @if ($itemTotals->isNotEmpty())
                <div class="flex flex-wrap items-center gap-1.5 border-b border-line-2 bg-mist/40 px-5 py-2.5 sm:px-8">
                    <span class="mr-1 text-xs font-semibold text-muted">Ringkasan per jenis aset:</span>
                    @foreach ($itemTotals as $itemName => $itemQty)
                        <span class="pill pill-info text-xs">{{ $itemName }}: <b class="num ml-0.5">{{ $itemQty }}</b> unit</span>
                    @endforeach
                </div>
            @endif
        @endif

        <div class="table-wrap">
            <table class="table">
                <thead><tr><th class="w-8">No</th><th>Aset</th><th>Nomor seri</th><th>{{ $transaction->type === 'depreciation' ? 'Cabang' : 'Perubahan' }}</th><th class="text-right">{{ $showValueChange ? 'Nilai buku' : ($transaction->type === 'depreciation' ? 'Penyusutan' : 'Nilai buku') }}</th></tr></thead>
                <tbody>
                    @foreach ($transaction->lines as $line)
                        @php
                            $change = array_filter([
                                $line->status_before && $line->status_before !== $line->status_after ? (Asset::STATUSES[$line->status_before] ?? '').' → '.(Asset::STATUSES[$line->status_after] ?? '') : (! $line->status_before ? Asset::STATUSES[$line->status_after] ?? null : null),
                                $line->branch_before_id && $line->branch_before_id !== $line->branch_after_id ? $branchNames[$line->branch_before_id].' → '.$branchNames[$line->branch_after_id] : null,
                                ($transaction->type === 'assignment' || $line->condition_before !== $line->condition_after) && $line->condition_after ? 'Kondisi '.mb_strtolower(Asset::CONDITIONS[$line->condition_after] ?? '') : null,
                            ]);
                        @endphp
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td class="min-w-48"><a class="num font-semibold hover:underline" href="{{ route('asset.assets.show', $line->asset) }}">{{ $line->asset->asset_tag }}</a> {{ $line->asset->item->name }}</td>
                            <td class="num">{{ $line->asset->serial_number ?? '–' }}</td>
                            <td class="min-w-40 text-muted">{{ $transaction->type === 'depreciation' ? ($branchNames[$line->branch_after_id] ?? '') : (implode('. ', $change) ?: '–') }}</td>
                            <td class="num text-right whitespace-nowrap">
                                @if ($showValueChange){{ $rupiah($line->value_before) }} → <b>{{ $rupiah($line->value_after) }}</b>
                                @elseif ($transaction->type === 'depreciation'){{ $rupiah($line->amount) }}
                                @else{{ $rupiah($line->value_after ?? $line->value_before) }}@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td colspan="4" class="border-t border-line px-3 py-2 pl-4">{{ $transaction->lines->count() }} unit</td>
                        <td class="num border-t border-line px-3 py-2 text-right">
                            @if ($transaction->type === 'depreciation' || $showValueChange){{ $rupiah($transaction->lines->sum('amount')) }}
                            @else{{ $rupiah($transaction->lines->sum(fn ($line) => $line->value_after ?? $line->value_before)) }}@endif
                        </td>
                    </tr>
                    @if ((float) $transaction->total_value > 0 && in_array($transaction->type, ['out', 'lost'], true))
                        <tr><td colspan="4" class="px-3 py-1 pl-4 text-muted">{{ $transaction->type === 'lost' ? 'Ganti rugi dibebankan' : 'Nilai penjualan' }}</td><td class="num px-3 py-1 text-right font-semibold">{{ $rupiah($transaction->total_value) }}</td></tr>
                    @endif
                </tfoot>
            </table>
        </div>

        @if ($transaction->notes)
            <p class="border-t border-line-2 px-5 py-3 sm:px-8"><span class="text-muted">{{ $transaction->type === 'lost' ? 'Kronologi' : 'Catatan' }}:</span> {{ $transaction->notes }}</p>
        @endif
        @if ($key === 'assignment.assign')
            <p class="border-t border-line-2 px-5 py-3 text-xs leading-relaxed text-muted sm:px-8">Penerima bertanggung jawab menjaga aset di atas, memakainya hanya untuk keperluan kerja, dan mengembalikannya dalam kondisi baik saat diminta atau saat hubungan kerja berakhir. Kehilangan atau kerusakan karena kelalaian dapat dibebankan kepada penerima sesuai peraturan perusahaan.</p>
        @endif

        @if ($transaction->type !== 'depreciation')
            <div class="flex flex-wrap justify-around gap-6 border-t border-line-2 px-5 pt-5 pb-8 text-center sm:px-8 [&>div]:w-40">
                @foreach ($signatures as [$role, $name])
                    <div><p class="text-muted">{{ $role }}</p><div class="h-16"></div><p class="border-t border-ink pt-1 font-semibold">{{ $name ?: ' ' }}</p></div>
                @endforeach
            </div>
        @endif
    </article>
</x-layouts.app>
