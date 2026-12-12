@php
    use App\Models\RecruitmentCandidate;
    $driveLinks = collect($candidate->details ?? [])->filter(fn ($value, $label) => array_key_exists($label, RecruitmentCandidate::DRIVE_LINK_FIELDS) && is_string($value) && preg_match('#^https://(drive|docs)\.google\.com/#', $value));
    $driveLink = fn (?string $kind) => $driveLinks->first(fn ($value, $field) => RecruitmentCandidate::DRIVE_LINK_FIELDS[$field] === $kind);
    $otherDetails = collect($candidate->details ?? [])->except(array_keys(RecruitmentCandidate::DRIVE_LINK_FIELDS));
    $fileUrl = fn (string $kind, bool $download = false) => route('hris.recruitment.document', [$candidate, $kind]).($download ? '?download=1' : '');
    $cv = $candidate->document('cv');
    $main = [
        'NIK' => $candidate->identity_number,
        'Tempat, tgl lahir' => collect([$candidate->birth_place, $candidate->birth_date?->translatedFormat('j F Y')])->filter()->implode(', '),
        'Jenis kelamin' => $candidate->gender,
        'No. HP/WA' => $candidate->localPhone(),
        'Email' => $candidate->email,
        'Alamat KTP' => $candidate->address,
        'Diterima' => $candidate->received_at->translatedFormat('j F Y, H.i'),
    ];
