@php
    $value = fn ($key) => is_scalar($entry[$key] ?? null) ? $entry[$key] : null;
@endphp
<fieldset class="min-w-0 rounded-lg border border-line-2 bg-mist/35 p-3.5" data-rab-row>
    <div class="mb-2.5 flex items-center justify-between gap-2">
        <span class="pill font-semibold" data-rab-number>Komponen {{ $index + 1 }}</span>
        <div class="flex items-center gap-3">
            <span class="text-xs text-muted">Subtotal: <output class="num font-semibold text-ink" data-rab-subtotal></output></span>
            <button class="btn-icon" type="button" data-rab-remove aria-label="Hapus komponen"><x-icon name="trash" class="size-4" /></button>
        </div>
    </div>
    <div class="grid min-w-0 grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-12">
        <x-field :name="'items['.$index.'][category]'" label="Kelompok biaya" class="lg:col-span-2">
            <x-select :name="'items['.$index.'][category]'" :value="$value('category')" :options="\App\Services\ProjectRab::CATEGORIES" empty="Pilih kelompok" required data-rab-field="category" />
        </x-field>
        <x-field :name="'items['.$index.'][description]'" label="Uraian" class="lg:col-span-3">
            <input name="items[{{ $index }}][description]" id="items[{{ $index }}][description]" class="input" value="{{ $value('description') }}" maxlength="160" placeholder="Kabel dropcore, jasa tarik..." required data-rab-field="description">
        </x-field>
        <x-field :name="'items['.$index.'][account_id]'" label="Akun beban" optional class="lg:col-span-3">
            <x-select :name="'items['.$index.'][account_id]'" :value="$value('account_id')" :options="$choices" empty="Tanpa akun" class="max-w-full" data-rab-field="account_id" />
        </x-field>
        <x-field :name="'items['.$index.'][quantity]'" label="Volume" class="lg:col-span-1">
            <input name="items[{{ $index }}][quantity]" id="items[{{ $index }}][quantity]" class="input num" value="{{ $value('quantity') }}" inputmode="decimal" maxlength="10" placeholder="0,000" required data-rab-field="quantity">
        </x-field>
        <x-field :name="'items['.$index.'][unit]'" label="Satuan" class="lg:col-span-1">
            <input name="items[{{ $index }}][unit]" id="items[{{ $index }}][unit]" class="input" value="{{ $value('unit') }}" maxlength="24" placeholder="meter" required data-rab-field="unit">
        </x-field>
        <x-field :name="'items['.$index.'][unit_price]'" label="Harga satuan" class="lg:col-span-2">
            <x-money :name="'items['.$index.'][unit_price]'" :value="$value('unit_price')" maxlength="14" required data-rab-field="unit_price" />
        </x-field>
        @if ($inventoryItems->isNotEmpty())
            <x-field :name="'items['.$index.'][inventory_item_id]'" label="Barang Inventory" optional class="sm:col-span-2 lg:col-span-6" hint="Tautkan baris material ke barang agar pemakaian bisa dibandingkan dengan BOQ. Volume diisi dalam satuan dasar barang.">
                <select name="items[{{ $index }}][inventory_item_id]" id="items[{{ $index }}][inventory_item_id]" class="input" data-rab-field="inventory_item_id">
                    <option value="">Tidak ditautkan</option>
                    @foreach ($inventoryItems as $inventoryItem)
                        <option value="{{ $inventoryItem->id }}" data-name="{{ $inventoryItem->name }}" data-unit="{{ $inventoryItem->unit }}" @selected((string) $value('inventory_item_id') === (string) $inventoryItem->id)>{{ $inventoryItem->code }} · {{ $inventoryItem->name }}</option>
                    @endforeach
                </select>
            </x-field>
        @endif
    </div>
</fieldset>
