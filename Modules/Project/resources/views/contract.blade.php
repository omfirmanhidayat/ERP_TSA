@php
    use App\Http\Controllers\ProjectContractController;

    $canManage = auth()->user()->can('project.contracts.manage');
    $formatDate = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y') : '—';
    $percent = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',').'%';
    $contractValue = (int) $project->contract_value;
    $termAmount = fn (object $term) => (int) round($contractValue * (float) $term->percent / 100);
    $retention = fn (object $term) => (int) round($termAmount($term) * (float) $term->retention_percent / 100);
    $termTotal = $terms->sum(fn ($term) => (float) $term->percent);
    $showInvoices = $termInvoices !== null;
    $openForm = $errors->any() ? old('_form') : null;
    $blankTerm = ['_method' => 'POST', 'term_id' => '', 'name' => '', 'percent' => '', 'retention_percent' => '0', 'requirement' => '', 'planned_on' => '', 'heading' => 'Tambah termin'];
    $sections = [
        'contracts' => ['Kontrak & addendum', $contracts->count(), 'Kontrak induk dengan addendum nilai atau waktu, beserta berkasnya.'],
        'po' => ['PO', $purchaseOrders->total(), 'Purchase order dari client, misalnya PO per paket atau per bulan, beserta berkasnya.'],
        'terms' => ['Termin', $terms->count(), 'Pembagian nilai kontrak untuk penagihan ke client'.($showInvoices ? '; invoice dibuat dan dibaca dari Accounting.' : '.')],
        'spk' => ['SPK', $orders->total(), 'Surat perintah kerja dari pemberi pekerjaan.'],
        'subcontracts' => ['Subkon & mandor', $subcontracts->count(), 'Pekerjaan yang diserahkan ke subkontraktor atau mandor'.($showInvoices ? '; tagihan dan pembayarannya dibaca dari Accounts Payable.' : '.')],
        'documents' => ['Dokumen', $documents->count(), 'As-built drawing, berita acara bertanda tangan, perizinan, dan berkas lain.'],
    ] + ($workflow === 'nro' ? [] : ['rates' => ['Model tagih & tarif', $rates->count(), 'Cara kontrak ditagih (per WO, per tiket, flat per pelanggan aktif, atau termin), cut-off, serta harga, SLA, dan denda per jenis WO.']]);
    $visible = \App\Services\ProjectWorkflow::visibleSections($project, 'contract');
    $sections = collect($visible)->filter(fn (string $name) => isset($sections[$name]))->mapWithKeys(fn (string $name) => [$name => $sections[$name]])->all();
    $section = request('tab') === 'spk' ? 'spk' : request()->string('section')->toString();
    $section = isset($sections[$section]) ? $section : array_key_first($sections);
    $sectionLink = fn (string $name) => route('project.show', [$project, 'tab' => 'contract', 'section' => $name]);
    $blankSubcontract = ['_method' => 'POST', 'subcontract_id' => '', 'number' => '', 'vendor' => '', 'scope' => '', 'signed_on' => today()->toDateString(), 'value' => '', 'retention_percent' => '0', 'status' => 'active', 'heading' => 'Tambah kontrak subkon'];
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan kontrak">
    <x-stat label="Nilai kontrak" icon="wallet" prefix="Rp" :value="$contractValue" :order="0">{{ $contracts->where('kind', 'addendum')->count() }} addendum</x-stat>
    <x-stat label="Termin terjadwal" icon="list" suffix="%" :value="round($termTotal, 2)" :order="1" :alert="$terms->isNotEmpty() && round($termTotal, 2) < 100">{{ $terms->count() }} termin{{ $terms->isNotEmpty() && round($termTotal, 2) < 100 ? ' · belum 100%' : '' }}</x-stat>
    <x-stat label="Retensi" icon="scale" prefix="Rp" :value="$terms->sum($retention)" :order="2">Ditahan client sampai masa pemeliharaan selesai</x-stat>
    <x-stat label="Sisa waktu kontrak" icon="calendar" suffix="hari" :value="$project->ends_on ? max(0, (int) today()->diffInDays($project->ends_on, false)) : 0" :order="3" :alert="$project->ends_on && $project->ends_on->isPast()">
        {{ $project->ends_on ? 'Selesai '.$project->ends_on->translatedFormat('j M Y') : 'Tanggal selesai belum diisi' }}
    </x-stat>
