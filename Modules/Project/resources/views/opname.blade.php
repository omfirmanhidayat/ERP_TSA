@php
    use App\Services\ProjectFieldWork;
    use App\Services\ProjectQuality;

    $qty = fn ($milli) => $milli === null ? '—' : ProjectFieldWork::quantity($milli);
    $formatDate = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j F Y') : '—';
    $canManage = auth()->user()->can('project.acceptance.manage');
    $step = match ($opname->status) {
        'draft' => auth()->user()->can('project.opname.manage') ? 'verify' : null,
        'verified' => auth()->user()->can('project.opname.approve') ? 'approve' : null,
        default => null,
    };
    $column = $step === 'verify' ? 'verified_milli' : 'approved_milli';
    $prefill = fn (object $line) => $step === 'verify'
        ? ProjectFieldWork::inputQuantity($line->verified_milli ?? $line->reported_milli)
        : ProjectFieldWork::inputQuantity($line->approved_milli ?? $line->verified_milli ?? $line->reported_milli);
    $back = route('project.show', [$project, 'tab' => 'quality', 'section' => 'opname']);
@endphp
<x-layouts.app :title="'Opname '.$opname->number.' · '.$project->name">
    <div class="no-print">
        <x-page-head :title="'Opname '.$opname->number" :meta="$project->code.' · '.$project->name.' · sampai '.$formatDate($opname->period_end)" :back="$back" back-label="Kualitas & BAST">
            <button type="button" class="btn" onclick="window.print()"><x-icon name="printer" class="size-4" />Cetak</button>
        </x-page-head>
    </div>

    @error('opname')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror

    <form method="POST" action="{{ $step === 'verify' ? route('project.opnames.verify', [$project, $opname->id]) : ($step === 'approve' ? route('project.opnames.approve', [$project, $opname->id]) : '#') }}" class="panel print-sheet">
        @csrf @method('PUT')
        <div class="panel-head">
            <div>
                <h2 class="panel-title">{{ ProjectQuality::OPNAME_STATUSES[$opname->status] }} · progres {{ $percent === null ? '—' : $percent.'%' }}</h2>
                <p class="text-xs text-muted">
                    Dibuat {{ $opname->creator ?? '—' }}
                    @if ($opname->verified_at) · diverifikasi {{ $opname->verifier ?? '—' }} {{ \Carbon\CarbonImmutable::parse($opname->verified_at)->translatedFormat('j M Y') }}@endif
                    @if ($opname->approved_on) · disetujui {{ $opname->client_signer }} {{ $formatDate($opname->approved_on) }}@endif
                </p>
            </div>
        </div>
        @if ($step)
            <p class="border-b border-line-2 bg-fiber-soft px-4 py-2.5 text-sm text-fiber-ink">
                {{ $step === 'verify' ? 'Periksa volume yang dilaporkan lapangan, ubah bila hasil cek berbeda, lalu verifikasi.' : 'Isi volume yang disetujui client saat opname bersama, lalu catat persetujuannya.' }}
            </p>
        @endif
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Pekerjaan</th><th class="text-right">Target</th><th class="text-right">Dilaporkan</th><th class="text-right">Diverifikasi</th><th class="text-right">Disetujui client</th><th class="text-right">%</th></tr></thead>
            <tbody>
                @forelse ($lines as $line)
                    @php($final = $line->approved_milli ?? $line->verified_milli ?? $line->reported_milli)
                    <tr>
                        <td class="min-w-52"><span class="font-semibold">{{ $line->name }}</span><span class="block text-xs text-muted">{{ $line->area_code ?? 'Tanpa area' }} · {{ $line->unit }}</span></td>
                        <td class="num text-right whitespace-nowrap">{{ $qty($line->target_milli) }}</td>
                        <td class="num text-right whitespace-nowrap">{{ $qty($line->reported_milli) }}</td>
                        @foreach (['verified_milli', 'approved_milli'] as $field)
                            <td class="num text-right whitespace-nowrap">
                                @if ($step && $column === $field)
                                    <input name="volumes[{{ $line->id }}]" class="input input-sm num ml-auto w-28 text-right" inputmode="decimal" maxlength="20" value="{{ old('volumes.'.$line->id, $prefill($line)) }}" aria-label="Volume {{ $line->name }}" required>
                                    @error('volumes.'.$line->id)<span class="block text-xs text-danger">{{ $message }}</span>@enderror
                                @else
                                    {{ $qty($line->{$field}) }}
                                @endif
                            </td>
                        @endforeach
                        <td class="num text-right">{{ $line->target_milli > 0 ? min(100, (int) round(100 * $final / $line->target_milli)).'%' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8! text-center text-muted">Opname ini tidak memiliki baris pekerjaan.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($step === 'approve')
            <div class="grid gap-4 border-t border-line-2 p-4 sm:grid-cols-[12rem_minmax(0,1fr)_auto] sm:items-end">
                <x-field name="approved_on" label="Tanggal persetujuan"><x-input name="approved_on" type="date" :value="today()->toDateString()" :min="$opname->period_end" :max="today()->toDateString()" required /></x-field>
                <x-field name="client_signer" label="Wakil client"><x-input name="client_signer" maxlength="120" placeholder="Nama dan jabatan" required /></x-field>
                <button class="btn btn-primary"><x-icon name="check" class="size-4" />Catat persetujuan client</button>
            </div>
        @elseif ($step === 'verify')
            <div class="flex justify-end border-t border-line-2 p-4"><button class="btn btn-primary"><x-icon name="check" class="size-4" />Verifikasi opname</button></div>
        @endif
    </form>

    @if ($opname->status === 'approved' && $canManage)
        <p class="no-print mt-3 text-sm text-muted">Opname sudah disetujui. Buat BA progres dari opname ini di <a class="link" href="{{ route('project.show', [$project, 'tab' => 'quality', 'section' => 'minutes']) }}">Berita acara</a>.</p>
    @endif
</x-layouts.app>
