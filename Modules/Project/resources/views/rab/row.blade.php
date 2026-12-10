@php
    $value = fn ($key) => is_scalar($entry[$key] ?? null) ? $entry[$key] : null;
@endphp
<fieldset class="min-w-0 rounded-lg border border-line-2 p-3" data-rab-row>
    <div class="mb-2 flex items-center justify-between gap-2">
        <span class="text-sm font-semibold" data-rab-number>Komponen {{ $index + 1 }}</span>
        <button class="btn-icon" type="button" data-rab-remove aria-label="Hapus komponen"><x-icon name="trash" class="size-4" /></button>
    </div>
    <div class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <x-field :name="'items['.$index.'][category]'" label="Kelompok biaya">
            <x-select :name="'items['.$index.'][category]'" :value="$value('category')" :options="\App\Services\ProjectRab::CATEGORIES" empty="Pilih kelompok" required data-rab-field="category" />
        </x-field>
        <x-field :name="'items['.$index.'][description]'" label="Uraian">
            <input name="items[{{ $index }}][description]" id="items[{{ $index }}][description]" class="input" value="{{ $value('description') }}" maxlength="160" required data-rab-field="description">
        </x-field>
        <x-field :name="'items['.$index.'][account_id]'" label="Akun beban" optional>
            <x-select :name="'items['.$index.'][account_id]'" :value="$value('account_id')" :options="$choices" empty="Tanpa akun" class="max-w-full" data-rab-field="account_id" />
        </x-field>
        <div class="grid min-w-0 grid-cols-2 gap-2">
            <x-field :name="'items['.$index.'][quantity]'" label="Volume">
                <input name="items[{{ $index }}][quantity]" id="items[{{ $index }}][quantity]" class="input num" value="{{ $value('quantity') }}" inputmode="decimal" maxlength="10" placeholder="0,000" required data-rab-field="quantity">
            </x-field>
            <x-field :name="'items['.$index.'][unit]'" label="Satuan">
                <input name="items[{{ $index }}][unit]" id="items[{{ $index }}][unit]" class="input" value="{{ $value('unit') }}" maxlength="24" placeholder="meter, hari" required data-rab-field="unit">
            </x-field>
        </div>
        <x-field :name="'items['.$index.'][unit_price]'" label="Harga satuan">
            <x-money :name="'items['.$index.'][unit_price]'" :value="$value('unit_price')" maxlength="14" required data-rab-field="unit_price" />
        </x-field>
        <div class="self-end pb-2">
            <span class="block text-xs text-muted">Jumlah</span><output class="num font-semibold" data-rab-subtotal></output>
        </div>
    </div>
</fieldset>
