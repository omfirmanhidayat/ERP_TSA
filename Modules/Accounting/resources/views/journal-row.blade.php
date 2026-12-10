<div data-journal-row class="grid grid-cols-2 items-start gap-2 rounded-md border border-line-2 bg-surface p-2.5 sm:grid-cols-[1.75rem_minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_2.25rem]">
    <span class="num col-start-1 text-sm text-muted sm:col-auto sm:pt-7" data-journal-number>{{ $index + 1 }}</span>

    <div class="col-span-2 row-start-2 min-w-0 sm:col-auto sm:row-auto">
        <label class="label" for="journal-{{ $index }}-account" data-journal-label="account">Akun jurnal</label>
        <select class="input" id="journal-{{ $index }}-account" name="lines[{{ $index }}][account]" data-journal-field="account" @required($index < 2 && empty($emptyRow))>
            <option value="">Pilih akun</option>
            @foreach ($choices as $choice)
                <option value="{{ $choice->id }}" @selected(empty($emptyRow) && (int) old("lines.$index.account") === (int) $choice->id)>{{ $choice->code }} · {{ $choice->name }}</option>
            @endforeach
        </select>
        @if (empty($emptyRow))
            @error("lines.$index.account")<p class="error">{{ $message }}</p>@enderror
        @endif
    </div>

    @foreach (['debit' => 'Debit (Rp)', 'credit' => 'Kredit (Rp)'] as $amount => $label)
        <div class="min-w-0">
            <label class="label" for="journal-{{ $index }}-{{ $amount }}" data-journal-label="{{ $amount }}">{{ $label }}</label>
            <x-money :id="'journal-'.$index.'-'.$amount" :name="'lines['.$index.']['.$amount.']'" :data-journal-field="$amount" class="text-right" maxlength="15" />
            @if (empty($emptyRow))
                @error("lines.$index.$amount")<p class="error">{{ $message }}</p>@enderror
            @endif
        </div>
    @endforeach
    <button class="btn-icon col-start-2 row-start-1 ml-auto sm:col-auto sm:row-auto sm:mt-5" type="button" aria-label="Hapus baris {{ $index + 1 }}" data-journal-remove><x-icon name="trash" class="size-4" /></button>
</div>
