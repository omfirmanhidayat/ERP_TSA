@php
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $statusBadge = fn (string $status) => match ($status) {
        'approved' => ['pill pill-ok', 'Disetujui'],
        'rejected' => ['pill pill-danger', 'Ditolak'],
        default => ['pill pill-warn', 'Menunggu Approval'],
    };
@endphp
<x-layouts.app title="Scanner Barcode Gudang">
    <x-page-head title="Scanner Barcode Gudang" meta="Scan SN / barcode unik barang dari gudang cabang atau mobile scanner untuk dilaporkan dan disetujui gudang tujuan.">
        @if ($canUse)
            <button type="button" class="btn btn-primary" data-open="inv-scan-report"><x-icon name="camera" class="size-4" />Buat laporan scan</button>
        @endif
    </x-page-head>

    <section class="panel mb-3">
        <div class="panel-head">
            <h2 class="panel-title">Laporan Hasil Scan Gudang</h2>
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <select name="status" class="input input-sm w-auto" onchange="this.form.submit()">
                    <option value="">Semua status</option>
                    <option value="pending" @selected($statusFilter === 'pending')>Menunggu Approval ({{ $pendingCount }})</option>
                    <option value="approved" @selected($statusFilter === 'approved')>Disetujui</option>
                    <option value="rejected" @selected($statusFilter === 'rejected')>Ditolak</option>
                </select>
                <span class="num text-[13px] text-muted">{{ $reports->total() }} laporan</span>
            </form>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Dokumen</th>
                        <th>Gudang &amp; Pelapor</th>
                        <th>Barang &amp; SN Unik</th>
                        <th class="text-right">Qty</th>
                        <th class="text-right">Total Nilai</th>
                        <th>Status</th>
                        <th><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reports as $rep)
                        @php [$badgeClass, $badgeLabel] = $statusBadge($rep->status); @endphp
                        <tr>
                            <td class="whitespace-nowrap">
                                <b class="num font-mono text-xs">{{ $rep->document_number }}</b>
                                <span class="num block text-xs text-muted">{{ $rep->scan_date->format('d/m/Y') }}</span>
                            </td>
                            <td class="min-w-44">
                                <b>{{ $rep->warehouse?->name }}</b>
                                @if ($rep->targetWarehouse)
                                    <span class="block text-xs text-muted">Lapor ke: {{ $rep->targetWarehouse->name }}</span>
                                @endif
                                <span class="block text-xs text-muted">Scanner: {{ $rep->scanner?->name }}</span>
                            </td>
                            <td class="min-w-56 text-xs">
                                @foreach ($rep->items->take(5) as $line)
                                    <div class="flex flex-wrap items-center gap-1.5 py-0.5">
                                        <span class="font-medium">{{ $line->item?->name }}</span>
                                        <span class="pill font-mono">{{ $line->serial_number }}</span>
                                        <span class="num text-muted">({{ $rupiah($line->unit_value) }})</span>
                                    </div>
                                @endforeach
                                @if ($rep->items->count() > 5)
                                    <span class="text-muted">+{{ $rep->items->count() - 5 }} SN lainnya</span>
                                @endif
                            </td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ (int) $rep->total_quantity }} SN</td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ $rupiah($rep->total_value) }}</td>
                            <td class="whitespace-nowrap">
                                <span class="{{ $badgeClass }}">{{ $badgeLabel }}</span>
                                @if ($rep->approver)
                                    <span class="block text-xs text-muted">{{ $rep->approver->name }}</span>
                                @endif
                                @if ($rep->rejection_reason)
                                    <span class="block text-xs text-danger">{{ $rep->rejection_reason }}</span>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($canApprove && $rep->status === 'pending')
                                    <div class="flex justify-end gap-1.5">
                                        <form method="POST" action="{{ route('inventory.scanner.approve', $rep) }}"
                                              data-confirm="Setujui laporan {{ $rep->document_number }} dan posting +{{ (int) $rep->total_quantity }} SN ke stok {{ $rep->warehouse?->name }}?"
                                              data-confirm-title="Setujui Laporan Scan"
                                              data-confirm-button="Setujui & Posting"
                                              data-confirm-tone="ok">
                                            @csrf
                                            <button class="btn btn-primary btn-sm">Setujui</button>
                                        </form>
                                        <button type="button" class="btn btn-sm" data-open="scan-reject-{{ $rep->id }}">Tolak</button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-12! text-center text-muted">Belum ada laporan scan barcode gudang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($reports->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $reports->links() }}</div>@endif
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Registri Serial Number (Unik)</h2>
            <span class="num text-[13px] text-muted">{{ $serials->count() }} SN terbaru</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Serial Number / Barcode</th>
                        <th>Barang</th>
                        <th>Gudang</th>
                        <th class="text-right">Nilai Unit</th>
                        <th>Status</th>
                        <th>Waktu Scan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($serials as $sn)
                        <tr>
                            <td class="font-mono font-semibold whitespace-nowrap">{{ $sn->serial_number }}</td>
                            <td><b>{{ $sn->item?->name }}</b><span class="num block text-xs text-muted">{{ $sn->item?->code }}</span></td>
                            <td class="text-xs whitespace-nowrap">{{ $sn->warehouse?->name ?? '–' }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($sn->unit_value) }}</td>
                            <td>
                                @if ($sn->status === 'in_stock')
                                    <span class="pill pill-ok">Tersedia di Gudang</span>
                                @elseif ($sn->status === 'issued')
                                    <span class="pill">Sudah Keluar</span>
                                @else
                                    <span class="pill pill-warn">Menunggu Approval</span>
                                @endif
                            </td>
                            <td class="num text-xs text-muted whitespace-nowrap">{{ $sn->scanned_at?->format('d/m/Y H:i') }} · {{ $sn->scannedBy?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10! text-center text-muted">Belum ada serial number terdaftar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($canUse)
        @php
            $oldScanRows = old('lines');
            if (! is_array($oldScanRows) || $oldScanRows === []) {
                $oldScanRows = [[
                    'item_id' => $items->first()?->id ?? '',
                    'serial_number' => '',
                    'unit_value' => $items->first()?->standard_price ?? '',
                ]];
            }
        @endphp
        <dialog id="inv-scan-report" class="box max-w-4xl" aria-label="Buat Laporan Scan Barcode" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.scanner.store') }}" class="p-5" data-inv-batch="scanner" data-max-rows="50" data-serial-check-url="{{ route('inventory.scanner.check') }}">
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold">Laporan Scan Barcode / SN ke Gudang Tujuan</h2>
                        <p class="mt-0.5 text-xs text-muted">Setiap barcode / SN bersifat unik dan tidak dapat discan dua kali. Tekan Enter setelah scan untuk langsung menambah baris baru.</p>
                    </div>
                    <span class="pill num" data-row-counter>{{ count($oldScanRows) }} / 50 baris</span>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <x-field name="scan_date" label="Tanggal scan"><input id="scan_date" name="scan_date" type="date" class="input" value="{{ old('scan_date', today()->toDateString()) }}" required></x-field>
                    <x-field name="warehouse_id" label="Gudang lokasi barang (asal scan)">
                        <select id="warehouse_id" name="warehouse_id" class="input" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected(old('warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="target_warehouse_id" label="Lapor / Minta Approval ke Gudang" optional>
                        <select id="target_warehouse_id" name="target_warehouse_id" class="input">
                            <option value="">— Gudang Pusat / Approver —</option>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected(old('target_warehouse_id') == $wh->id)>{{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                </div>

                <div class="notice notice-err mt-3 hidden text-xs" data-scan-alert role="status"></div>

                <div class="table-wrap mt-3 max-h-72 overflow-y-auto rounded-lg border border-line-2">
                    <table class="table text-xs" data-no-sort>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Barang</th>
                                <th>Serial Number / Barcode Unik</th>
                                <th class="w-36">Nilai Barang (Rp)</th>
                                <th><span class="sr-only">Hapus</span></th>
                            </tr>
                        </thead>
                        <tbody data-batch-rows>
                            @foreach ($oldScanRows as $idx => $row)
                                <tr data-batch-row>
                                    <td class="num text-muted" data-row-num>{{ $idx + 1 }}</td>
                                    <td class="min-w-48">
                                        <select name="lines[{{ $idx }}][item_id]" class="input input-sm" data-batch-item required>
                                            @foreach ($items as $item)
                                                <option value="{{ $item->id }}" data-scanner="1" data-barcode="{{ $item->barcode }}" data-price="{{ (float) $item->standard_price }}" @selected(($row['item_id'] ?? '') == $item->id)>{{ $item->code }} — {{ $item->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="min-w-44">
                                        <input type="text" name="lines[{{ $idx }}][serial_number]" class="input input-sm font-mono uppercase" data-scan-input value="{{ $row['serial_number'] ?? '' }}" placeholder="Scan SN / Barcode lalu Enter" required>
                                    </td>
                                    <td>
                                        <input type="number" name="lines[{{ $idx }}][unit_value]" step="0.01" min="0" class="input input-sm num" data-batch-cost value="{{ $row['unit_value'] ?? '' }}" placeholder="Nilai unit">
                                    </td>
                                    <td class="text-right">
                                        <button type="button" class="btn btn-sm" data-remove-row title="Hapus baris">&times;</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <template data-row-template>
                    <tr data-batch-row>
                        <td class="num text-muted" data-row-num>1</td>
                        <td class="min-w-48">
                            <select name="lines[__INDEX__][item_id]" class="input input-sm" data-batch-item required>
                                @foreach ($items as $item)
                                    <option value="{{ $item->id }}" data-scanner="1" data-barcode="{{ $item->barcode }}" data-price="{{ (float) $item->standard_price }}">{{ $item->code }} — {{ $item->name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="min-w-44">
                            <input type="text" name="lines[__INDEX__][serial_number]" class="input input-sm font-mono uppercase" data-scan-input placeholder="Scan SN / Barcode lalu Enter" required>
                        </td>
                        <td>
                            <input type="number" name="lines[__INDEX__][unit_value]" step="0.01" min="0" class="input input-sm num" data-batch-cost placeholder="Nilai unit">
                        </td>
                        <td class="text-right">
                            <button type="button" class="btn btn-sm" data-remove-row title="Hapus baris">&times;</button>
                        </td>
                    </tr>
                </template>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <button type="button" class="btn" data-add-row><x-icon name="plus" class="size-4" />Tambah baris SN (maks 50)</button>
                    <div class="flex-1 min-w-52">
                        <input name="notes" class="input input-sm" value="{{ old('notes') }}" placeholder="Catatan pengiriman / kondisi barang di gudang (opsional)">
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Kirim laporan ke gudang</button></div>
            </form>
        </dialog>
    @endif

    @if ($canApprove)
        @foreach ($reports->where('status', 'pending') as $rep)
            <dialog id="scan-reject-{{ $rep->id }}" class="box max-w-md" aria-label="Tolak laporan scan">
                <form method="POST" action="{{ route('inventory.scanner.reject', $rep) }}" class="p-5">
                    @csrf
                    <h2 class="text-base font-bold">Tolak {{ $rep->document_number }}</h2>
                    <p class="mt-1 text-xs text-muted">Laporan dari {{ $rep->warehouse?->name }} ({{ (int) $rep->total_quantity }} SN). SN yang belum disetujui akan dilepas kembali.</p>
                    <div class="mt-3">
                        <x-field name="rejection_reason" label="Alasan penolakan">
                            <input name="rejection_reason" class="input" required placeholder="Misal: Jumlah fisik atau SN belum sesuai">
                        </x-field>
                    </div>
                    <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-danger">Tolak laporan</button></div>
                </form>
            </dialog>
        @endforeach
    @endif
</x-layouts.app>
