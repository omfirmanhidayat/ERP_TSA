@php
    use App\Models\Employee;
    use App\Models\PayrollRule;
    $rp = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $pct = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ',').'%';
    $bpjs = $current['bpjs'];
    $tax = $current['pph21'];
    $incomeTax = app(App\Services\IncomeTax::class);
@endphp
<x-layouts.app title="BPJS & PPh 21">
    <x-page-head title="BPJS & PPh 21" meta="Tarif yang dipakai saat menghitung gaji." />

    @if ($isCapOutdated)
        <p class="mb-4 flex items-start gap-2.5 rounded-md border border-amber/50 bg-amber-soft px-4 py-2.5 text-[13px] text-amber-ink"><x-icon name="warn" class="size-4 mt-0.5" /><span>Tarif BPJS ini berlaku sejak sebelum Maret {{ today()->month >= 3 ? today()->year : today()->year - 1 }}. Batas upah Jaminan Pensiun biasanya berubah tiap Maret, jadi cek surat terbaru dari BPJS Ketenagakerjaan.</span></p>
    @endif

    <section class="panel">
        <div class="panel-head">
            <div><h2 class="panel-title">BPJS</h2>@if ($bpjs)<p class="mt-0.5 text-[13px] text-muted">Berlaku sejak {{ $bpjs->effective_from->translatedFormat('j F Y') }}{{ $bpjs->source_reference ? ', '.$bpjs->source_reference : '' }}</p><p class="mt-0.5 text-[13px] font-semibold {{ $bpjs->settings()['scope'] === 'all' ? '' : 'text-amber-ink' }}">Dihitung untuk: {{ mb_strtolower(PayrollRule::SCOPES[$bpjs->settings()['scope']]) }}</p>@endif</div>
            <a class="btn {{ $bpjs ? '' : 'btn-primary' }}" href="{{ route('hris.payroll-rules.create', 'bpjs') }}">{{ $bpjs ? 'Ubah tarif dan cakupan' : 'Isi tarif BPJS' }}</a>
        </div>
        @if ($bpjs)
            @php $p = $bpjs->parameters; @endphp
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Program</th><th class="text-right">Perusahaan</th><th class="text-right">Karyawan</th><th>Dasar upah</th></tr></thead>
                    <tbody>
                        <tr><td class="font-semibold">BPJS Kesehatan</td><td class="num text-right">{{ $pct($p['health_employer']) }}</td><td class="num text-right">{{ $pct($p['health_employee']) }}</td><td class="num">{{ $p['health_floor'] ? $rp($p['health_floor']).' sampai ' : 'Paling tinggi ' }}{{ $rp($p['health_cap']) }}@unless ($p['health_floor'])<span class="block text-amber-ink">Batas terendah (UMP/UMK) belum diisi</span>@endunless</td></tr>
                        <tr><td class="font-semibold">Jaminan Hari Tua (JHT)</td><td class="num text-right">{{ $pct($p['jht_employer']) }}</td><td class="num text-right">{{ $pct($p['jht_employee']) }}</td><td>Tanpa batas</td></tr>
                        <tr><td class="font-semibold">Jaminan Pensiun (JP)</td><td class="num text-right">{{ $pct($p['jp_employer']) }}</td><td class="num text-right">{{ $pct($p['jp_employee']) }}</td><td class="num">Paling tinggi {{ $rp($p['jp_cap']) }}, sampai usia {{ $p['jp_max_age'] }}</td></tr>
                        <tr><td class="font-semibold">Jaminan Kecelakaan Kerja (JKK)</td><td class="num text-right">{{ $pct($p['jkk_employer']) }}</td><td class="text-right text-muted">–</td><td>Tanpa batas, kelompok risiko {{ mb_strtolower(config('payroll.jkk_groups')[number_format($p['jkk_employer'], 2)] ?? 'lain') }}</td></tr>
                        <tr><td class="font-semibold">Jaminan Kematian (JKM)</td><td class="num text-right">{{ $pct($p['jkm_employer']) }}</td><td class="text-right text-muted">–</td><td>Tanpa batas</td></tr>
                    </tbody>
                </table>
            </div>
        @else
            <p class="px-4 py-10 text-center text-[13px] text-muted">Belum diisi. Formulirnya sudah terisi tarif resmi tahun ini, tinggal pilih kelompok risiko JKK perusahaan.</p>
        @endif
    </section>

    <section class="panel mt-4">
        <div class="panel-head">
            <div><h2 class="panel-title">PPh 21</h2>@if ($tax)<p class="mt-0.5 text-[13px] text-muted">Berlaku sejak {{ $tax->effective_from->translatedFormat('j F Y') }}{{ $tax->source_reference ? ', '.$tax->source_reference : '' }}</p><p class="mt-0.5 text-[13px] font-semibold {{ $tax->settings()['scope'] === 'all' ? '' : 'text-amber-ink' }}">Dihitung untuk: {{ mb_strtolower(PayrollRule::SCOPES[$tax->settings()['scope']]) }}. Dibayar: {{ PayrollRule::TAX_BEARERS[$tax->settings()['bearer']] }}.</p>@endif</div>
            <a class="btn {{ $tax ? '' : 'btn-primary' }}" href="{{ route('hris.payroll-rules.create', 'pph21') }}">{{ $tax ? 'Ubah PTKP dan penanggung' : 'Isi PTKP' }}</a>
        </div>
        @if ($tax)
            <div class="grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div class="table-wrap lg:border-r lg:border-line-2">
                    <table class="table">
                        <thead><tr><th>Status</th><th class="text-right">PTKP setahun</th><th>Tarif bulanan</th></tr></thead>
                        <tbody>
                            @foreach (Employee::TAX_STATUSES as $status)
                                <tr><td class="font-semibold">{{ $status }}</td><td class="num text-right">{{ $rp($incomeTax->ptkp($status, $tax->parameters)) }}</td><td>TER {{ $incomeTax->category($status) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="grid content-start gap-3 p-4 text-[13px] leading-relaxed">
                    <div>
                        <h3 class="font-bold">Januari sampai November</h3>
                        <p class="mt-1 text-muted">Penghasilan kotor bulan itu dikali tarif TER menurut status pajak.</p>
                    </div>
                    <div>
                        <h3 class="font-bold">Desember, atau bulan terakhir bekerja</h3>
                        <p class="mt-1 text-muted">Dihitung setahun: penghasilan kotor dikurangi biaya jabatan {{ $pct($tax->parameters['job_expense_rate']) }} (paling banyak {{ $rp($tax->parameters['job_expense_cap']) }} per bulan), iuran JHT dan JP karyawan, lalu PTKP. Hasilnya dikenai tarif Pasal 17, dikurangi pajak yang sudah dipotong. Bila lebih potong, selisihnya dikembalikan di gaji bulan itu.</p>
                    </div>
                    <div>
                        <h3 class="font-bold">Karyawan harian dan magang</h3>
                        <p class="mt-1 text-muted">Harian memakai TER setiap bulan termasuk Desember. Magang langsung memakai tarif Pasal 17 dari penghasilan kotor.</p>
                    </div>
                </div>
            </div>
            <details class="border-t border-line-2">
                <summary class="flex items-center gap-2 px-4 py-3.5 text-[13px] font-semibold hover:bg-mist">Tabel tarif TER dan Pasal 17 <x-icon name="down" class="size-4 text-muted" /></summary>
                <div class="grid gap-x-8 gap-y-6 border-t border-line-2 p-4 md:grid-cols-2 xl:grid-cols-4">
                    @foreach (config('payroll.ter') as $category => $rows)
                        @include('hris::payroll._rates', ['heading' => 'TER '.$category, 'note' => collect(config('payroll.ter_categories'))->filter(fn ($value) => $value === $category)->keys()->join(', ').', per bulan', 'rows' => $rows])
                    @endforeach
                    @include('hris::payroll._rates', ['heading' => 'Pasal 17', 'note' => 'Penghasilan kena pajak setahun', 'rows' => config('payroll.article_17')])
                </div>
            </details>
        @else
            <p class="px-4 py-10 text-center text-[13px] text-muted">Belum diisi. Formulirnya sudah terisi PTKP yang berlaku sekarang.</p>
        @endif
    </section>

    @if ($versions->flatten()->count() > 0)
        <section class="panel mt-4">
            <div class="panel-head"><h2 class="panel-title">Riwayat tarif</h2></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Berlaku mulai</th><th>Jenis</th><th>Dasar aturan</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                    <tbody>
                        @foreach ($versions->flatten()->sortByDesc('effective_from') as $version)
                            <tr>
                                <td class="num whitespace-nowrap">{{ $version->effective_from->translatedFormat('j F Y') }}@if ($version->is($current[$version->rule_type])) <b class="ml-1 text-ok">Dipakai</b>@endif</td>
                                <td class="whitespace-nowrap">{{ App\Models\PayrollRule::TYPES[$version->rule_type] }}</td>
                                <td class="text-muted">{{ $version->source_reference ?: '–' }}</td>
                                <td class="text-right whitespace-nowrap">@if ($version->isUsed())<span class="text-muted">Terkunci, sudah dipakai</span>@else<a class="link" href="{{ route('hris.payroll-rules.create', ['type' => $version->rule_type, 'version' => $version->id]) }}">Perbaiki</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.app>
