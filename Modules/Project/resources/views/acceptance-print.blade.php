@php
    use App\Services\ProjectFieldWork;
    use App\Services\ProjectQuality;

    $title = ProjectQuality::ACCEPTANCE_KINDS[$acceptance->kind] ?? 'Berita acara';
    $heading = match ($acceptance->kind) {
        'bast1' => 'Berita Acara Serah Terima Pekerjaan I',
        'bast2' => 'Berita Acara Serah Terima Pekerjaan II',
        default => 'Berita Acara Progres Pekerjaan',
    };
    $date = fn ($value) => \Carbon\CarbonImmutable::parse($value)->translatedFormat('l, j F Y');
    $qty = fn ($milli) => $milli === null ? '—' : ProjectFieldWork::quantity($milli);
    $location = $project->displayedLocation();
@endphp
<x-layouts.app :title="$title.' '.$acceptance->number">
    <div class="no-print mx-auto mb-4 flex max-w-3xl items-center justify-between gap-3">
        <a href="{{ route('project.show', [$project, 'tab' => 'quality', 'section' => 'minutes']) }}" class="inline-flex items-center gap-1 text-[13px] font-medium text-muted hover:text-ink">
            <x-icon name="left" class="size-4" />Berita acara
        </a>
        <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" class="size-4" />Cetak</button>
    </div>
    <article class="panel print-sheet accounting-print mx-auto max-w-3xl text-[13px]">
        @include('accounting::print-letterhead', ['heading' => $heading, 'number' => $acceptance->number])

        <div class="grid gap-3 p-5 sm:px-8">
            <p>Pada hari ini, {{ $date($acceptance->signed_on) }}, yang bertanda tangan di bawah ini:</p>
            <dl class="grid gap-1.5">
                <div class="flex gap-3"><dt class="w-32 shrink-0 text-muted">Pihak pertama</dt><dd class="font-medium">{{ $acceptance->first_party }}</dd></div>
                <div class="flex gap-3"><dt class="w-32 shrink-0 text-muted">Pihak kedua</dt><dd class="font-medium">{{ $acceptance->second_party }}</dd></div>
            </dl>
            <p>
                @if ($acceptance->kind === 'progress')
                    menyatakan bahwa pekerjaan berikut telah dilaksanakan sesuai hasil opname bersama
                    @if ($opname) {{ $opname->number }} sampai {{ \Carbon\CarbonImmutable::parse($opname->period_end)->translatedFormat('j F Y') }}@endif
                    dengan progres <b>{{ $acceptance->progress_percent ?? '—' }}%</b>.
                @elseif ($acceptance->kind === 'bast1')
                    menyatakan bahwa pihak kedua telah menyerahkan hasil pekerjaan kepada pihak pertama dan pihak pertama menerimanya, dengan masa pemeliharaan berjalan sejak tanggal ini.
                @else
                    menyatakan bahwa masa pemeliharaan telah selesai dan pekerjaan diserahterimakan seluruhnya kepada pihak pertama.
                @endif
            </p>
            <dl class="grid gap-1.5 rounded-lg border border-line-2 p-3 sm:grid-cols-2">
                <div class="flex gap-3"><dt class="w-24 shrink-0 text-muted">Project</dt><dd class="font-medium">{{ $project->code }} · {{ $project->name }}</dd></div>
                @if ($location)<div class="flex gap-3"><dt class="w-24 shrink-0 text-muted">Lokasi</dt><dd class="font-medium">{{ $location }}</dd></div>@endif
                @if ($contractNumber)<div class="flex gap-3"><dt class="w-24 shrink-0 text-muted">Kontrak</dt><dd class="num font-medium">{{ $contractNumber }}</dd></div>@endif
            </dl>
        </div>

        @if ($lines->isNotEmpty())
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th scope="col">Pekerjaan</th><th scope="col" class="text-right">Target</th><th scope="col" class="text-right">Disetujui</th><th scope="col" class="text-right">%</th></tr></thead>
                    <tbody>
                        @foreach ($lines as $line)
                            @php($final = $line->approved_milli ?? $line->verified_milli ?? $line->reported_milli)
                            <tr>
                                <td>{{ $line->name }}@if ($line->area_code) <span class="text-muted">· {{ $line->area_code }}</span>@endif</td>
                                <td class="num text-right whitespace-nowrap">{{ $qty($line->target_milli) }} {{ $line->unit }}</td>
                                <td class="num text-right whitespace-nowrap">{{ $qty($final) }} {{ $line->unit }}</td>
                                <td class="num text-right">{{ $line->target_milli > 0 ? min(100, (int) round(100 * $final / $line->target_milli)).'%' : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($acceptance->notes)
            <p class="border-t border-line-2 px-5 py-3 sm:px-8"><span class="text-muted">Catatan:</span> {{ $acceptance->notes }}</p>
        @endif
        <p class="px-5 pt-3 sm:px-8">Demikian berita acara ini dibuat untuk dipergunakan sebagaimana mestinya.</p>
        <div class="grid grid-cols-2 gap-8 p-5 text-center sm:px-8">
            @foreach (['Pihak pertama' => $acceptance->first_party, 'Pihak kedua' => $acceptance->second_party] as $role => $party)
                <div>
                    <p class="text-muted">{{ $role }}</p>
                    <p class="font-semibold">{{ $party }}</p>
                    <div class="h-20"></div>
                    <p class="mx-auto w-48 border-t border-ink pt-1 text-xs text-muted">Nama &amp; jabatan</p>
                </div>
            @endforeach
        </div>
    </article>
</x-layouts.app>
