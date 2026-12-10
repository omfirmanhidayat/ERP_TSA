@php
    $limit = \App\Http\Controllers\AccountingController::JOURNAL_MAX_LINES;
    $oldRows = old('lines');
    $rowCount = is_array($oldRows) ? max(2, min($limit, count($oldRows))) : 2;
@endphp

<section class="panel min-w-0 self-start" data-journal-lines data-limit="{{ $limit }}">
    <div class="panel-head flex-wrap gap-2">
        <h2 class="panel-title">Baris jurnal</h2>
        <div class="flex w-full min-w-0 max-w-full flex-wrap items-center gap-2 sm:w-auto">
            <span class="num text-xs text-muted" data-journal-count>{{ $rowCount }} dari {{ $limit }} baris</span>
            <button class="btn" type="button" data-journal-add @disabled($rowCount >= $limit)><x-icon name="plus" class="size-4" />Tambah baris</button>
        </div>
    </div>
    @error('lines')<p class="error px-4 pt-2">{{ $message }}</p>@enderror
    <div class="grid grid-cols-1 gap-2 p-4 md:max-h-[38rem] md:overflow-y-auto" data-journal-rows>
        @for ($index = 0; $index < $rowCount; $index++)
            @include('accounting::journal-row', ['index' => $index, 'choices' => $postedAccounts])
        @endfor
    </div>
    <template data-journal-template>
        @include('accounting::journal-row', ['index' => 0, 'choices' => $postedAccounts, 'emptyRow' => true])
    </template>
    <dl class="grid gap-3 border-t border-line-2 bg-mist px-4 py-3 text-sm sm:grid-cols-3" aria-live="polite">
        <div><dt class="text-muted">Total debit</dt><dd class="num font-semibold" data-journal-total="debit">Rp 0</dd></div>
        <div><dt class="text-muted">Total kredit</dt><dd class="num font-semibold" data-journal-total="credit">Rp 0</dd></div>
        <div><dt class="text-muted">Selisih debit dan kredit</dt><dd class="num font-semibold" data-journal-difference>Rp 0</dd></div>
    </dl>
</section>
