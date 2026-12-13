@php
    use App\Services\ProjectClosing;
    use App\Services\ProjectOrders;

    $canRecon = auth()->user()->can('project.recon.manage');
    $showAmounts = auth()->user()->can('project.amounts.view');
    $rupiah = fn ($value) => $showAmounts ? 'Rp'.number_format((int) $value, 0, ',', '.') : 'Rp •••';
    $date = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y') : '—';
    $flat = $model === 'flat_active';
    $resultTone = ['valid' => 'bg-ok-soft text-ok', 'reject' => 'bg-danger/10 text-danger', 'pending' => 'bg-amber-soft text-amber-ink', 'missing_isp' => 'bg-amber-soft text-amber-ink', 'missing_ours' => 'bg-danger/10 text-danger'];
@endphp
@foreach (['recon', 'period_end', 'file'] as $key)
    @error($key)<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror
@endforeach
<div class="grid gap-3 lg:grid-cols-[18rem_minmax(0,1fr)]">
    <section class="panel self-start">
        <div class="panel-head">
            <div><h2 class="panel-title">Rekonsiliasi</h2><p class="text-xs text-muted">Per periode cut-off, dicocokkan dengan data ISP.</p></div>
            @if ($canRecon)<button type="button" class="btn btn-primary" data-open="recon-dialog"><x-icon name="plus" class="size-4" />Buat</button>@endif
        </div>
        <ul class="divide-y divide-line-2">
            @forelse ($recons as $recon)
                <li>
                    <a href="{{ route('project.show', [$project, 'tab' => 'recon', 'recon' => $recon->id]) }}" @class(['block px-4 py-2.5 hover:bg-mist/60', 'bg-fiber-soft/50' => $current && $current->id === $recon->id])>
                        <span class="num font-semibold">{{ $recon->number }}</span>
                        <span @class(['ml-1 rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-ok-soft text-ok' => $recon->status === 'agreed', 'bg-mist text-muted' => $recon->status !== 'agreed'])>{{ $recon->status === 'agreed' ? 'Disepakati' : 'Draf' }}</span>
                        <span class="block text-xs text-muted">{{ $date($recon->period_start) }} – {{ $date($recon->period_end) }}</span>
                        <span class="block text-xs">{{ $flat ? number_format((int) $recon->active_count, 0, ',', '.').' pelanggan aktif' : $recon->valid_count.' valid · '.$recon->issue_count.' perlu dicek' }}</span>
                    </a>
                </li>
            @empty
                <li class="px-4 py-8 text-center text-sm text-muted">Belum ada rekonsiliasi. Buat setelah cut-off, lalu unggah data status dari ISP.</li>
            @endforelse
        </ul>
    </section>

    <section class="panel min-w-0">
        @if (! $current)
            <p class="p-8 text-center text-sm text-muted">{{ $flat ? 'Kontrak flat: rekon memakai jumlah pelanggan aktif dari snapshot bulan cut-off, ditambah laporan SLA dan denda tiket yang lewat SLA.' : 'Rekon mencocokkan order yang sudah lulus QC dengan status di data ISP: valid, reject, pending, atau selisih. Order pending ikut ke periode berikutnya (carry-over).' }}</p>
        @else
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-2 px-4 py-3">
                <div>
                    <h2 class="text-base font-bold"><span class="num">{{ $current->number }}</span> · {{ $date($current->period_start) }} – {{ $date($current->period_end) }}</h2>
                    <p class="text-xs text-muted">{{ $current->status === 'agreed' ? 'Disepakati '.$date($current->agreed_on) : 'Draf, koreksi hasil lalu catat BA yang ditandatangani client.' }}@if ($invoiced) · Ditagih {{ $invoiced }}@endif</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a class="btn" href="{{ route('project.recons.print', [$project, $current->id]) }}"><x-icon name="printer" class="size-4" />BA rekon</a>
                    @if ($canRecon && $current->status === 'draft')
                        <button type="button" class="btn btn-primary" data-open="agree-dialog"><x-icon name="check" class="size-4" />Disepakati client</button>
                        <form method="POST" action="{{ route('project.recons.destroy', [$project, $current->id]) }}" data-confirm="Hapus rekonsiliasi {{ $current->number }}?">@csrf @method('DELETE')<button class="btn-icon" aria-label="Hapus rekonsiliasi"><x-icon name="trash" class="size-4" /></button></form>
                    @endif
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 border-b border-line-2 p-4 lg:grid-cols-4">
                @if ($flat)
                    <x-stat label="Pelanggan aktif" icon="users" :value="(int) $current->active_count" :order="0">Snapshot bulan cut-off</x-stat>
                @else
                    <x-stat label="Valid" icon="check" :value="(int) ($summary['valid']->total ?? 0)" :order="0">{{ $rupiah($summary['valid']->amount ?? 0) }}</x-stat>
                    <x-stat label="Reject / pending" icon="warn" :value="(int) (($summary['reject']->total ?? 0) + ($summary['pending']->total ?? 0))" :order="1" :alert="isset($summary['reject'])">Pending ikut periode berikutnya</x-stat>
                    <x-stat label="Selisih" icon="scale" :value="(int) (($summary['missing_isp']->total ?? 0) + ($summary['missing_ours']->total ?? 0))" :order="2" :alert="isset($summary['missing_ours'])">{{ (int) ($summary['missing_ours']->total ?? 0) }} hanya ada di data ISP</x-stat>
                @endif
                <x-stat label="SLA penyelesaian" icon="clock" suffix="%" :value="$sla['resolution_percent'] ?? 0" :order="3">{{ $sla['tickets'] ? $sla['late'].' tiket lewat SLA' : 'Tidak ada tiket' }}</x-stat>
                @if ($invoicePreview)
                    <x-stat label="Nilai tagihan" icon="receipt" prefix="Rp" :value="$showAmounts ? $invoicePreview['net'] : 0" :order="4">Denda {{ $rupiah($invoicePreview['penalty']) }}</x-stat>
                @endif
            </div>
            @if ($devices['devices'])
                <p class="border-b border-line-2 px-4 py-2.5 text-sm">Perangkat dismantle: <b>{{ $devices['retrieved'] }}</b> dari {{ $devices['devices'] }} berhasil ditarik untuk {{ $devices['orders'] }} order. {{ $devices['missing']->count() }} belum kembali{{ $devices['penalty'] ? ', penalti '.$rupiah($devices['penalty']) : '' }}.</p>
            @endif
            @unless ($flat)
                <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-2.5">
                    <input type="hidden" name="tab" value="recon"><input type="hidden" name="recon" value="{{ $current->id }}">
                    <x-select name="result" :options="ProjectClosing::RESULTS" :value="$resultFilter" empty="Semua hasil" class="input-sm w-auto" aria-label="Hasil" />
                    <button class="btn">Tampilkan</button>
                </form>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Order</th><th>Status ISP</th><th>Hasil</th><th class="text-right">Nilai</th><th class="text-right">Denda</th>@if ($canRecon && $current->status === 'draft')<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
                    <tbody>
                        @forelse ($lines as $line)
                            <tr>
                                <td class="min-w-48">
                                    @if ($line->project_field_order_id)<a class="num link font-semibold" href="{{ route('project.orders.show', [$project, $line->project_field_order_id]) }}">{{ $line->number }}</a>@else<span class="num font-semibold">{{ $line->reference }}</span>@endif
                                    <span class="block text-xs text-muted">{{ implode(' · ', array_filter([$line->reference !== $line->number ? $line->reference : null, $line->customer, $line->technician, $line->completed_on ? 'Selesai '.$date($line->completed_on) : null])) }}</span>
                                    @if ($line->note)<span class="block text-xs text-amber-ink">{{ $line->note }}</span>@endif
                                </td>
                                <td class="text-sm">{{ $line->isp_status ?? '—' }}</td>
                                <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap {{ $resultTone[$line->result] ?? '' }}">{{ ProjectClosing::RESULTS[$line->result] ?? $line->result }}</span></td>
                                <td class="num text-right whitespace-nowrap">{{ $line->result === 'valid' ? $rupiah($line->amount) : '—' }}</td>
                                <td class="num text-right whitespace-nowrap">{{ $line->penalty ? $rupiah($line->penalty) : '—' }}</td>
                                @if ($canRecon && $current->status === 'draft')
                                    <td>
                                        @if ($line->project_field_order_id)
                                            <form method="POST" action="{{ route('project.recons.lines.update', [$project, $current->id, $line->id]) }}" class="flex justify-end gap-1">
                                                @csrf @method('PUT')
                                                <x-select name="result" :options="['valid' => 'Valid', 'reject' => 'Reject', 'pending' => 'Pending']" :value="in_array($line->result, ['valid', 'reject', 'pending'], true) ? $line->result : 'pending'" class="input-sm w-auto" aria-label="Hasil {{ $line->number }}" />
                                                <button class="btn">Simpan</button>
                                            </form>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8! text-center text-muted">Tidak ada baris dengan saringan ini.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                @if ($lines->hasPages())<div class="p-4">{{ $lines->links() }}</div>@endif
            @endunless
        @endif
    </section>
