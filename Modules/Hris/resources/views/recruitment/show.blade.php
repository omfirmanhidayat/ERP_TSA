@php use App\Models\RecruitmentCandidate; @endphp
<x-layouts.app :title="$candidate->full_name">
    <x-page-head :title="$candidate->full_name" :back="route('hris.recruitment.index', ['status' => $candidate->status])" back-label="Calon karyawan" :meta="$candidate->application_id.' · '.RecruitmentCandidate::STATUSES[$candidate->status]">
        @if ($candidate->status === 'new')
            <form method="POST" action="{{ route('hris.recruitment.dismiss', $candidate) }}" data-confirm="Tandai {{ $candidate->full_name }} tidak dilanjutkan? Bisa dikembalikan lagi nanti.">@csrf<button class="btn">Tidak dilanjutkan</button></form>
            <a href="{{ route('hris.employees.create', ['candidate' => $candidate->id]) }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Jadikan karyawan</a>
        @elseif ($candidate->employee)
            <a href="{{ route('hris.employees.show', $candidate->employee) }}" class="btn btn-primary">Buka data karyawan</a>
        @endif
    </x-page-head>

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
                @forelse ($candidate->details ?? [] as $label => $value)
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