@endphp
<x-layouts.app :title="$candidate->full_name">
    <x-page-head :title="$candidate->full_name" :back="route('hris.recruitment.index', ['status' => $candidate->status])" back-label="Calon karyawan" :meta="$candidate->application_id.' · '.RecruitmentCandidate::STATUSES[$candidate->status]">
        <form method="POST" action="{{ route('hris.recruitment.destroy', $candidate) }}" data-confirm="Hapus {{ $candidate->full_name }} dari daftar calon karyawan? Data dan berkasnya di HRIS ikut terhapus. Data di aplikasi Rekrutmen{{ $candidate->employee ? ' dan data karyawannya' : '' }} tidak berubah." data-confirm-button="Hapus calon karyawan">@csrf @method('DELETE')<button class="btn text-danger"><x-icon name="trash" class="size-4" />Hapus</button></form>
        @if ($candidate->status === 'new')
            <form method="POST" action="{{ route('hris.recruitment.dismiss', $candidate) }}" data-confirm="Tandai {{ $candidate->full_name }} tidak dilanjutkan? Bisa dikembalikan lagi nanti.">@csrf<button class="btn">Tidak dilanjutkan</button></form>
            <a href="{{ route('hris.employees.create', ['candidate' => $candidate->id]) }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Jadikan karyawan</a>
        @elseif ($candidate->status === 'dismissed')
            <form method="POST" action="{{ route('hris.recruitment.restore', $candidate) }}">@csrf<button class="btn">Kembalikan</button></form>
        @elseif ($candidate->employee)
            <a href="{{ route('hris.employees.show', $candidate->employee) }}" class="btn btn-primary">Buka data karyawan</a>
        @endif
    </x-page-head>

    <div class="grid items-start gap-3 lg:grid-cols-[22rem_minmax(0,1fr)]">
        <div class="grid gap-3">
            <section class="panel">
                <div class="flex gap-4 p-4">
                    @if ($candidate->isImage('foto'))
                        <button type="button" data-open="file-foto" class="w-28 shrink-0 overflow-hidden rounded-lg ring-1 ring-line-2 hover:ring-fiber" title="Lihat pas foto">
                            <img src="{{ $fileUrl('foto') }}" alt="Pas foto {{ $candidate->full_name }}" class="aspect-[3/4] w-full object-cover">
                        </button>
                    @else
                        <div class="grid aspect-[3/4] w-28 shrink-0 place-content-center gap-1 rounded-lg bg-mist p-2 text-center text-xs text-muted">
                            <x-icon name="user" class="mx-auto size-6" />Pas foto belum dikirim
                            @if ($link = $driveLink('foto'))<a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="text-fiber-ink hover:underline">Google Drive</a>@endif
                        </div>
                    @endif
                    <div class="grid min-w-0 content-start gap-2 text-[13px]">
                        <div><p class="text-xs text-muted">Lowongan</p><p class="font-semibold">{{ $candidate->vacancy ?? '–' }}</p></div>
                        <div><p class="text-xs text-muted">Penempatan</p><p class="font-semibold">{{ $candidate->placement ?? '–' }}</p></div>
                        <div><p class="text-xs text-muted">Siap bergabung</p><p class="font-semibold">{{ $candidate->ready_to_join ?? '–' }}</p></div>
                    </div>
                </div>
                <dl class="grid gap-y-2 border-t border-line-2 px-4 py-3 text-[13px]">
                    @foreach ($main as $label => $value)
                        <div class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-2"><dt class="text-muted">{{ $label }}</dt><dd class="break-words">{{ filled($value) ? $value : '–' }}</dd></div>
                    @endforeach
                </dl>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <h2 class="panel-title">KTP</h2>
                    @if ($candidate->document('ktp'))<a href="{{ $fileUrl('ktp', true) }}" class="btn-icon" title="Unduh KTP" aria-label="Unduh KTP"><x-icon name="download" class="size-4" /></a>@endif
                </div>
                <div class="p-3">
                    @if ($candidate->isImage('ktp'))
                        <button type="button" data-open="file-ktp" class="block w-full overflow-hidden rounded-lg bg-mist ring-1 ring-line-2 hover:ring-fiber" title="Lihat KTP">
                            <img src="{{ $fileUrl('ktp') }}" alt="KTP {{ $candidate->full_name }}" loading="lazy" class="aspect-[1.58] w-full object-contain">
                        </button>
                    @elseif ($candidate->document('ktp'))
                        <a href="{{ $fileUrl('ktp') }}" target="_blank" rel="noopener" class="btn w-full justify-center"><x-icon name="eye" class="size-4" />Buka KTP (PDF)</a>
                    @else
                        <p class="rounded-lg bg-mist px-3 py-6 text-center text-[13px] text-muted">KTP belum dikirim dari Rekrutmen.
                            @if ($link = $driveLink('ktp'))<a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="block text-fiber-ink hover:underline">Buka di Google Drive</a>@endif
                        </p>
                    @endif
                </div>
            </section>

            @if ($otherDetails->isNotEmpty() || $driveLink(null))
                <section class="panel">
                    <div class="panel-head">
                        <h2 class="panel-title">Isian lamaran lainnya</h2>
                        @if ($folder = $driveLink(null))<a href="{{ $folder }}" target="_blank" rel="noopener noreferrer" class="text-xs text-fiber-ink hover:underline">Folder di Drive</a>@endif
                    </div>
                    <dl class="grid gap-y-2 px-4 py-3 text-[13px]">
                        @foreach ($otherDetails as $label => $value)
                            <div class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-2">
                                <dt class="text-muted">{{ $label }}</dt>
                                <dd class="break-words">
                                    @if (is_string($value) && preg_match('#^https://(drive|docs)\.google\.com/#', $value))
                                        <a href="{{ $value }}" target="_blank" rel="noopener noreferrer" class="text-fiber-ink hover:underline">Buka di Google Drive</a>
                                    @else
                                        {{ filled($value) ? $value : '–' }}
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif
        </div>

        <section class="panel overflow-hidden lg:sticky lg:top-4">
            <div class="panel-head">
                <h2 class="panel-title">CV</h2>
                @if ($cv)
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="hidden min-w-0 truncate text-xs text-muted sm:block">{{ $cv['name'] }}</span>
                        <button type="button" data-open="file-cv" class="btn px-2.5 py-1 text-xs"><x-icon name="eye" class="size-3.5" />Layar penuh</button>
                        <a href="{{ $fileUrl('cv', true) }}" class="btn px-2.5 py-1 text-xs"><x-icon name="download" class="size-3.5" />Unduh</a>
                    </div>
                @endif
            </div>
            @if (! $cv)
                <div class="grid min-h-60 place-content-center gap-1 bg-mist p-6 text-center text-[13px] text-muted">
                    <span>CV belum dikirim dari Rekrutmen.</span>
                    @if ($link = $driveLink('cv'))<a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="text-fiber-ink hover:underline">Buka di Google Drive</a>@endif
                </div>
            @elseif ($candidate->isImage('cv'))
                <button type="button" data-open="file-cv" class="block w-full bg-mist p-3"><img src="{{ $fileUrl('cv') }}" alt="CV {{ $candidate->full_name }}" class="mx-auto max-h-[calc(100dvh-10rem)] w-auto max-w-full object-contain"></button>
            @else
                <iframe src="{{ $fileUrl('cv') }}#view=Fit" title="CV {{ $candidate->full_name }}" class="block h-[min(calc(100dvh-10rem),60rem)] min-h-[32rem] w-full bg-mist"></iframe>
                <p class="border-t border-line-2 px-4 py-2 text-xs text-muted lg:hidden">CV tidak tampil di HP? Ketuk <span class="font-medium">Unduh</span> untuk membukanya.</p>
            @endif
        </section>
    </div>

    @foreach (RecruitmentCandidate::DOCUMENTS as $kind => $label)
        @if ($document = $candidate->document($kind))
            <dialog id="file-{{ $kind }}" class="box max-w-5xl! overflow-hidden" aria-label="{{ $label }} {{ $candidate->full_name }}">
                <div class="flex items-center gap-2 border-b border-line-2 px-4 py-2.5">
                    <h2 class="min-w-0 flex-1 truncate text-sm font-bold">{{ $label }} · {{ $candidate->full_name }}</h2>
                    <a href="{{ $fileUrl($kind, true) }}" class="btn px-2.5 py-1 text-xs"><x-icon name="download" class="size-3.5" />Unduh</a>
                    <button type="button" data-close class="btn-icon" aria-label="Tutup"><x-icon name="x" class="size-4" /></button>
                </div>
                @if ($candidate->isImage($kind))
                    <div class="grid place-items-center bg-mist p-3"><img src="{{ $fileUrl($kind) }}" alt="{{ $label }} {{ $candidate->full_name }}" loading="lazy" class="max-h-[80dvh] w-auto max-w-full rounded object-contain"></div>
                @else
                    <iframe src="{{ $fileUrl($kind) }}#view=FitH" title="{{ $label }} {{ $candidate->full_name }}" loading="lazy" class="block h-[85dvh] w-full bg-mist"></iframe>
                @endif
            </dialog>
        @endif
    @endforeach
</x-layouts.app>
