<div {{ $attributes->merge(['class' => 'inline-flex rounded-lg border border-line-2 bg-mist p-0.5']) }} role="group" aria-label="Tampilan" data-theme-switch>
    @foreach (['light' => ['sun', 'Terang'], 'dark' => ['moon', 'Gelap'], 'system' => ['monitor', 'Ikuti perangkat']] as $choice => [$icon, $label])
        <button type="button" data-theme-set="{{ $choice }}" aria-pressed="false" title="{{ $label }}" class="flex h-7 flex-1 items-center justify-center gap-1.5 rounded-md px-2 text-xs font-semibold text-muted hover:text-ink aria-pressed:bg-surface aria-pressed:text-ink aria-pressed:shadow-sm">
            <x-icon :name="$icon" class="size-4" /><span @class(['sr-only' => $attributes->has('compact')])>{{ $choice === 'system' ? 'Otomatis' : $label }}</span>
        </button>
    @endforeach
</div>