</section>

<div class="panel">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-2 pr-3">
        <nav class="tabs border-0" aria-label="Bagian kontrak">
            @foreach ($sections as $name => [$label, $count])
                <a class="tab" href="{{ $sectionLink($name) }}" @if ($section === $name) aria-current="page" @endif>{{ $label }}<span class="num rounded-full bg-mist px-1.5 text-[11px] font-semibold text-muted">{{ $count }}</span></a>
            @endforeach
        </nav>
        @if ($canManage)
            <details data-menu class="relative my-2">
                <summary class="btn btn-primary"><x-icon name="plus" class="size-4" />Tambah<x-icon name="down" class="size-4" /></summary>
                <div class="absolute right-0 z-20 mt-1 w-72 rounded-lg border border-line bg-surface p-1.5 shadow-lg shadow-navy/10">
                    @foreach ([
                        ['contract-dialog', null, null, 'Kontrak / addendum', 'Kontrak induk atau perubahan nilai dan waktu', 'contracts'],
                        ['term-dialog', route('project.terms.store', $project), $blankTerm, 'Termin pembayaran', 'Porsi nilai kontrak yang ditagih', 'terms'],
                        ['po-dialog', null, null, 'PO', 'Unggah purchase order dari client', 'po'],
                        ['spk-dialog', null, null, 'SPK', 'Unggah surat perintah kerja', 'spk'],
                        ['subcontract-dialog', route('project.subcontracts.store', $project), $blankSubcontract, 'Subkon / mandor', 'Kontrak pekerjaan ke pihak ketiga', 'subcontracts'],
                        ['document-dialog', null, null, 'Dokumen project', 'As-built, BA, perizinan, dan lainnya', 'documents'],
                    ] as [$dialog, $action, $fill, $label, $hint, $part])
                        @continue(! isset($sections[$part]))
                        <button type="button" class="block w-full rounded-md px-3 py-2 text-left hover:bg-mist" data-open="{{ $dialog }}" @if ($action) data-action="{{ $action }}" data-fill="{{ json_encode($fill) }}" @endif>
                            <span class="block text-[13px] font-semibold">{{ $label }}</span><span class="block text-xs text-muted">{{ $hint }}</span>
                        </button>
                    @endforeach
                </div>
            </details>
        @endif
    </div>
    <p class="border-b border-line-2 px-4 py-2 text-xs text-muted">{{ $sections[$section][2] }}</p>
    @error('subcontract')<p role="alert" class="border-b border-line-2 px-4 py-2.5 text-sm text-danger">{{ $message }}</p>@enderror

    @if ($section === 'contracts')
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Nomor</th><th>Tanggal</th><th class="text-right">Nilai</th><th>Selesai</th><th>Berkas</th>@if ($canManage)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
        <tbody>
            @forelse ($contracts as $contract)
                <tr>
                    <td>
                        <span class="pill text-xs">{{ ProjectContractController::KINDS[$contract->kind] ?? $contract->kind }}</span>
                        <span class="ml-1 font-semibold">{{ $contract->number }}</span>
                        @if ($contract->description)<span class="block text-sm text-muted">{{ $contract->description }}</span>@endif
                    </td>
                    <td class="whitespace-nowrap">{{ $formatDate($contract->signed_on) }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $contract->value === null ? '—' : $money($contract->value) }}</td>
                    <td class="whitespace-nowrap">{{ $formatDate($contract->ends_on) }}</td>
                    <td>
                        @if ($contract->file_path)
                            <a class="link inline-flex max-w-48 items-center gap-1 text-sm" href="{{ route('project.contracts.download', [$project, $contract->id]) }}"><x-icon name="download" class="size-4 shrink-0" /><span class="truncate">{{ $contract->file_name }}</span></a>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    @if ($canManage)
                        <td class="text-right">
                            <form method="POST" action="{{ route('project.contracts.destroy', [$project, $contract->id]) }}" data-confirm="Hapus {{ mb_strtolower(ProjectContractController::KINDS[$contract->kind] ?? 'data') }} {{ $contract->number }} beserta berkasnya?">
                                @csrf @method('DELETE')
                                <button class="btn-icon" aria-label="Hapus {{ $contract->number }}"><x-icon name="trash" class="size-4" /></button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="py-8! text-center text-muted">Belum ada kontrak. Catat kontrak induk lalu tambahkan addendum bila nilai atau waktunya berubah.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    @elseif ($section === 'terms')
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Termin</th><th>Rencana tagih</th><th class="text-right">Porsi</th><th class="text-right">Nilai termin</th><th class="text-right">Retensi</th><th class="text-right">Ditagih bersih</th>@if ($showInvoices)<th>Invoice</th>@endif @if ($canManage)<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
        <tbody>
            @forelse ($terms as $term)
                <tr>
                    <td><span class="font-semibold">{{ $term->name }}</span>@if ($term->requirement)<span class="block text-sm text-muted">{{ $term->requirement }}</span>@endif</td>
                    <td class="whitespace-nowrap">{{ $formatDate($term->planned_on) }}</td>
                    <td class="num text-right">{{ $percent($term->percent) }}</td>
                    <td class="num text-right whitespace-nowrap">{{ $money($termAmount($term)) }}</td>
                    <td class="num text-right whitespace-nowrap">{{ (float) $term->retention_percent > 0 ? $money($retention($term)).' ('.$percent($term->retention_percent).')' : '—' }}</td>
                    <td class="num text-right font-semibold whitespace-nowrap">{{ $money($termAmount($term) - $retention($term)) }}</td>
                    @if ($showInvoices)
                        <td class="min-w-40">
                            @if ($invoice = $termInvoices?->get($term->id))
                                <span class="num font-semibold">{{ $invoice->number }}</span>
                                <span @class(['block text-xs', 'text-ok' => $invoice->state === 'Lunas', 'text-muted' => $invoice->state !== 'Lunas'])>{{ $invoice->state }}@if ($invoice->paid > 0 && $invoice->balance > 0) · sisa {{ $money($invoice->balance) }}@endif</span>
                            @elseif ($canInvoice && $contractValue > 0)
                                <a class="btn" href="{{ route('accounting.create', ['invoicing', 'term' => $term->id]) }}"><x-icon name="plus" class="size-4" />Buat invoice</a>
                            @else
                                <span class="text-sm text-muted">Belum ditagih</span>
                            @endif
                        </td>
                    @endif
                    @if ($canManage)
                        <td>
                            <div class="flex justify-end gap-1">
                                <button type="button" class="btn-icon" aria-label="Ubah {{ $term->name }}" data-open="term-dialog" data-action="{{ route('project.terms.update', [$project, $term->id]) }}"
                                    data-fill="{{ json_encode(['_method' => 'PUT', 'term_id' => $term->id, 'name' => $term->name, 'percent' => (float) $term->percent, 'retention_percent' => (float) $term->retention_percent, 'requirement' => $term->requirement, 'planned_on' => $term->planned_on, 'heading' => 'Ubah '.$term->name]) }}"><x-icon name="edit" class="size-4" /></button>
                                <form method="POST" action="{{ route('project.terms.destroy', [$project, $term->id]) }}" data-confirm="Hapus {{ $term->name }}?">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon" aria-label="Hapus {{ $term->name }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ 6 + (int) $canManage + (int) $showInvoices }}" class="py-8! text-center text-muted">Belum ada termin. Bagi nilai kontrak menjadi termin, misalnya DP 20%, progres 50%, dan BAST 30%.</td></tr>
            @endforelse
        </tbody>
        @if ($terms->isNotEmpty())
            <tfoot><tr class="font-semibold">
                <td colspan="2">Total</td>
                <td class="num text-right">{{ $percent($termTotal) }}</td>
                <td class="num text-right whitespace-nowrap">{{ $money($terms->sum($termAmount)) }}</td>
                <td class="num text-right whitespace-nowrap">{{ $money($terms->sum($retention)) }}</td>
                <td class="num text-right whitespace-nowrap">{{ $money($terms->sum($termAmount) - $terms->sum($retention)) }}</td>
                @if ($showInvoices)<td class="text-xs text-muted">{{ $termInvoices->count() }} ditagih · {{ $money($termInvoices->sum('paid')) }} diterima</td>@endif
                @if ($canManage)<td></td>@endif
            </tr></tfoot>
        @endif
    </table></div>
    @if ($terms->isNotEmpty() && ! $contractValue)
        <p class="border-t border-line-2 px-4 py-3 text-sm text-muted">Nilai termin masih Rp 0 karena nilai kontrak belum diisi.</p>
    @endif
    @endif
    @include('project::work-orders')
    @include('project::subcontracts')
    @include('project::documents')
    @if ($section === 'rates')
        @include('project::contract-rates')
    @endif
