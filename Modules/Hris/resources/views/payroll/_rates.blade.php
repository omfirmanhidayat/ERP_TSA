<div>
    <h3 class="text-[13px] font-bold">{{ $heading }}</h3>
    <p class="text-xs text-muted">{{ $note }}</p>
    <table class="num mt-2 w-full text-xs">
        <tbody>
            @foreach ($rows as [$limit, $rate])
                <tr class="border-b border-line-2"><td class="py-1">{{ $limit ? 'sampai '.number_format($limit, 0, ',', '.') : 'di atasnya' }}</td><td class="py-1 text-right font-semibold">{{ str_replace('.', ',', (string) $rate) }}%</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
