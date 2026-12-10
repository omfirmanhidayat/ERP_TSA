@php
    $num = fn ($value) => number_format((float) $value, 0, ',', '.');
    $rp = fn ($value) => 'Rp '.$num($value);
    $canManage = auth()->user()->can('hris.settings.manage');
    $blocked = collect($issues)->contains('blocks', true);
    $order = ['draft' => 1, 'calculated' => 2, 'approved' => 3, 'paid' => 4][$period->status];
    $stamp = fn ($at, $by) => $at ? $at->translatedFormat('j M, H:i').($by ? ', '.$by->name : '') : null;
    $steps = [
        ['Siapkan data', $period->isOpen() ? (count($issues) ? count($issues).' hal perlu dicek' : 'Lengkap') : 'Selesai'],
        ['Hitung gaji', $stamp($period->processed_at, $period->processor) ?? 'Belum dihitung'],
        ['Periksa dan setujui', $stamp($period->approved_at, $period->approver) ?? 'Angka dikunci setelah ini'],
        ['Bayar', $period->status === 'paid' ? 'Dibayar '.$period->payment_date?->translatedFormat('j M Y') : 'Slip terlihat karyawan setelah ini'],
    ];
    $bpjsCodes = ['BPJS_HEALTH_EMPLOYEE', 'JHT_EMPLOYEE', 'JP_EMPLOYEE'];
    $rows = $items->map(function ($item) use ($bpjsCodes) {
        $woBonus = (int) $item->lines->where('component_type', 'earning')->where('code', 'WO_BONUS')->sum('amount');
        $bpjs = (int) $item->lines->where('component_type', 'deduction')->whereIn('code', $bpjsCodes)->sum('amount');
        $cashAdvance = (int) $item->lines->where('component_type', 'deduction')->where('code', 'CASH_ADVANCE')->sum('amount');
        $otherLines = $item->lines->where('component_type', 'deduction')
            ->reject(fn ($line) => in_array($line->code, [...$bpjsCodes, 'PPH21', 'CASH_ADVANCE'], true));
        $other = (int) ($item->employee_deductions - $bpjs - $item->income_tax - $cashAdvance);

        return (object) [
            'item' => $item,
            'woBonus' => $woBonus,
            'bpjs' => $bpjs,
            'cashAdvance' => $cashAdvance,
            'other' => $other,
            'otherLabels' => $otherLines->pluck('label')->unique()->implode(', '),
            'notes' => $item->notes(),
        ];
    });
    $noted = $rows->filter(fn ($row) => $row->notes !== [])->count();
    $woInfo = $woSummary ?? ['recipients' => 0, 'total_bonus' => 0, 'tier_base_count' => 0];
