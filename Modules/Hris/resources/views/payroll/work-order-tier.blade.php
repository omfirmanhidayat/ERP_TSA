<div data-wo-tier class="grid items-start gap-3 px-4 py-3 sm:grid-cols-[5.5rem_minmax(0,1fr)_2.5rem]">
    <div class="flex items-center justify-between pt-1 sm:pt-7">
        <strong data-wo-tier-title class="inline-flex rounded-full bg-pill px-2.5 py-1 text-xs font-semibold">Tier {{ $index + 1 }}</strong>
    </div>
    <div class="grid gap-3 sm:grid-cols-3">
        <div>
            <x-field :name="'tiers.'.$index.'.min'" :input-id="'wo-tier-min-'.$index" label="Mulai dari (≥ WO)">
                <input id="wo-tier-min-{{ $index }}" type="number" class="input num" name="tiers[{{ $index }}][min]"
                       data-wo-field="min" value="{{ $first ? 0 : (is_scalar($tier['min'] ?? null) ? $tier['min'] : '') }}"
                       min="{{ $first ? 0 : 1 }}" max="{{ $first ? 0 : 100000 }}" @readonly($first) required>
            </x-field>
        </div>
        <div data-wo-tier-base>
            <x-field :name="'tiers.'.$index.'.base'" :input-id="'wo-tier-base-'.$index" label="Gaji pokok tier">
                <x-money :name="'tiers['.$index.'][base]'" id="wo-tier-base-{{ $index }}" :value="is_scalar($tier['base'] ?? null) ? $tier['base'] : null" data-wo-field="base" required />
            </x-field>
        </div>
        <div data-wo-tier-fee>
            <x-field :name="'tiers.'.$index.'.fee'" :input-id="'wo-tier-fee-'.$index" label="Bonus per WO">
                <x-money :name="'tiers['.$index.'][fee]'" id="wo-tier-fee-{{ $index }}" :value="is_scalar($tier['fee'] ?? null) ? $tier['fee'] : null" data-wo-field="fee" required />
            </x-field>
        </div>
    </div>
    <div class="flex justify-end sm:pt-6">
        <button type="button" class="btn btn-icon text-danger" data-wo-remove aria-label="Hapus Tier {{ $index + 1 }}" @disabled($first)>
            <x-icon name="trash" />
        </button>
    </div>
</div>