</div>

@if ($canRecon)
    <dialog id="recon-dialog" class="box max-w-lg" aria-label="Buat rekonsiliasi" @if ($errors->hasAny(['period_start', 'period_end', 'file']) && old('_form') === 'recon') data-autoopen @endif>
        <form method="POST" action="{{ route('project.recons.store', $project) }}" enctype="multipart/form-data" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="recon">
            <h2 class="text-base font-bold">Buat rekonsiliasi</h2>
            <p class="mt-1 text-sm text-muted">{{ $flat ? 'Jumlah pelanggan aktif diambil dari snapshot bulan cut-off.' : 'Berisi order yang lulus QC sampai cut-off dan belum disepakati di rekon sebelumnya. Unggah export status ISP (kolom No Order / ID Layanan dan Status) untuk pencocokan otomatis; tanpa file, semua dianggap valid.' }}</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="period_start" label="Awal periode"><x-input name="period_start" type="date" :value="$suggested[0]" required /></x-field>
                <x-field name="period_end" label="Cut-off"><x-input name="period_end" type="date" :value="$suggested[1]" required /></x-field>
                @unless ($flat)
                    <x-field name="file" label="Data status ISP" optional class="sm:col-span-2"><input id="file" name="file" type="file" accept=".xlsx,.xls,.csv" class="input min-w-0 py-1.5 text-sm"></x-field>
                @endunless
                <x-field name="notes" label="Catatan" optional class="sm:col-span-2"><x-input name="notes" maxlength="500" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Buat rekon</button></div>
        </form>
    </dialog>
    @if ($current && $current->status === 'draft')
        <dialog id="agree-dialog" class="box" aria-label="Rekonsiliasi disepakati" @if ($errors->hasAny(['agreed_on', 'client_signer'])) data-autoopen @endif>
            <form method="POST" action="{{ route('project.recons.agree', [$project, $current->id]) }}" class="p-4">
                @csrf @method('PUT')
                <h2 class="text-base font-bold">BA rekonsiliasi disepakati</h2>
                <p class="mt-1 text-sm text-muted">Setelah disepakati, hasil terkunci dan bisa ditagih. Order pending dan yang tidak ada di ISP dibawa ke rekon berikutnya.</p>
                <div class="mt-4 grid gap-4">
                    <x-field name="agreed_on" label="Tanggal BA"><x-input name="agreed_on" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                    <x-field name="client_signer" label="Penanda tangan client"><x-input name="client_signer" maxlength="120" placeholder="Nama & jabatan" required /></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button></div>
            </form>
        </dialog>
    @endif
@endif
