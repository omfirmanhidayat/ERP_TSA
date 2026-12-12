@php
    use App\Models\RecruitmentCandidate;
    $driveLinks = collect($candidate->details ?? [])->filter(fn ($value, $label) => array_key_exists($label, RecruitmentCandidate::DRIVE_LINK_FIELDS));
    $otherDetails = collect($candidate->details ?? [])->except($driveLinks->keys()->all());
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

    <section class="panel mb-3">
        <div class="panel-head"><h2 class="panel-title">Berkas lamaran</h2>
            @if (($folder = $driveLinks->get('Folder Berkas')) && preg_match('#^https://(drive|docs)\.google\.com/#', $folder))<a href="{{ $folder }}" target="_blank" rel="noopener noreferrer" class="text-[13px] text-fiber-ink hover:underline">Folder di Google Drive</a>@endif
        </div>
        <div class="grid gap-3 p-4 lg:grid-cols-[18rem_minmax(0,1fr)]">
            @foreach (RecruitmentCandidate::DOCUMENTS as $kind => $label)
                @php
                    $document = $candidate->document($kind);
                    $url = route('hris.recruitment.document', [$candidate, $kind]);
                    $driveLink = $driveLinks->first(fn ($value, $field) => RecruitmentCandidate::DRIVE_LINK_FIELDS[$field] === $kind);
                @endphp
                <figure @class(['flex min-w-0 flex-col overflow-hidden rounded-lg border border-line-2', 'lg:col-span-2' => $kind === 'cv'])>
                    <figcaption class="flex items-center gap-2 border-b border-line-2 px-3 py-2 text-[13px]">
                        <span class="min-w-0 flex-1 font-medium">{{ $label }}</span>
                        @if ($document)
                            <a href="{{ $url }}" target="_blank" rel="noopener" class="btn px-2 py-1 text-xs" title="Buka ukuran penuh"><x-icon name="eye" class="size-3.5" />Perbesar</a>
                            <a href="{{ $url }}?download=1" class="btn px-2 py-1 text-xs" title="Unduh {{ $document['name'] }}"><x-icon name="download" class="size-3.5" />Unduh</a>
                        @endif
                    </figcaption>
                    @if (! $document)
                        <div class="grid min-h-40 flex-1 place-content-center gap-1 bg-mist p-4 text-center text-[13px] text-muted">
                            <span>Belum dikirim dari Rekrutmen.</span>
                            @if ($driveLink && preg_match('#^https://(drive|docs)\.google\.com/#', $driveLink))
                                <a href="{{ $driveLink }}" target="_blank" rel="noopener noreferrer" class="text-fiber-ink hover:underline">Buka di Google Drive</a>
                            @endif
                        </div>
                    @elseif ($candidate->isImage($kind))
                        <a href="{{ $url }}" target="_blank" rel="noopener" class="grid flex-1 place-items-center bg-mist p-2">
                            <img src="{{ $url }}" alt="{{ $label }} {{ $candidate->full_name }}" loading="lazy" class="{{ $kind === 'cv' ? 'max-h-[44rem]' : 'max-h-80' }} w-auto max-w-full rounded object-contain">
                        </a>
                    @else
                        <iframe src="{{ $url }}#view=FitH" title="{{ $label }} {{ $candidate->full_name }}" loading="lazy" class="{{ $kind === 'cv' ? 'h-[44rem]' : 'h-80' }} w-full flex-1 bg-mist"></iframe>
                    @endif
                </figure>
            @endforeach
        </div>
    </section>

    <div class="grid gap-3 lg:grid-cols-2">
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Data utama</h2></div>
            <dl class="grid gap-x-4 gap-y-2 p-5 text-sm sm:grid-cols-[10rem_1fr]">
                @foreach ([
                    'Lowongan' => $candidate->vacancy, 'Penempatan' => $candidate->placement, 'Siap bergabung' => $candidate->ready_to_join,
                    'NIK' => $candidate->identity_number, 'Tempat, tanggal lahir' => collect([$candidate->birth_place, $candidate->birth_date?->translatedFormat('j F Y')])->filter()->implode(', '),
                    'Jenis kelamin' => $candidate->gender, 'No. HP/WA' => $candidate->phone, 'Email' => $candidate->email, 'Alamat KTP' => $candidate->address,
                    'Diterima' => $candidate->received_at->translatedFormat('j F Y, H.i'),
                ] as $label => $value)
                    <dt class="text-muted">{{ $label }}</dt><dd class="break-words">{{ filled($value) ? $value : '–' }}</dd>
                @endforeach
            </dl>
        </section>
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Isian lamaran lainnya</h2></div>
            <dl class="grid gap-x-4 gap-y-2 p-5 text-sm sm:grid-cols-[10rem_1fr]">
                @forelse ($otherDetails as $label => $value)
                    <dt class="text-muted">{{ $label }}</dt>
                    <dd class="break-words">
                        @if (is_string($value) && preg_match('#^https://(drive|docs)\.google\.com/#', $value))
                            <a href="{{ $value }}" target="_blank" rel="noopener noreferrer" class="text-fiber-ink hover:underline">Buka di Google Drive</a>
                        @else
                            {{ filled($value) ? $value : '–' }}
                        @endif
                    </dd>
                @empty
                    <p class="text-muted">Tidak ada isian tambahan.</p>
                @endforelse
            </dl>
        </section>
    </div>
</x-layouts.app>
