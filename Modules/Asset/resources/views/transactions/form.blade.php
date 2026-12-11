@php
    use App\Models\Asset;
    use App\Services\AssetLedger;
    $ledger = app(AssetLedger::class);
    $title = AssetLedger::TYPES[$type][0];
    $key = "{$type}.{$reason}";
    $new = $type === 'in' && in_array($reason, AssetLedger::NEW_UNITS, true);
    $reloads = $ledger->filtersByBranch($type, $reason);
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $branchOptions = $branches->mapWithKeys(fn ($branch) => [$branch->id => $branch->name.($branch->is_warehouse ? ' (gudang)' : '')])->all();
    $employeeOptions = $employees->mapWithKeys(fn ($employee) => [$employee->id => $employee->full_name.' ('.$employee->employee_number.')'])->all();
    $branchLabel = match (true) {
        $new, $key === 'in.transfer_in' => 'Diterima di cabang',
        $key === 'assignment.assign' => 'Diambil dari',
        $key === 'assignment.return' => 'Dikembalikan ke',
        $key === 'adjustment.found' => 'Ditemukan di',
        $type === 'out' => 'Dari cabang',
        default => null,
    };
    $needsCondition = $new || in_array($key, ['in.transfer_in', 'in.service_return', 'in.loan_return', 'assignment.assign', 'assignment.return', 'adjustment.condition', 'adjustment.found'], true);
    $conditionLabel = $key === 'adjustment.condition' ? 'Kondisi baru' : ($key === 'assignment.assign' ? 'Kondisi saat diserahkan' : 'Kondisi saat diterima');
    $counterpartyLabel = match ($key) {
        'in.purchase' => 'Pemasok', 'in.grant' => 'Pemberi', 'out.service' => 'Bengkel atau vendor perbaikan', 'out.loan' => 'Peminjam', 'out.sale' => 'Pembeli',
        'in.service_return' => 'Bengkel atau vendor', 'in.loan_return' => 'Dikembalikan oleh', default => null,
    };
    $picked = collect(old('asset_ids', request('asset') ? [request('asset')] : []))->map(fn ($id) => (int) $id)->all();
    $showHolder = in_array($key, ['assignment.return'], true) || $type === 'lost';
    $returning = $key === 'assignment.return';
    $holderOptions = $returnHolders->mapWithKeys(fn ($employee) => [$employee->id => $employee->full_name.' ('.$employee->employee_number.')'])->all() + ['unassigned' => 'Tanpa pemakai tercatat'];
