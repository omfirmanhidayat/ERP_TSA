@php
    $isBpjs = $type === 'bpjs';
    $groups = collect(config('payroll.jkk_groups'))->map(fn ($label, $rate) => $label.' ('.str_replace('.', ',', $rate).'%)');
@endphp
<x-layouts.app :title="$isBpjs ? 'Ubah tarif BPJS' : 'Ubah PTKP dan PPh 21'">
    <x-page-head :title="$isBpjs ? 'Ubah tarif BPJS' : 'Ubah PTKP dan PPh 21'" :back="route('hris.payroll-rules.index')" back-label="BPJS & PPh 21" />

    <form method="POST" action="{{ route('hris.payroll-rules.store', $type) }}" class="panel max-w-4xl divide-y divide-line-2">
        @csrf
        <section class="form-section">
            <div><h2 class="panel-title">Masa berlaku</h2><p class="mt-1 text-[13px] text-muted">Berlaku sampai ada tarif baru. Gaji bulan sebelumnya tetap memakai tarif lama.</p></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="effective_from" label="Berlaku mulai"><x-input name="effective_from" type="date" :value="$effectiveFrom" required /></x-field>
                <x-field name="source_reference" label="Dasar aturan" optional><x-input name="source_reference" :value="$source" maxlength="255" /></x-field>
            </div>
        </section>

        <section class="form-section">
            <div><h2 class="panel-title">Dipakai untuk</h2><p class="mt-1 text-[13px] text-muted">Tanggal lulus probation diisi di data karyawan atau di Komponen gaji › Per karyawan. Karyawan yang tanggalnya belum diisi dianggap belum lulus.</p></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-field name="scope" :label="$isBpjs ? 'BPJS dihitung untuk' : 'PPh 21 dihitung untuk'"><x-select name="scope" :options="App\Models\PayrollRule::SCOPES" :value="$values['scope']" required /></x-field>
                @unless ($isBpjs)
                    <x-field name="bearer" label="PPh 21 dibayar oleh" hint="Bagian perusahaan tidak mengurangi gaji dan tercatat sebagai biaya perusahaan."><x-select name="bearer" :options="App\Models\PayrollRule::TAX_BEARERS" :value="$values['bearer']" required /></x-field>
                @endunless
            </div>
        </section>

        @if ($isBpjs)
            <section class="form-section">
                <div><h2 class="panel-title">BPJS Kesehatan</h2><p class="mt-1 text-[13px] text-muted">Dihitung dari gaji pokok dan tunjangan tetap.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="health_employer" label="Dibayar perusahaan"><x-percent name="health_employer" :value="$values['health_employer']" /></x-field>
                    <x-field name="health_employee" label="Dipotong dari karyawan"><x-percent name="health_employee" :value="$values['health_employee']" /></x-field>
                    <x-field name="health_cap" label="Batas upah tertinggi"><x-money name="health_cap" :value="$values['health_cap']" required /></x-field>
                    <x-field name="health_floor" label="Batas upah terendah" optional hint="Isi UMP atau UMK tempat perusahaan terdaftar."><x-money name="health_floor" :value="$values['health_floor']" /></x-field>
                </div>
            </section>
            <section class="form-section">
                <div><h2 class="panel-title">Jaminan Hari Tua</h2><p class="mt-1 text-[13px] text-muted">Tanpa batas upah.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="jht_employer" label="Dibayar perusahaan"><x-percent name="jht_employer" :value="$values['jht_employer']" /></x-field>
                    <x-field name="jht_employee" label="Dipotong dari karyawan"><x-percent name="jht_employee" :value="$values['jht_employee']" /></x-field>
                </div>
            </section>
            <section class="form-section">
                <div><h2 class="panel-title">Jaminan Pensiun</h2><p class="mt-1 text-[13px] text-muted">Batas upahnya disesuaikan BPJS Ketenagakerjaan setiap Maret.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="jp_employer" label="Dibayar perusahaan"><x-percent name="jp_employer" :value="$values['jp_employer']" /></x-field>
                    <x-field name="jp_employee" label="Dipotong dari karyawan"><x-percent name="jp_employee" :value="$values['jp_employee']" /></x-field>
                    <x-field name="jp_cap" label="Batas upah tertinggi"><x-money name="jp_cap" :value="$values['jp_cap']" required /></x-field>
                    <x-field name="jp_max_age" label="Usia pensiun" hint="Iuran berhenti saat karyawan mencapai usia ini."><x-input name="jp_max_age" type="number" min="50" max="70" :value="$values['jp_max_age']" required /></x-field>
                </div>
            </section>
            <section class="form-section">
                <div><h2 class="panel-title">Kecelakaan kerja dan kematian</h2><p class="mt-1 text-[13px] text-muted">Seluruhnya dibayar perusahaan.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="jkk_employer" label="Kelompok risiko JKK" hint="Lihat sertifikat kepesertaan BPJS Ketenagakerjaan perusahaan."><x-select name="jkk_employer" :options="$groups" :value="$values['jkk_employer']" empty="Pilih kelompok risiko" required /></x-field>
                    <x-field name="jkm_employer" label="Jaminan Kematian"><x-percent name="jkm_employer" :value="$values['jkm_employer']" /></x-field>
                </div>
            </section>
        @else
            <section class="form-section">
                <div><h2 class="panel-title">PTKP setahun</h2><p class="mt-1 text-[13px] text-muted">Penghasilan yang tidak kena pajak. Tanggungan dihitung paling banyak 3 orang.</p></div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-field name="ptkp_self" label="Diri sendiri"><x-money name="ptkp_self" :value="$values['ptkp_self']" required /></x-field>
                    <x-field name="ptkp_married" label="Tambahan bila kawin"><x-money name="ptkp_married" :value="$values['ptkp_married']" required /></x-field>
                    <x-field name="ptkp_dependent" label="Tambahan per tanggungan"><x-money name="ptkp_dependent" :value="$values['ptkp_dependent']" required /></x-field>
                </div>
            </section>
            <section class="form-section">
                <div><h2 class="panel-title">Biaya jabatan</h2><p class="mt-1 text-[13px] text-muted">Pengurang penghasilan pada perhitungan setahun.</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-field name="job_expense_rate" label="Dari penghasilan kotor"><x-percent name="job_expense_rate" :value="$values['job_expense_rate']" /></x-field>
                    <x-field name="job_expense_cap" label="Paling banyak per bulan"><x-money name="job_expense_cap" :value="$values['job_expense_cap']" required /></x-field>
                </div>
            </section>
        @endif
        <div class="flex justify-end gap-2 px-4 py-3 lg:px-6"><a class="btn" href="{{ route('hris.payroll-rules.index') }}">Batal</a><button class="btn btn-primary">Simpan tarif</button></div>
    </form>
</x-layouts.app>
