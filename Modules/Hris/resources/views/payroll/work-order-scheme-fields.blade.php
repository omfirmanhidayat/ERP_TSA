<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <x-field name="bonus_mode" label="Perhitungan bonus">
        <x-select name="bonus_mode" :options="$modes" :value="$woRules['bonus_mode'] ?? 'tier'" />
    </x-field>
    <x-field name="use_tier_base" label="Aturan gaji pokok">
        <x-select name="use_tier_base" :options="[0 => 'Ikuti pengaturan gaji karyawan', 1 => 'Pakai gaji pokok tier']" :value="(int) (($woRules['use_tier_base'] ?? null) ?? false)" />
    </x-field>
    <div data-wo-flat>
        <x-field name="flat_fee" label="Tarif tetap per WO">
            <x-money name="flat_fee" :value="($woRules['flat_fee'] ?? null)" required />
        </x-field>
    </div>
    <x-field name="vendor_rate" label="Harga vendor / WO" optional>
        <x-money name="vendor_rate" :value="$vendorRate ?? ($woRules['vendor_rate'] ?? null)" />
    </x-field>
</div>

<div data-wo-tiers>
    <fieldset class="overflow-hidden rounded-lg border border-line-2 bg-mist/40">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-2 bg-surface/70 px-4 py-2.5">
            <div>
                <legend class="text-sm font-semibold">Pengaturan tier ambang WO</legend>
                <p class="text-xs text-muted">Ambang tertinggi yang tercapai berlaku untuk seluruh WO karyawan pada periode ini.</p>
            </div>
            <button type="button" class="btn" data-wo-add><x-icon name="plus" class="size-4" /> Tambah tier</button>
        </div>
        <div class="divide-y divide-line-2" data-wo-tier-list>
            @foreach ($tiers as $index => $tier)
                @include('hris::payroll.work-order-tier', ['tier' => is_array($tier) ? $tier : [], 'index' => $index, 'first' => $loop->first])
            @endforeach
        </div>
        <template data-wo-tier-template>
            @include('hris::payroll.work-order-tier', ['tier' => [], 'index' => 0, 'first' => false])
        </template>
    </fieldset>
</div>
