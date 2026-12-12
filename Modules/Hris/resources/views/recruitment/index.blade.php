@php use App\Models\RecruitmentCandidate; use Illuminate\Support\Str; @endphp
<x-layouts.app title="Calon karyawan">
    <x-page-head title="Calon karyawan" meta="Pelamar yang berstatus Diterima di aplikasi Rekrutmen masuk ke sini beserta pas foto, KTP, dan CV-nya. Lengkapi jabatan, unit, shift, dan lokasi kerjanya untuk menjadikannya karyawan." />

    @if (session('recruitmentKey'))
        <section class="panel mb-3 border-amber-ink/30 bg-amber-soft p-5 text-sm text-amber-ink">
            <p class="font-semibold">Kunci integrasi baru, salin sekarang. Kunci ini hanya ditampilkan sekali.</p>
            <p class="mt-2 break-all rounded bg-surface px-3 py-2 font-mono text-ink select-all">{{ session('recruitmentKey') }}</p>
            <p class="mt-2">Di editor Apps Script Rekrutmen buka Project Settings, lalu di Script Properties isi <span class="font-mono">HRIS_URL</span> dengan alamat di kanan dan <span class="font-mono">HRIS_KEY</span> dengan kunci ini.</p>
        </section>
    @endif

    <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="panel">
            <nav class="tabs" aria-label="Status calon karyawan">
                @foreach (RecruitmentCandidate::STATUSES as $key => $label)
                    <a class="tab" href="{{ route('hris.recruitment.index', ['status' => $key]) }}" @if ($status === $key) aria-current="true" @endif>{{ $label }} <span class="num">{{ $counts[$key] ?? 0 }}</span></a>
                @endforeach
            </nav>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Pelamar</th><th>Lowongan</th><th>Penempatan</th><th>Siap bergabung</th><th>Diterima</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                        @forelse ($candidates as $candidate)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        @if ($candidate->isImage('foto'))
                                            <img src="{{ route('hris.recruitment.document', [$candidate, 'foto']) }}" alt="" loading="lazy" class="size-10 shrink-0 rounded-full object-cover">
                                        @else
                                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-pill text-xs font-semibold text-muted">{{ Str::of($candidate->full_name)->explode(' ')->take(2)->map(fn ($part) => Str::upper(Str::substr($part, 0, 1)))->implode('') }}</span>
                                        @endif
                                        <div class="min-w-0">
                                            <a href="{{ route('hris.recruitment.show', $candidate) }}" class="font-medium hover:underline">{{ $candidate->full_name }}</a>
                                            <span class="block text-xs text-muted">{{ $candidate->application_id }}{{ $candidate->phone ? ' · '.$candidate->phone : '' }}</span>
                                            <span class="mt-0.5 flex flex-wrap gap-1">
                                                @foreach (RecruitmentCandidate::DOCUMENTS as $kind => $label)
                                                    @if ($candidate->document($kind))<a href="{{ route('hris.recruitment.show', $candidate) }}" class="rounded-full bg-fiber-soft px-1.5 text-[11px] text-fiber-ink">{{ $label }}</a>@endif
                                                @endforeach
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td>{{ $candidate->vacancy ?? '–' }}</td>
                                <td>{{ $candidate->placement ?? '–' }}</td>
                                <td>{{ $candidate->ready_to_join ?? '–' }}</td>
                                <td class="whitespace-nowrap">{{ $candidate->received_at->translatedFormat('j M Y') }}</td>
                                <td class="text-right whitespace-nowrap"><div class="inline-flex items-center gap-1.5">
                                    @if ($candidate->status === 'new')
                                        <a href="{{ route('hris.employees.create', ['candidate' => $candidate->id]) }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Jadikan karyawan</a>
                                    @elseif ($candidate->status === 'hired' && $candidate->employee)
                                        <a href="{{ route('hris.employees.show', $candidate->employee) }}" class="btn">{{ $candidate->employee->employee_number }}</a>
                                    @elseif ($candidate->status === 'dismissed')
                                        <form method="POST" action="{{ route('hris.recruitment.restore', $candidate) }}">@csrf<button class="btn">Kembalikan</button></form>
                                    @endif
                                    <form method="POST" action="{{ route('hris.recruitment.destroy', $candidate) }}" class="inline" data-confirm="Hapus {{ $candidate->full_name }} dari daftar calon karyawan? Data dan berkasnya di HRIS ikut terhapus. Data di aplikasi Rekrutmen tidak berubah." data-confirm-button="Hapus calon karyawan">@csrf @method('DELETE')<button class="btn px-2 text-danger" title="Hapus {{ $candidate->full_name }}" aria-label="Hapus {{ $candidate->full_name }}"><x-icon name="trash" class="size-4" /></button></form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-muted">{{ $status === 'new' ? 'Belum ada pelamar diterima yang menunggu didata.' : 'Tidak ada data.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($candidates->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $candidates->links() }}</div>@endif
        </div>

        <section class="panel content-start">
            <div class="panel-head"><h2 class="panel-title">Integrasi Rekrutmen</h2>
                <span @class(['rounded-full px-2 text-[11px]', 'bg-fiber-soft text-fiber-ink' => $connected, 'bg-pill text-muted' => ! $connected])>{{ $connected ? 'tersambung' : 'belum disambungkan' }}</span>
            </div>
            <div class="grid gap-3 p-5 text-sm">
                <p class="text-muted">Saat status pelamar diubah menjadi <span class="font-medium text-ink">Diterima</span> di dashboard HRD Rekrutmen, datanya dikirim ke alamat ini:</p>
                <p class="break-all rounded bg-mist px-3 py-2 font-mono text-xs select-all">{{ $endpoint }}</p>
                <p class="hint">Pas foto, KTP, dan CV ikut terkirim. Untuk pelamar yang sudah masuk sebelumnya tanpa berkas, jalankan <span class="font-mono">kirimUlangKeHris</span> dari editor Apps Script Rekrutmen.</p>
                @if ($canManageKey)
                    <form method="POST" action="{{ route('hris.recruitment.key') }}" @if ($connected) data-confirm="Buat kunci baru? Aplikasi Rekrutmen berhenti mengirim data sampai kunci barunya dipasang." @endif>
                        @csrf
                        <button class="btn w-full justify-center"><x-icon name="key" class="size-4" />{{ $connected ? 'Ganti kunci integrasi' : 'Buat kunci integrasi' }}</button>
                    </form>
                @else
                    <p class="hint">Kunci integrasi dibuat oleh pengelola pengaturan HRIS.</p>
                @endif
            </div>
        </section>
    </div>
</x-layouts.app>
