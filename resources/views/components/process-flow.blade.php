@props(['lanes', 'steps'])
@php
    $rows = array_flip(array_keys($lanes));
    $last = count($steps) - 1;
@endphp
{{-- Layar lebar: jalur per peran --}}
<div class="hidden overflow-x-auto lg:block">
    <div class="relative grid min-w-fit pr-4" style="grid-template-columns: 7.25rem {{ $last > 0 ? 'repeat('.$last.', minmax(14rem, 1fr) 1.5rem) ' : '' }}minmax(14rem, 1fr); grid-template-rows: repeat({{ count($lanes) }}, 14.5rem)">
        @foreach ($lanes as $key => $label)
            <div class="{{ $loop->last ? '' : 'border-b border-line-2' }} {{ $loop->even ? 'bg-mist/50' : '' }}" style="grid-column: 1 / -1; grid-row: {{ $rows[$key] + 1 }}"></div>
            <div class="flex items-center border-r border-line-2 pr-2 pl-5 text-[13px] font-bold" style="grid-column: 1; grid-row: {{ $rows[$key] + 1 }}">{{ $label }}</div>
        @endforeach
        @foreach ($steps as $index => $step)
            @php $row = $rows[$step['lane']]; @endphp
            <div class="relative z-10 my-3 flex flex-col self-center rounded-md border border-line bg-surface p-3 text-[13px] leading-snug {{ $index === 0 ? "ml-3" : "" }}" style="grid-column: {{ $index * 2 + 2 }}; grid-row: {{ $row + 1 }}">
                <p class="font-bold"><span class="num text-fiber">{{ $index + 1 }}.</span> {{ $step['title'] }}</p>
                <p class="mt-1 text-xs text-muted">{{ $step['text'] }}</p>
                @if ($step['link'] ?? null)<a class="link mt-1.5 text-xs" href="{{ $step['link'][1] }}">{{ $step['link'][0] }}@if ($step['count'] ?? 0) <span class="num ml-1 rounded bg-amber px-1.5 font-bold text-navy">{{ $step['count'] }}</span>@endif</a>@endif
            </div>
            @if ($index < $last)
                @php
                    $next = $rows[$steps[$index + 1]['lane']];
                    $down = $next > $row;
                @endphp
                <div class="relative my-[7.25rem]" style="grid-column: {{ $index * 2 + 3 }}; grid-row: {{ min($row, $next) + 1 }} / {{ max($row, $next) + 2 }}" aria-hidden="true">
                    @if ($row === $next)
                        <span class="absolute inset-x-0 top-0 h-px bg-navy-2"></span>
                    @else
                        <span class="absolute inset-y-0 left-0 w-1/2 border-r border-navy-2 {{ $down ? 'border-t' : 'border-b' }}"></span>
                        <span class="absolute inset-y-0 right-0 w-1/2 border-navy-2 {{ $down ? 'border-b' : 'border-t' }}"></span>
                    @endif
                    <span class="absolute -right-px size-0 border-y-4 border-l-[6px] border-y-transparent border-l-navy-2 {{ $down ? '-bottom-1' : '-top-1' }}"></span>
                </div>
            @endif
        @endforeach
    </div>
</div>
{{-- Layar sempit: urutan ke bawah --}}
<ol class="px-4 py-3 lg:hidden">
    @foreach ($steps as $index => $step)
        <li class="relative flex gap-3 pb-5 text-[13px] last:pb-0">
            @if ($index < $last)<span class="absolute top-6 bottom-0 left-3 w-px bg-line"></span>@endif
            <span class="num flex size-6 shrink-0 items-center justify-center rounded-full bg-navy text-xs font-bold text-white">{{ $index + 1 }}</span>
            <div class="min-w-0"><p class="text-xs font-semibold text-fiber">{{ $lanes[$step['lane']] }}</p><p class="font-bold">{{ $step['title'] }}</p><p class="mt-0.5 text-muted">{{ $step['text'] }}</p>@if ($step['link'] ?? null)<a class="link mt-1 inline-block" href="{{ $step['link'][1] }}">{{ $step['link'][0] }}{{ ($step['count'] ?? 0) ? ' ('.$step['count'].')' : '' }}</a>@endif</div>
        </li>
    @endforeach
</ol>
