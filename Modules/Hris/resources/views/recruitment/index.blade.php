@php use App\Models\RecruitmentCandidate; @endphp
<x-layouts.app title="Calon karyawan">
    <x-page-head title="Calon karyawan" meta="Pelamar yang berstatus Diterima di aplikasi Rekrutmen masuk ke sini. Lengkapi jabatan, unit, shift, dan lokasi kerjanya untuk menjadikannya karyawan." />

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
                                <td><a href="{{ route('hris.recruitment.show', $candidate) }}" class="font-medium hover:underline">{{ $candidate->full_name }}</a><span class="block text-xs text-muted">{{ $candidate->application_id }}{{ $candidate->phone ? ' · '.$candidate->phone : '' }}</span></td>
                                <td>{{ $candidate->vacancy ?? '–' }}</td>
                                <td>{{ $candidate->placement ?? '–' }}</td>
                                <td>{{ $candidate->ready_to_join ?? '–' }}</td>
                                <td class="whitespace-nowrap">{{ $candidate->received_at->translatedFormat('j M Y') }}</td>
                                <td class="text-right whitespace-nowrap">
                                    @if ($candidate->status === 'new')
                                        <a href="{{ route('hris.employees.create', ['candidate' => $candidate->id]) }}" class="btn btn-primary"><x-icon name="plus" class="size-4" />Jadikan karyawan</a>
                                    @elseif ($candidate->status === 'hired' && $candidate->employee)
                                        <a href="{{ route('hris.employees.show', $candidate->employee) }}" class="btn">{{ $candidate->employee->employee_number }}</a>
                                    @elseif ($candidate->status === 'dismissed')
                                        <form method="POST" action="{{ route('hris.recruitment.restore', $candidate) }}">@csrf<button class="btn">Kembalikan</button></form>
                                    @endif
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
