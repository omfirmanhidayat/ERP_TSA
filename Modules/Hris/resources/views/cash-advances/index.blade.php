@php
    use App\Http\Controllers\CashAdvanceController;
    use App\Services\CashAdvancePolicy;
    use Illuminate\Support\Carbon;
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $percent = fn ($value) => str_replace('.', ',', (string) (float) $value).'%';
    $canRecord = $employees->isNotEmpty();
    $scheme = $settings->allow_installments ? 'boleh diangsur sampai '.$settings->max_installments.' kali' : 'dipotong sekaligus dari gaji bulan berjalan';
    $employeeOptions = $employees->mapWithKeys(fn ($employee) => [$employee->id => $employee->full_name.' ('.$employee->employee_number.')']);
@endphp
<x-layouts.app title="Kasbon">
    <x-page-head title="Kasbon" :meta="'Plafon '.mb_strtolower(CashAdvancePolicy::BASES[$settings->limit_basis][0]).' '.$percent($settings->limit_percent).', biaya admin '.$percent($settings->admin_fee_percent).', '.$scheme.'.'">
        @can('hris.settings.manage')<a href="{{ route('hris.cash-advances.settings') }}" class="btn"><x-icon name="sliders" class="size-4" />Aturan kasbon</a>@endcan
        <a href="{{ route('hris.cash-advances.export', request()->only(['status', 'q']) + ['month' => $month->format('Y-m')]) }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
        @if ($canRecord)<button type="button" class="btn btn-primary" data-open="entry"><x-icon name="plus" class="size-4" />Catat kasbon</button>@endif
    </x-page-head>

    <section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan {{ $month->translatedFormat('F Y') }}">
        <x-stat label="Kasbon disetujui" icon="wallet" :value="$totals['count']" :order="0">{{ $rupiah($totals['amount']) }}</x-stat>
        <x-stat label="Ditransfer" icon="bank" :value="round($totals['disbursed'] / 1_000_000, 1)" prefix="Rp" suffix="juta" :order="1">setelah biaya admin</x-stat>
        <x-stat label="Biaya admin" icon="receipt" :value="round($totals['fee'] / 1000)" prefix="Rp" suffix="rb" :order="2">{{ $month->translatedFormat('F Y') }}</x-stat>
        <x-stat label="Belum dipotong" icon="clock" :value="round($totals['owed'] / 1_000_000, 1)" prefix="Rp" suffix="juta" :order="3" :alert="$totals['pending'] > 0">{{ $totals['pending'] ? $totals['pending'].' menunggu keputusan' : 'tidak ada yang menunggu' }}</x-stat>
    </section>

    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <label class="relative w-full sm:w-64"><span class="sr-only">Cari</span><x-icon name="search" class="absolute top-2.5 left-3 size-4 text-muted" /><input name="q" type="search" value="{{ request('q') }}" placeholder="Nama, NIP, atau kasbon" class="input input-sm pl-9"></label>
            <select name="status" aria-label="Status" class="input input-sm w-auto">
                <option value="">Semua status</option>
                @foreach (CashAdvanceController::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
            </select>
            <div class="sm:ml-auto"><x-month-nav :month="$month" route="hris.cash-advances.index" /></div>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kasbon</th><th>Karyawan</th><th class="text-right">Nominal</th><th class="text-right">Biaya admin</th><th class="text-right">Diterima</th><th>Potong gaji</th><th>Status</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="whitespace-nowrap"><b class="num">{{ $row->request_number }}</b><span class="num block text-xs text-muted">{{ Carbon::parse($row->created_at)->translatedFormat('j M Y, H:i') }}</span></td>
                            <td class="min-w-44"><b>{{ $row->full_name }}</b><span class="block text-xs text-muted">{{ $row->employee_number }}{{ $row->unit_name ? ', '.$row->unit_name : '' }}</span><span class="block max-w-64 truncate text-xs text-muted" title="{{ $row->reason }}">{{ $row->reason }}</span></td>
                            <td class="num text-right whitespace-nowrap">{{ $rupiah($row->amount) }}</td>
                            <td class="num text-right whitespace-nowrap text-muted">{{ $row->disbursed_amount > 0 ? $rupiah($row->admin_fee) : '–' }}</td>
                            <td class="num text-right font-semibold whitespace-nowrap">{{ $rupiah($row->disbursed_amount > 0 ? $row->disbursed_amount : $row->amount) }}</td>
                            <td class="num whitespace-nowrap">{{ (int) $row->repayment_installments === 1 ? 'Sekaligus' : $row->repayment_installments.' kali angsuran' }}
                                @if ($row->status === 'approved')<span class="block text-xs {{ $row->left > 0 ? 'text-amber-ink' : 'text-ok' }}">{{ $row->left > 0 ? 'Sisa '.$rupiah($row->left) : 'Lunas' }}</span>@endif
                            </td>
                            <td class="min-w-40"><x-request-status :status="$row->status" /><x-approval-trail :trail="$row->trail" /></td>
                            <td class="text-right">@if ($row->status === 'approved')<a class="btn" href="{{ route('hris.cash-advances.print', $row->id) }}"><x-icon name="printer" class="size-4" />Cetak</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-12! text-center text-muted">Belum ada kasbon pada {{ $month->translatedFormat('F Y') }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($canRecord)
        <dialog id="entry" data-preserve-search class="box max-w-2xl" aria-label="Catat kasbon" @if ($errors->any()) data-autoopen @endif>
            <form method="POST" action="{{ route('hris.cash-advances.store') }}" class="p-4" data-cash-advance data-quote-url="{{ url('hris/cash-advances/quote') }}" data-fee="{{ (float) $settings->admin_fee_percent }}">
                @csrf
                <h2 class="text-base font-bold">Catat kasbon</h2>
                <p class="mt-1 text-[13px] text-muted">Isi bersama karyawan. Karyawan membaca syarat dan ketentuan lalu tanda tangan di layar.</p>
                <div class="mt-4 grid grid-cols-2 gap-4">
                    <x-field name="employee_id" label="Karyawan" class="col-span-2"><x-select name="employee_id" :options="$employeeOptions" empty="Pilih karyawan" required data-quote-employee /></x-field>
                    <div class="col-span-2 hidden rounded-md border border-line-2 bg-mist px-3 py-2.5 text-[13px]" data-quote-box>
                        <p class="flex justify-between gap-3"><span class="text-muted">Plafon tersedia</span><b class="num" data-quote="available">–</b></p>
                        <p class="mt-0.5 text-xs text-muted" data-quote="explain"></p>
                    </div>
                    <x-field name="amount" label="Nominal kasbon"><x-money name="amount" required data-amount /></x-field>
                    @if ($settings->allow_installments)
                        <x-field name="repayment_installments" label="Potong gaji"><x-select name="repayment_installments" :options="collect(range(1, $settings->max_installments))->mapWithKeys(fn ($count) => [$count => $count === 1 ? 'Sekaligus' : $count.' kali angsuran'])->all()" value="1" /></x-field>
                    @else
                        <div><p class="label">Potong gaji</p><p class="mt-2 text-[13px]">Sekaligus dari gaji bulan berjalan</p></div>
                    @endif
                    <div class="col-span-2 grid grid-cols-3 gap-2 rounded-md border border-line-2 px-3 py-2 text-[13px]">
                        <p><span class="block text-xs text-muted">Nominal</span><b class="num" data-calc="amount">Rp 0</b></p>
                        <p><span class="block text-xs text-muted">Biaya admin {{ $percent($settings->admin_fee_percent) }}</span><b class="num text-danger" data-calc="fee">Rp 0</b></p>
                        <p><span class="block text-xs text-muted">Diterima karyawan</span><b class="num text-ok" data-calc="net">Rp 0</b></p>
                    </div>
                    <x-field name="reason" label="Keperluan" class="col-span-2"><textarea id="reason" name="reason" required rows="2" maxlength="2000" class="input">{{ old('reason') }}</textarea></x-field>
                    <div class="col-span-2">
                        <p class="label">Syarat dan ketentuan</p>
                        <div class="max-h-36 overflow-y-auto rounded-md border border-line-2 bg-mist px-3 py-2 text-[13px] leading-relaxed whitespace-pre-line">{{ $settings->terms }}</div>
                        <label class="mt-2 flex items-start gap-2.5 text-[13px]"><input type="checkbox" class="check mt-0.5" name="terms_accepted" value="1" @checked(old('terms_accepted'))> Karyawan sudah membaca dan menyetujui syarat dan ketentuan di atas.</label>
                        @error('terms_accepted')<p class="error">{{ $message }}</p>@enderror
                    </div>
                    <div class="col-span-2" data-signature>
                        <div class="flex items-end justify-between"><p class="label">Tanda tangan karyawan</p><button type="button" class="link mb-1 text-[13px]" data-signature-clear>Ulangi</button></div>
                        <canvas class="block h-36 w-full touch-none rounded-md border border-dashed border-line bg-surface" aria-label="Kotak tanda tangan"></canvas>
                        <input type="hidden" name="signature_data">
                        @error('signature_data')<p class="error">{{ $message }}</p>@else<p class="hint">Tanda tangan dengan mouse, pena, atau jari.</p>@enderror
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Kirim untuk disetujui</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