@endphp
<x-layouts.app :title="'Gaji '.$period->title()">
    <x-page-head :title="'Gaji '.$period->title()" :back="route('hris.payroll.index')" back-label="Periode gaji" :meta="$period->starts_on->translatedFormat('j').'–'.$period->ends_on->translatedFormat('j F Y').($period->payment_date && $period->status !== 'paid' ? ', rencana bayar '.$period->payment_date->translatedFormat('j F Y') : '')">
        <a class="btn" href="{{ route('hris.payroll.wo-bonuses.index', $period) }}">
            <x-icon name="wallet" class="size-4" />
            <span>Bonus WO</span>
            @if ($woInfo['recipients'] > 0)
                <span class="num rounded-full bg-fiber-soft px-2 py-0.5 text-xs font-semibold text-fiber-ink">{{ $num($woInfo['recipients']) }}</span>
            @endif
        </a>
        @if ($period->status !== 'draft' && $items->isNotEmpty())<a class="btn" href="{{ route('hris.payroll.export', $period) }}"><x-icon name="download" class="size-4" />Daftar transfer</a>@endif
        @if ($canManage)
            @if ($period->isOpen())
                <form method="POST" action="{{ route('hris.payroll.calculate', $period) }}">@csrf<button class="btn {{ $period->status === 'draft' ? 'btn-primary' : '' }}" @disabled($blocked)>{{ $period->status === 'draft' ? 'Hitung gaji' : 'Hitung ulang' }}</button></form>
            @endif
            @if ($period->status === 'calculated')
                <form method="POST" action="{{ route('hris.payroll.approve', $period) }}" data-confirm="Setujui gaji {{ $period->title() }} sebesar {{ $rp($items->sum('net_amount')) }}? Setelah ini angkanya dikunci.">@csrf<button class="btn btn-primary">Setujui</button></form>
            @elseif ($period->status === 'approved')
                <form method="POST" action="{{ route('hris.payroll.reopen', $period) }}">@csrf<button class="btn">Buka kembali</button></form>
                <button type="button" class="btn btn-primary" data-open="paid">Tandai sudah dibayar</button>
            @endif
        @endif
    </x-page-head>

    @if ($period->status === 'draft' && $items->isNotEmpty())
        <div class="panel mb-3 flex flex-wrap items-center justify-between gap-3 border-amber/35 bg-amber-soft/60 px-4 py-3 text-[13px]" role="status">
            <div class="flex items-center gap-2.5">
                <x-icon name="warn" class="size-4 shrink-0 text-amber-ink" />
                <span>Data bonus berubah. Hitung ulang gaji sebelum menyiapkan pembayaran.</span>
            </div>
            @if ($canManage && ! $blocked)
                <form method="POST" action="{{ route('hris.payroll.calculate', $period) }}">@csrf<button class="btn btn-primary" type="submit">Hitung ulang</button></form>
            @endif
        </div>
    @endif

    @if ($woInfo['recipients'] > 0)
        <div class="panel mb-3 flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 text-[13px]">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="inline-flex items-center gap-1.5 font-semibold"><x-icon name="wallet" class="size-4 text-fiber-ink" /> Bonus WO tercatat</span>
                <span class="num text-muted">{{ $num($woInfo['recipients']) }} penerima · Total bonus <strong class="text-ink">{{ $rp($woInfo['total_bonus']) }}</strong>@if ($woInfo['tier_base_count'] > 0) · {{ $num($woInfo['tier_base_count']) }} gaji pokok tier @endif</span>
            </div>
            <a class="link font-medium" href="{{ route('hris.payroll.wo-bonuses.index', $period) }}">{{ $period->isOpen() && $canManage ? 'Kelola Bonus WO' : 'Lihat rincian' }}</a>
        </div>
    @endif

    <ol class="panel mb-3 grid divide-y divide-line-2 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x">
        @foreach ($steps as $index => [$label, $note])
            @php
                $position = $index + 1;
                $state = $period->status === 'paid' || $position < $order || ($position === $order && $order > 1) ? 'done' : ($position === $order + ($order > 1 ? 1 : 0) ? 'now' : 'next');
            @endphp
            <li class="flex items-start gap-3 px-4 py-3" @if ($state === 'now') aria-current="step" @endif>
                <span class="num flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ ['done' => 'bg-navy text-white', 'now' => 'bg-amber text-navy', 'next' => 'border border-line text-muted'][$state] }}">@if ($state === 'done')<x-icon name="check" class="size-3.5" />@else{{ $position }}@endif</span>
                <div class="min-w-0 text-[13px]"><b class="{{ $state === 'next' ? 'text-muted' : '' }}">{{ $label }}</b><span class="block text-muted">{{ $note }}</span></div>
            </li>
        @endforeach
    </ol>

    @if ($issues)
        <section class="panel mb-3">
            <div class="panel-head"><h2 class="panel-title">Cek sebelum {{ $period->status === 'draft' ? 'menghitung' : 'menyetujui' }}</h2></div>
            <ul class="divide-y divide-line-2 text-[13px]">
                @foreach ($issues as $issue)
                    <li class="flex items-start gap-3 px-4 py-3">
                        <x-icon name="warn" class="size-4 mt-0.5 shrink-0 {{ $issue['blocks'] ? 'text-danger' : 'text-amber-ink' }}" />
                        <div class="min-w-0 flex-1">{{ $issue['text'] }}@if ($issue['names'])<span class="block text-muted">{{ collect($issue['names'])->take(4)->join(', ') }}{{ count($issue['names']) > 4 ? ', dan '.(count($issue['names']) - 4).' lainnya' : '' }}</span>@endif</div>
                        @if ($issue['link'])<a class="link shrink-0" href="{{ $issue['link'] }}">{{ $issue['blocks'] ? 'Isi sekarang' : 'Buka' }}</a>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($items->isEmpty())
        <div class="panel px-4 py-14 text-center text-[13px] text-muted">Belum dihitung.{{ $canManage ? ' Selesaikan yang perlu dicek, lalu tekan Hitung gaji.' : '' }}</div>
    @else
        <div class="panel">
            <div class="panel-head"><h2 class="panel-title">{{ $items->count() }} karyawan</h2>@if ($noted)<p class="text-[13px] text-amber-ink">{{ $noted }} slip punya catatan</p>@endif</div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            <th class="text-right">Hari dibayar</th>
                            <th class="text-right">Bonus WO</th>
                            <th class="text-right" title="Termasuk gaji pokok, tunjangan, lembur, dan Bonus WO">Gaji kotor</th>
                            <th class="text-right">BPJS</th>
                            <th class="text-right">PPh 21 dipotong</th>
                            <th class="text-right">Kasbon</th>
                            <th class="text-right">Potongan lain</th>
                            <th class="text-right">Dibayarkan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php $snapshot = $row->item->calculation_snapshot; @endphp
                            <tr data-row>
                                <td class="min-w-52"><a data-main class="font-semibold" href="{{ route('hris.payroll.payslip', $row->item) }}">{{ $row->item->employee->full_name }}</a><span class="block text-xs text-muted">{{ $snapshot['job_title'] ?? '' }}</span>@foreach ($row->notes as $note)<span class="mt-0.5 block text-xs text-amber-ink">{{ $note }}</span>@endforeach</td>
                                <td class="num text-right whitespace-nowrap {{ $snapshot['paid_days'] < $snapshot['full_days'] ? 'font-semibold' : '' }}">{{ $snapshot['paid_days'] }} / {{ $snapshot['full_days'] }}</td>
                                <td class="num text-right whitespace-nowrap {{ $row->woBonus > 0 ? 'font-medium text-fiber-ink' : 'text-muted' }}">{{ $row->woBonus > 0 ? $num($row->woBonus) : '–' }}</td>
                                <td class="num text-right whitespace-nowrap">{{ $num($row->item->gross_amount) }}</td>
                                <td class="num text-right whitespace-nowrap">{{ $row->bpjs > 0 ? $num($row->bpjs) : '–' }}</td>
                                <td class="num text-right whitespace-nowrap {{ $row->item->income_tax < 0 ? 'text-ok' : '' }}">{{ $row->item->income_tax < 0 ? '+'.$num(-$row->item->income_tax) : $num($row->item->income_tax) }}@if ($row->item->employer_income_tax != 0)<span class="block text-xs font-normal text-muted" title="Ditanggung perusahaan, tidak dipotong">+{{ $num($row->item->employer_income_tax) }} perusahaan</span>@endif</td>
                                <td class="num text-right whitespace-nowrap {{ $row->cashAdvance > 0 ? '' : 'text-muted' }}">{{ $row->cashAdvance > 0 ? $num($row->cashAdvance) : '–' }}</td>
                                <td class="num text-right whitespace-nowrap {{ $row->other > 0 ? '' : 'text-muted' }}">{{ $row->other > 0 ? $num($row->other) : '–' }}@if ($row->other > 0 && $row->otherLabels !== '')<span class="block max-w-36 truncate text-xs font-normal text-muted" title="{{ $row->otherLabels }}">{{ $row->otherLabels }}</span>@endif</td>
                                <td class="num text-right whitespace-nowrap font-bold">{{ $num($row->item->net_amount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t border-line bg-mist font-bold">
                        <tr>
                            <td>Jumlah</td>
                            <td></td>
                            <td class="num text-right whitespace-nowrap">{{ $num($rows->sum('woBonus')) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $num($items->sum('gross_amount')) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $num($rows->sum('bpjs')) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $num($items->sum('income_tax')) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $num($rows->sum('cashAdvance')) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $num($rows->sum('other')) }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $num($items->sum('net_amount')) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <section class="panel mt-4 max-w-xl">
            <div class="panel-head"><h2 class="panel-title">Biaya perusahaan</h2></div>
            <dl class="num px-4 py-3 text-[13px]">
                <div class="flex justify-between py-1.5"><dt>Gaji kotor</dt><dd>{{ $rp($items->sum('gross_amount')) }}</dd></div>
                @foreach ($employerCosts as $label => $amount)<div class="flex justify-between py-1.5 text-muted"><dt>{{ $label }}</dt><dd>{{ $rp($amount) }}</dd></div>@endforeach
                <div class="mt-1 flex justify-between border-t border-line pt-3 pb-1 font-bold"><dt>Jumlah</dt><dd>{{ $rp($items->sum('gross_amount') + $items->sum('employer_contributions') + $items->sum('employer_income_tax')) }}</dd></div>
            </dl>
        </section>
    @endif

    @if ($canManage && $period->isOpen())
        <form method="POST" action="{{ route('hris.payroll.destroy', $period) }}" class="mt-6" data-confirm="Hapus periode {{ $period->title() }} beserta hasil hitungannya?">@csrf @method('DELETE')<button class="text-[13px] font-semibold text-danger hover:underline">Hapus periode ini</button></form>
    @endif
    @if ($canManage && $period->status === 'approved')
        <dialog id="paid" class="box" aria-label="Tandai sudah dibayar" @if ($errors->has('payment_date')) data-autoopen @endif>
            <form method="POST" action="{{ route('hris.payroll.paid', $period) }}" class="p-4">
                @csrf
                <h2 class="text-base font-bold">Tandai sudah dibayar</h2>
                <p class="mt-2 text-[13px] text-muted">Lakukan setelah transfer {{ $rp($items->sum('net_amount')) }} selesai di bank. Sistem ini tidak mengirim uang. Slip gaji akan terlihat oleh karyawan dan angsuran kasbon bulan ini dianggap lunas. Langkah ini tidak bisa dibatalkan.</p>
                <x-field name="payment_date" label="Tanggal transfer" class="mt-4"><x-input name="payment_date" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Tandai dibayar</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
