@php use App\Models\RecruitmentCandidate; use Illuminate\Support\Str; @endphp
<x-layouts.app title="Calon karyawan">
    <x-page-head title="Calon karyawan" meta="Pelamar berstatus Diterima di aplikasi Rekrutmen, lengkap dengan pas foto, KTP, dan CV. Lengkapi jabatan, unit, shift, dan lokasi kerjanya untuk menjadikannya karyawan.">
        <details data-menu class="relative" @if ($errors->has('pin')) open @endif>
            <summary @class([
                'flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium ring-1',
                'bg-ok-soft text-ok ring-ok/20' => $connected,
                'bg-amber-soft text-amber-ink ring-amber-ink/25' => ! $connected,
            ])>
                @if ($connected)
                    <span class="size-2 rounded-full bg-ok"></span>Rekrutmen tersambung
                @else
                    <x-icon name="warn" class="size-3.5" />Rekrutmen belum disambungkan
                @endif
                <x-icon name="down" class="size-3.5 opacity-70" />
            </summary>
            <div class="absolute right-0 z-30 mt-1.5 grid w-[min(22rem,calc(100vw-2rem))] gap-2.5 rounded-xl border border-line bg-surface p-4 text-[13px] shadow-lg shadow-navy/10">
                <p class="text-muted">Saat status pelamar diubah menjadi <span class="font-medium text-ink">Diterima</span> di dashboard HRD Rekrutmen, data dan berkasnya dikirim ke:</p>
                <p class="rounded bg-mist px-2.5 py-1.5 font-mono text-[11px] break-all select-all">{{ $endpoint }}</p>
                <p class="text-xs text-muted">Pelamar lama yang belum punya berkas: jalankan <span class="font-mono">kirimUlangKeHris</span> dari editor Apps Script Rekrutmen.</p>
                @if ($canManageKey)
                    <form method="POST" action="{{ route('hris.recruitment.key') }}" @if ($connected) data-confirm="Buat kunci baru? Aplikasi Rekrutmen berhenti mengirim data sampai kunci barunya dipasang." @endif>
                        @csrf
                        <button class="btn w-full justify-center"><x-icon name="key" class="size-4" />{{ $connected ? 'Ganti kunci integrasi' : 'Buat kunci integrasi' }}</button>
                    </form>
                @else
                    <p class="text-xs text-muted">Kunci integrasi dibuat oleh pengelola pengaturan HRIS.</p>
                @endif
                <div class="border-t border-line pt-2.5">
                    <p class="font-medium text-ink">PIN dashboard HRD Rekrutmen</p>
                    <p class="mt-0.5 text-xs text-muted">{{ $hasPin ? 'Sudah dibuat. Dashboard meminta PIN ini sebelum dibuka.' : 'Belum dibuat. Dashboard HRD tidak bisa dibuka sampai PIN dibuat.' }}</p>
                    @if ($canManageKey)
                        <form method="POST" action="{{ route('hris.recruitment.pin') }}" class="mt-2 grid gap-2" @if ($hasPin) data-confirm="Ganti PIN dashboard? Beri tahu PIN baru ke tim HRD." @endif>
                            @csrf
                            <input name="pin" type="password" inputmode="numeric" autocomplete="new-password" minlength="6" maxlength="12" pattern="\d{6,12}" required placeholder="PIN baru, 6–12 angka" class="input" aria-label="PIN baru">
                            <input name="pin_confirmation" type="password" inputmode="numeric" autocomplete="new-password" minlength="6" maxlength="12" pattern="\d{6,12}" required placeholder="Ulangi PIN" class="input" aria-label="Ulangi PIN">
                            @error('pin')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                            <button class="btn w-full justify-center"><x-icon name="key" class="size-4" />{{ $hasPin ? 'Ganti PIN' : 'Buat PIN' }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </details>
    </x-page-head>

    @if (session('recruitmentKey'))
        <section class="panel mb-3 border-amber-ink/30 bg-amber-soft p-5 text-sm text-amber-ink">
            <p class="font-semibold">Kunci integrasi baru, salin sekarang. Kunci ini hanya ditampilkan sekali.</p>
            <p class="mt-2 break-all rounded bg-surface px-3 py-2 font-mono text-ink select-all">{{ session('recruitmentKey') }}</p>
            <p class="mt-2">Di editor Apps Script Rekrutmen buka Project Settings, lalu di Script Properties isi <span class="font-mono">HRIS_URL</span> dengan <span class="font-mono break-all">{{ $endpoint }}</span> dan <span class="font-mono">HRIS_KEY</span> dengan kunci ini.</p>
        </section>
    @endif

    <div class="panel">
        <nav class="tabs" aria-label="Status calon karyawan">
            @foreach (RecruitmentCandidate::STATUSES as $key => $label)
                <a class="tab" href="{{ route('hris.recruitment.index', ['status' => $key]) }}" @if ($status === $key) aria-current="true" @endif>{{ $label }} <span class="num">{{ $counts[$key] ?? 0 }}</span></a>
            @endforeach
        </nav>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Pelamar</th><th>No. HP/WA</th><th>Lowongan</th><th>Penempatan</th><th>Siap bergabung</th><th>Berkas</th><th>{{ $status === 'hired' ? 'Karyawan' : 'Diterima' }}</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                    @forelse ($candidates as $candidate)
                        <tr>
                            <td>
                                <a href="{{ route('hris.recruitment.show', $candidate) }}" class="flex min-w-52 items-center gap-3">
                                    @if ($candidate->isImage('foto'))
                                        <img src="{{ route('hris.recruitment.document', [$candidate, 'foto']) }}" alt="" loading="lazy" class="size-10 shrink-0 rounded-full object-cover ring-1 ring-line-2">
                                    @else
                                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-pill text-xs font-semibold text-muted">{{ Str::of($candidate->full_name)->explode(' ')->take(2)->map(fn ($part) => Str::upper(Str::substr($part, 0, 1)))->implode('') }}</span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="block font-medium hover:underline">{{ $candidate->full_name }}</span>
                                        <span class="block text-xs whitespace-nowrap text-muted">{{ $candidate->application_id }}</span>
                                    </span>
                                </a>
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($phone = $candidate->localPhone())
                                    <a href="https://wa.me/62{{ substr($phone, 1) }}" target="_blank" rel="noopener noreferrer" class="hover:underline">{{ $phone }}</a>
                                @else
                                    –
                                @endif
                            </td>
                            <td>{{ $candidate->vacancy ?? '–' }}</td>
                            <td>{{ $candidate->placement ?? '–' }}</td>
                            <td class="whitespace-nowrap">{{ $candidate->ready_to_join ?? '–' }}</td>
                            <td>
                                <span class="flex gap-1">
                                    @foreach (RecruitmentCandidate::DOCUMENTS as $kind => $label)
                                        @if ($candidate->document($kind))
                                            <span class="rounded-full bg-fiber-soft px-2 py-0.5 text-[11px] whitespace-nowrap text-fiber-ink">{{ $label }}</span>
                                        @else
                                            <span class="rounded-full bg-pill px-2 py-0.5 text-[11px] whitespace-nowrap text-muted line-through" title="{{ $label }} belum dikirim">{{ $label }}</span>
                                        @endif
                                    @endforeach
                                </span>
                            </td>
                            <td class="whitespace-nowrap">
                                @if ($candidate->status === 'hired' && $candidate->employee)
                                    <a href="{{ route('hris.employees.show', $candidate->employee) }}" class="font-medium hover:underline">{{ $candidate->employee->employee_number }}</a>
                                @else
                                    {{ $candidate->received_at->translatedFormat('j M Y') }}
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if ($candidate->status === 'new')
                                        <a href="{{ route('hris.employees.create', ['candidate' => $candidate->id]) }}" class="btn btn-primary px-3 py-1.5 text-xs"><x-icon name="plus" class="size-3.5" />Jadikan karyawan</a>
                                    @elseif ($candidate->status === 'dismissed')
                                        <form method="POST" action="{{ route('hris.recruitment.restore', $candidate) }}">@csrf<button class="btn px-3 py-1.5 text-xs">Kembalikan</button></form>
                                    @endif
                                    <form method="POST" action="{{ route('hris.recruitment.destroy', $candidate) }}" data-confirm="Hapus {{ $candidate->full_name }} dari daftar calon karyawan? Data dan berkasnya di HRIS ikut terhapus. Data di aplikasi Rekrutmen tidak berubah." data-confirm-button="Hapus calon karyawan">@csrf @method('DELETE')<button class="btn-icon text-danger" title="Hapus {{ $candidate->full_name }}" aria-label="Hapus {{ $candidate->full_name }}"><x-icon name="trash" class="size-4" /></button></form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 text-center text-muted">{{ $status === 'new' ? 'Belum ada pelamar diterima yang menunggu didata.' : 'Tidak ada data.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($candidates->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $candidates->links() }}</div>@endif
    </div>
</x-layouts.app>