@endphp
<x-layouts.app :title="'Catat '.mb_strtolower($title)">
    <x-page-head :title="'Catat '.mb_strtolower($title)" :back="route('asset.transactions.index', $type)" :backLabel="$title" />

    <nav class="tabs panel mb-3 rounded-lg" aria-label="Alasan">
        @foreach ($reasons as $option => $label)
            <a href="{{ route('asset.transactions.create', ['type' => $type, 'reason' => $option, 'branch' => $branchId]) }}" class="tab" @if ($option === $reason) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($assetRequest)
        <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-fiber/25 bg-fiber-soft px-4 py-2.5 text-[13px]">
            <x-icon name="inbox" class="size-4 text-fiber" />
            <p>Menyerahkan permintaan <b class="num">{{ $assetRequest->request_number }}</b> dari <b>{{ $requestEmployee?->full_name }}</b>: {{ $requestItem?->name }}, {{ $assetRequest->quantity }} unit.</p>
        </div>
    @endif

    @if ($returning)
        <div class="panel mb-3 flex flex-wrap items-end gap-3 p-4">
            <div class="w-full sm:w-72">
                <x-field name="holder_filter" label="Tampilkan aset milik pemakai">
                    <x-select name="holder_filter" :options="$holderOptions" :value="$holderFilter" empty="Semua pemakai" data-reload="holder" />
                </x-field>
            </div>
            <p class="pb-2 text-sm text-muted">Satu berita acara pengembalian memuat aset dari satu pemakai.</p>
        </div>
    @endif

    <form method="POST" action="{{ route('asset.transactions.store', $type) }}" class="grid gap-3 lg:grid-cols-[22rem_minmax(0,1fr)]" data-asset-form>
        @csrf
        <input type="hidden" name="reason" value="{{ $reason }}">
        @if ($assetRequest)
            <input type="hidden" name="asset_request_id" value="{{ $assetRequest->id }}">
            <input type="hidden" name="employee_id" value="{{ $assetRequest->employee_id }}">
        @elseif ($returning && is_int($holderFilter))
            <input type="hidden" name="employee_id" value="{{ $holderFilter }}">
        @endif

        <section class="panel content-start self-start">
            <div class="panel-head"><h2 class="panel-title">Dokumen</h2></div>
            <div class="grid gap-4 p-4">
                <x-field name="transacted_on" label="Tanggal"><x-input name="transacted_on" type="date" :value="today()->toDateString()" max="{{ today()->toDateString() }}" required /></x-field>
                <x-project-field flow="asset_transaction" :value="request()->integer('project_id') ?: null" hint="Penerimaan dan serah terima juga menautkan unit aset ke project." />

                @if ($branchLabel)
                    <x-field name="asset_branch_id" :label="$branchLabel" :hint="$reloads ? 'Daftar aset menyesuaikan cabang yang dipilih.' : null">
                        <x-select name="asset_branch_id" :options="$branchOptions" :value="$branchId" required :data-reload="$reloads ? 'branch' : null" />
                    </x-field>
                @endif
                @if (in_array($key, ['out.transfer', 'adjustment.location'], true))
                    <x-field name="destination_branch_id" :label="$key === 'out.transfer' ? 'Cabang tujuan' : 'Lokasi yang benar'"><x-select name="destination_branch_id" :options="$branchOptions" empty="Pilih cabang" required /></x-field>
                @endif

                @if ($key === 'assignment.assign' && ! $assetRequest)
                    <x-field name="employee_id" label="Diserahkan kepada"><x-select name="employee_id" :options="$employeeOptions" empty="Pilih karyawan" required /></x-field>
                @elseif ($type === 'lost')
                    <x-field name="employee_id" label="Pemakai yang bertanggung jawab" optional><x-select name="employee_id" :options="$employeeOptions" empty="Tidak ada" /></x-field>
                @endif

                @if ($new)
                    <x-field name="asset_item_id" label="Item">
                        <select id="asset_item_id" name="asset_item_id" required class="input" data-item-cost @error('asset_item_id') aria-invalid="true" @enderror>
                            <option value="">Pilih item</option>
                            @foreach ($items->groupBy(fn ($item) => $item->category->name) as $category => $group)
                                <optgroup label="{{ $category }}">
                                    @foreach ($group as $option)<option value="{{ $option->id }}" data-cost="{{ (int) $option->default_cost }}" @selected((string) old('asset_item_id') === (string) $option->id)>{{ $option->name }}{{ $option->brand ? ' · '.trim($option->brand.' '.$option->model) : '' }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </x-field>
                    <div class="grid grid-cols-2 gap-4">
                        <x-field name="quantity" label="Jumlah unit"><x-input name="quantity" type="number" min="1" max="100" value="1" required /></x-field>
                        <x-field name="unit_cost" label="Harga per unit"><x-money name="unit_cost" required /></x-field>
                    </div>
                    <x-field name="warranty_until" label="Garansi sampai" optional><x-input name="warranty_until" type="date" /></x-field>
                    <x-field name="serial_numbers" label="Nomor seri" optional hint="Satu nomor per baris, sesuai urutan unit."><textarea id="serial_numbers" name="serial_numbers" rows="3" maxlength="5000" class="input num">{{ old('serial_numbers') }}</textarea></x-field>
                @endif

                @if ($needsCondition)
                    <x-field name="condition" :label="$conditionLabel"><x-select name="condition" :options="Asset::CONDITIONS" value="good" required /></x-field>
                @endif
                @if ($counterpartyLabel)
                    <x-field name="counterparty" :label="$counterpartyLabel" :optional="! in_array($key, ['out.service', 'out.loan', 'out.sale'], true)"><x-input name="counterparty" maxlength="255" /></x-field>
                @endif
                @if ($key === 'out.sale')
                    <x-field name="total_value" label="Harga jual seluruhnya"><x-money name="total_value" required /></x-field>
                @elseif ($type === 'lost')
                    <x-field name="total_value" label="Ganti rugi yang dibebankan" optional hint="Kosongkan bila tidak ada ganti rugi."><x-money name="total_value" /></x-field>
                @endif
                <x-field name="reference" :label="$new ? 'Nomor faktur atau PO' : 'Nomor referensi'" optional><x-input name="reference" maxlength="80" /></x-field>
                <x-field name="notes" :label="$type === 'lost' ? 'Kronologi kejadian' : ($key === 'out.disposal' ? 'Alasan penghapusan' : 'Catatan')" :optional="! ($type === 'lost' || $key === 'out.disposal')">
                    <textarea id="notes" name="notes" rows="3" maxlength="2000" class="input" @if ($type === 'lost' || $key === 'out.disposal') required @endif>{{ old('notes') }}</textarea>
                </x-field>
                <button class="btn btn-primary w-full justify-center" @disabled(! $new && $assets->isEmpty())>{{ $returning ? 'Simpan pengembalian' : 'Simpan '.mb_strtolower($title) }}</button>
            </div>
        </section>

        @if ($new)
            <section class="panel self-start px-4 py-6 text-[13px] text-muted">
                <p class="font-semibold text-ink">Unit baru diberi nomor aset otomatis</p>
                <p class="mt-1">Nomor mengikuti kode kategori dan tahun perolehan, misalnya <span class="num font-semibold">LPT-260001</span>. Metode penyusutan, umur manfaat dan nilai sisa diambil dari kategori item. Setelah disimpan, setiap unit muncul di daftar aset dengan status tersedia.</p>
            </section>
        @else
            <section class="panel self-start">
                <div class="panel-head">
                    <h2 class="panel-title">Pilih aset <span class="num ml-1 text-xs font-medium text-muted" data-picked>{{ count($picked) }} dipilih</span></h2>
                    <label class="relative w-full sm:w-64"><span class="sr-only">Cari aset</span><x-icon name="search" class="absolute top-2 left-3 size-4 text-muted" /><input type="search" data-asset-search placeholder="Nomor, barang, pemakai" class="input input-sm pl-9"></label>
                </div>
                @if ($key === 'assignment.assign' && ($itemGroups ?? collect())->isNotEmpty())
                    <div class="border-b border-line-2 bg-mist/40 px-4 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs font-semibold uppercase tracking-wide text-muted">Pilih cepat per jenis aset &amp; jumlah</p>
                            <div class="flex flex-wrap gap-1.5" data-qty-summary></div>
                        </div>
                        @error('item_quantities')<p class="error pt-1">{{ $message }}</p>@enderror
                        <div class="mt-2.5 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($itemGroups as $grp)
                                @php $grpItem = $grp['item']; $grpCount = $grp['count']; @endphp
                                <div class="flex items-center justify-between gap-2 rounded-lg border border-line-2 bg-surface px-3 py-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-[13px] font-semibold">{{ $grpItem->name }}</p>
                                        <p class="num text-[11px] text-muted">Tersedia {{ $grpCount }} unit</p>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1">
                                        <button type="button" class="btn btn-sm px-2" data-qty-step="-1" data-qty-target="{{ $grpItem->id }}" aria-label="Kurangi {{ $grpItem->name }}">&minus;</button>
                                        <input type="number" name="item_quantities[{{ $grpItem->id }}]" data-item-qty="{{ $grpItem->id }}" min="0" max="{{ $grpCount }}" value="{{ old('item_quantities.'.$grpItem->id, 0) }}" class="input input-sm num w-14 text-center" aria-label="Jumlah {{ $grpItem->name }}">
                                        <button type="button" class="btn btn-sm px-2" data-qty-step="1" data-qty-target="{{ $grpItem->id }}" aria-label="Tambah {{ $grpItem->name }}">+</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
                @error('asset_ids')<p class="error px-4 pt-2">{{ $message }}</p>@enderror
                <div class="table-wrap max-h-[34rem] overflow-y-auto">
                    <table class="table">
                        <thead class="sticky top-0 z-10 bg-surface"><tr>
                            <th class="w-8"><input type="checkbox" class="check" data-check-all aria-label="Pilih semua yang tampil"></th>
                            <th>Aset</th><th>{{ $showHolder ? 'Pemakai' : 'Cabang' }}</th><th>Kondisi</th>
                            <th class="text-right">{{ $key === 'adjustment.value' ? 'Nilai buku baru' : 'Nilai buku' }}</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($assets as $asset)
                                <tr data-asset-row data-item-id="{{ $asset->asset_item_id }}" data-item-name="{{ $asset->item->name }}" data-text="{{ mb_strtolower($asset->asset_tag.' '.$asset->serial_number.' '.$asset->item->name.' '.$asset->holder?->full_name.' '.$asset->holder?->employee_number.' '.$asset->branch->name) }}" class="cursor-pointer hover:bg-mist">
                                    <td><input type="checkbox" class="check" name="asset_ids[]" value="{{ $asset->id }}" @checked(in_array($asset->id, $picked, true)) aria-label="Pilih {{ $asset->asset_tag }}"></td>
                                    <td class="min-w-52"><b class="num">{{ $asset->asset_tag }}</b> {{ $asset->item->name }}<span class="block text-xs text-muted">{{ $asset->item->category->name }}{{ $asset->serial_number ? ', SN '.$asset->serial_number : '' }}</span></td>
                                    <td class="min-w-36">
                                        @if ($showHolder){{ $asset->holder?->full_name ?? '–' }}<span class="block text-xs text-muted">{{ $asset->statusLabel() }}, {{ $asset->branch->name }}</span>
                                        @else{{ $asset->branch->name }}@if ($asset->destination)<span class="block text-xs text-muted">menuju {{ $asset->destination->name }}</span>@elseif ($asset->status !== 'available')<span class="block text-xs text-muted">{{ $asset->statusLabel() }}</span>@endif
                                        @endif
                                    </td>
                                    <td @class(['whitespace-nowrap', 'text-amber-ink' => $asset->condition !== 'good'])>{{ Asset::CONDITIONS[$asset->condition] ?? $asset->condition }}</td>
                                    <td class="num text-right whitespace-nowrap">
                                        @if ($key === 'adjustment.value')
                                            <div class="ml-auto w-40"><x-money :name="'values['.$asset->id.']'" :value="old('values.'.$asset->id, round($asset->bookValue()))" class="input-sm text-right" aria-label="Nilai buku baru {{ $asset->asset_tag }}" /></div>
                                            <span class="block text-xs text-muted">sekarang {{ $rupiah($asset->bookValue()) }}</span>
                                        @else
                                            {{ $rupiah($asset->bookValue()) }}
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-12! text-center text-muted">
                                    @if ($key === 'in.transfer_in') Tidak ada aset yang sedang dikirim ke cabang ini.
                                    @elseif ($assetRequest) Tidak ada unit yang sesuai dengan permintaan di cabang ini.
                                    @elseif ($holderFilter) Tidak ada aset yang tercatat pada filter pemakai ini.
                                    @elseif ($reloads) Tidak ada aset yang bisa dipilih di cabang ini.
                                    @else Tidak ada aset dengan status yang sesuai. @endif
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </form>
</x-layouts.app>
