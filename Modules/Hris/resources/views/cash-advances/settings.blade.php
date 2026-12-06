@php
    use App\Services\CashAdvancePolicy;
    $installments = (bool) old('_token') ? (bool) old('allow_installments') : (bool) $settings->allow_installments;
@endphp
<x-layouts.app title="Aturan kasbon">
    <x-page-head title="Aturan kasbon" :back="route('hris.cash-advances.index')" back-label="Kasbon" meta="Berlaku untuk pengajuan berikutnya. Kasbon yang sudah diajukan tetap memakai aturan saat diajukan." />

    <form method="POST" action="{{ route('hris.cash-advances.settings.save') }}" class="grid max-w-4xl gap-3">
        @csrf
        @method('PUT')
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Plafon</h2></div>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <fieldset class="sm:col-span-2">
                    <legend class="label">Dasar plafon</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach (CashAdvancePolicy::BASES as $key => [$label, $explain])
                            <label class="flex cursor-pointer gap-3 rounded-md border border-line p-3 has-checked:border-fiber has-checked:bg-fiber-soft">
                                <input type="radio" name="limit_basis" value="{{ $key }}" class="mt-0.5" @checked(old('limit_basis', $settings->limit_basis) === $key)>
                                <span><b class="block text-[13px]">{{ $label }}</b><span class="text-xs text-muted">{{ $explain }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <x-field name="limit_percent" label="Batas dari dasar plafon" hint="100% berarti seluruh gaji pokok yang sudah dijalani bisa dipinjam.">
                    <div class="relative"><x-input name="limit_percent" type="number" min="1" max="100" step="0.5" :value="(float) $settings->limit_percent" required class="pr-8" /><span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted">%</span></div>
                </x-field>
                <x-field name="minimum_amount" label="Kasbon paling sedikit"><x-money name="minimum_amount" :value="$settings->minimum_amount" required /></x-field>
                <p class="rounded-md bg-mist px-3 py-2 text-[13px] text-muted sm:col-span-2">Contoh prorata: gaji pokok Rp 6.000.000, sudah 10 dari 25 hari kerja, batas 100%. Plafon Rp 2.400.000, dikurangi kasbon lain yang belum terpotong.</p>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Biaya dan potongan</h2></div>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <x-field name="admin_fee_percent" label="Biaya administrasi" hint="Dipotong saat kasbon dicairkan. Kasbon Rp 500.000 dengan biaya 10% ditransfer Rp 450.000.">
                    <div class="relative"><x-input name="admin_fee_percent" type="number" min="0" max="50" step="0.5" :value="(float) $settings->admin_fee_percent" required class="pr-8" /><span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted">%</span></div>
                </x-field>
                <div>
                    <p class="label">Cara potong gaji</p>
                    <label class="flex items-center gap-2.5 text-[13px]"><input type="hidden" name="allow_installments" value="0"><input type="checkbox" class="check" name="allow_installments" value="1" data-toggle-target="installments" @checked($installments)> Boleh diangsur</label>
                    <p class="hint">Jika tidak dicentang, seluruh kasbon dipotong dari gaji bulan berjalan.</p>
                </div>
                <x-field name="max_installments" label="Angsuran paling banyak" id="installments" :class="$installments ? null : 'hidden'">
                    <div class="relative"><x-input name="max_installments" type="number" min="2" max="24" :value="$settings->allow_installments ? $settings->max_installments : 3" class="pr-14" /><span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted">kali</span></div>
                </x-field>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Syarat dan ketentuan</h2></div>
            <div class="p-4">
                <x-field name="terms" label="Teks yang dibaca dan ditandatangani karyawan" hint="Tampil di aplikasi dan di bukti kasbon yang dicetak.">
                    <textarea id="terms" name="terms" rows="10" maxlength="5000" required class="input leading-relaxed">{{ old('terms', $settings->terms) }}</textarea>
                </x-field>
            </div>
        </section>
        <div class="flex justify-end"><button class="btn btn-primary">Simpan aturan</button></div>
    </form>
</x-layouts.app>