</div>

@if ($canManage)
    <dialog id="contract-dialog" class="box max-w-xl" aria-label="Kontrak atau addendum" @if ($openForm === 'contract') data-autoopen @endif>
        <form method="POST" action="{{ route('project.contracts.store', $project) }}" enctype="multipart/form-data" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="contract">
            <h2 class="text-base font-bold">Tambah kontrak / addendum</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="kind" label="Jenis"><x-select name="kind" :options="ProjectContractController::KINDS" :value="$contracts->isEmpty() ? 'contract' : 'addendum'" required /></x-field>
                <x-field name="number" label="Nomor"><x-input name="number" maxlength="100" required /></x-field>
                <x-field name="signed_on" label="Tanggal tanda tangan"><x-input name="signed_on" type="date" :value="today()->toDateString()" required /></x-field>
                <x-field name="value" label="Nilai kontrak (Rp)" optional hint="Isi bila nilainya berubah. Nilai ini menjadi nilai kontrak project."><x-money name="value" maxlength="15" /></x-field>
                <x-field name="ends_on" label="Selesai kontrak" optional hint="Isi bila waktu pelaksanaan berubah."><x-input name="ends_on" type="date" /></x-field>
                <x-field name="contract_file" label="Berkas" optional :hint="'PDF, DOCX, atau XLSX. Maks '.number_format(\App\Http\Controllers\ProjectWorkOrderController::maxKilobytes(), 0, ',', '.').' KB.'">
                    <input id="contract_file" name="contract_file" type="file" accept=".pdf,.docx,.xlsx" class="input min-w-0 py-1.5 text-sm">
                </x-field>
                <x-field name="description" label="Keterangan" optional class="sm:col-span-2"><x-input name="description" maxlength="500" placeholder="Contoh: tambah 200 homepass di cluster B" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button></div>
        </form>
    </dialog>

    <dialog id="term-dialog" class="box max-w-xl" aria-label="Termin pembayaran" @if ($openForm === 'term') data-autoopen @endif>
        <form method="POST" action="{{ old('term_id') ? route('project.terms.update', [$project, (int) old('term_id')]) : route('project.terms.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="term">
            <input type="hidden" name="_method" value="{{ old('_method', 'POST') }}">
            <input type="hidden" name="term_id" value="{{ old('term_id') }}">
            <h2 class="text-base font-bold" data-text="heading">{{ old('_method') === 'PUT' ? 'Ubah termin' : 'Tambah termin' }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="name" label="Nama termin" class="sm:col-span-2"><x-input name="name" maxlength="120" placeholder="Termin 1 · Uang muka" required /></x-field>
                <x-field name="percent" label="Porsi dari nilai kontrak" :hint="'Sisa yang belum dibagi '.rtrim(rtrim(number_format(max(0, 100 - $termTotal), 2, ',', '.'), '0'), ',').'%.'"><x-percent name="percent" /></x-field>
                <x-field name="retention_percent" label="Retensi" optional hint="Bagian yang ditahan client dari termin ini."><x-percent name="retention_percent" value="0" /></x-field>
                <x-field name="planned_on" label="Rencana tagih" optional><x-input name="planned_on" type="date" /></x-field>
                <x-field name="requirement" label="Syarat penagihan" optional><x-input name="requirement" maxlength="255" placeholder="BA progres 50% disetujui" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan termin</button></div>
        </form>
    </dialog>
@endif
