@php
    use App\Models\AssetCategory;
    $rupiah = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
    $total = $preview->sum('amount');
    $canDecide = auth()->user()->can('asset.depreciation.post');
    $byCategory = $preview->groupBy(fn ($row) => $row['asset']->item->category->name)->map(fn ($rows) => $rows->sum('amount'))->sortDesc();
@endphp
<x-layouts.app title="Depresiasi">
    <x-page-head title="Depresiasi" meta="Penyusutan dicatat per bulan secara berurutan. Garis lurus membagi rata nilai yang disusutkan sepanjang umur manfaat; saldo menurun memakai dua kali tarif garis lurus dari nilai buku.">
        @if ($latest)<span class="text-[13px] text-muted">Terakhir dicatat: <b class="text-ink">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $latest->period_code)->translatedFormat('F Y') }}</b></span>@endif
    </x-page-head>

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Rincian {{ $month->translatedFormat('F Y') }}</h2>
                <x-month-nav :month="$month" route="asset.depreciation" />
            </div>
            <div class="flex flex-wrap items-center gap-x-8 gap-y-3 border-b border-line-2 px-4 py-3">
                <p><span class="block text-xs text-muted">Aset yang disusutkan</span><b class="num text-lg">{{ $preview->count() }}</b></p>
                <p><span class="block text-xs text-muted">Beban penyusutan</span><b class="num text-lg">{{ $rupiah($total) }}</b></p>
                <div class="ml-auto">
                    @if ($canPost && $canDecide && $preview->isNotEmpty())
                        <form method="POST" action="{{ route('asset.depreciation.store') }}" data-confirm="Catat depresiasi {{ $month->translatedFormat('F Y') }} untuk {{ $preview->count() }} aset?" data-confirm-button="Catat depresiasi">
                            @csrf<input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                            <button class="btn btn-primary"><x-icon name="check" class="size-4" />Catat depresiasi {{ $month->translatedFormat('F Y') }}</button>
                        </form>
                    @elseif ($month->lt($next))
                        <p class="text-[13px] text-muted">Bulan ini sudah dicatat.</p>
                    @elseif ($month->gt($next))
                        <p class="text-[13px] text-amber-ink">Catat dulu {{ $next->translatedFormat('F Y') }}. <a class="link" href="{{ route('asset.depreciation', ['month' => $next->format('Y-m')]) }}">Buka</a></p>
                    @elseif (! $canDecide)
                        <p class="text-[13px] text-muted">Pencatatan depresiasi dilakukan oleh Finance.</p>
                    @endif
                </div>
            </div>
            @if ($byCategory->count() > 1)
                <ul class="flex flex-wrap gap-x-5 gap-y-1 border-b border-line-2 px-4 py-2 text-xs text-muted">
                    @foreach ($byCategory as $name => $amount)<li>{{ $name }} <b class="num text-ink">{{ $rupiah($amount) }}</b></li>@endforeach
                </ul>
            @endif
            <div class="table-wrap max-h-[36rem] overflow-y-auto">
                <table class="table">
                    <thead class="sticky top-0 z-10 bg-surface"><tr><th>Aset</th><th>Metode</th><th class="text-right">Harga perolehan</th><th class="text-right">Akumulasi sebelum</th><th class="text-right">Bulan ini</th><th class="text-right">Nilai buku setelah</th></tr></thead>
                    <tbody>
                        @forelse ($preview as ['asset' => $asset, 'amount' => $amount])
                            <tr>
                                <td class="min-w-52"><a class="num font-semibold hover:underline" href="{{ route('asset.assets.show', $asset) }}">{{ $asset->asset_tag }}</a> {{ $asset->item->name }}<span class="block text-xs text-muted">{{ $asset->item->category->name }}, {{ $asset->branch->name }}</span></td>
                                <td class="whitespace-nowrap">{{ AssetCategory::METHODS[$asset->depreciation_method] }}<span class="num block text-xs text-muted">{{ $asset->useful_life_months }} bulan</span></td>
                                <td class="num text-right whitespace-nowrap">{{ $rupiah($asset->acquisition_cost) }}</td>
                                <td class="num text-right whitespace-nowrap text-muted">{{ $rupiah($asset->accumulated_depreciation) }}</td>
                                <td class="num text-right font-semibold whitespace-nowrap">{{ $rupiah($amount) }}</td>
                                <td class="num text-right whitespace-nowrap">{{ $rupiah($asset->bookValue() - $amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-12! text-center text-muted">{{ $month->lt($next) ? 'Depresiasi bulan ini sudah dicatat. Lihat dokumennya di riwayat.' : 'Tidak ada aset yang perlu disusutkan bulan ini.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel self-start">
            <div class="panel-head"><h2 class="panel-title">Riwayat pencatatan</h2></div>
            @if ($runs->isEmpty())
                <p class="px-4 py-6 text-[13px] text-muted">Belum ada depresiasi yang dicatat.</p>
            @else
                <ul class="divide-y divide-line-2 text-[13px]">
                    @foreach ($runs as $run)
                        <li class="flex items-center gap-3 px-4 py-2.5">
                            <div class="min-w-0 flex-1">
                                <a class="font-semibold hover:underline" href="{{ route('asset.transactions.show', $run) }}">{{ $run->transacted_on->translatedFormat('F Y') }}</a>
                                <span class="num block text-xs text-muted">{{ $run->lines_count }} aset, {{ $run->author?->name }}</span>
                            </div>
                            <span class="num shrink-0 font-semibold">{{ $rupiah($run->total_value) }}</span>
                            @if ($loop->first && auth()->user()->can('asset.depreciation.reverse'))
                                <form method="POST" action="{{ route('asset.depreciation.destroy', $run) }}" data-confirm="Batalkan depresiasi {{ $run->transacted_on->translatedFormat('F Y') }}? Nilai buku aset dikembalikan.">
                                    @csrf @method('DELETE')<button class="btn-icon" aria-label="Batalkan depresiasi {{ $run->transacted_on->translatedFormat('F Y') }}" title="Batalkan"><x-icon name="x" class="size-4" /></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.app>
