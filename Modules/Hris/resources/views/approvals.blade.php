@php
    use Illuminate\Support\Carbon;
    $date = fn ($value, string $format = 'j M Y') => Carbon::parse($value)->translatedFormat($format);
@endphp
<x-layouts.app title="Perlu persetujuan">
    <x-page-head title="Perlu persetujuan" />
    <div class="panel">
        <ul class="divide-y divide-line-2 text-[13px]">
            @forelse ($items as $item)
                <li class="grid gap-x-8 gap-y-3 px-4 py-3 lg:grid-cols-[13rem_16rem_minmax(0,1fr)_auto] lg:items-start">
                    <div class="flex gap-3">
                        @if ($item->employee)<x-avatar :employee="$item->employee" />@endif
                        <div><b>{{ $item->employee?->full_name ?? 'Karyawan tidak ditemukan' }}</b><span class="block text-muted">{{ $item->employee?->job_title }}</span></div>
                    </div>
                    <div class="num"><b>{{ $item->label }}</b><p class="text-muted">{{ $item->detail }}</p>@if ($item->pay)<p class="text-muted">{{ $item->pay }}</p>@endif</div>
                    <div class="leading-relaxed">
                        <p>{{ $item->request->reason }}</p>
                        @if ($item->request->attachment_path ?? null)<a class="link" href="{{ route('hris.requests.attachment', [$item->type, $item->request->id]) }}" target="_blank">Lihat lampiran</a>@endif
                        <p class="num mt-1 text-muted">Diajukan {{ $date($item->request->created_at) }}@if ($item->layers > 1), lapis {{ $item->current_step }} dari {{ $item->layers }}@endif @if ($item->waiting_for) · menunggu {{ $item->waiting_for }}@endif</p>
                        @if ($item->direct)
                            <p class="mt-2 inline-flex items-center gap-1.5 rounded-md bg-amber-soft px-2 py-1 text-xs font-semibold text-amber-ink"><x-icon name="key" class="size-3.5" />Setujui langsung: keputusan Anda menutup semua lapis yang tersisa</p>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <form method="POST" action="{{ route('hris.approvals.decide', $item->id) }}">@csrf<input type="hidden" name="action" value="approved"><button class="btn btn-primary">{{ $item->direct ? 'Setujui langsung' : 'Setujui' }}</button></form>
                        <button type="button" class="btn btn-danger" data-open="reject-{{ $item->id }}">Tolak</button>
                    </div>
                    <dialog id="reject-{{ $item->id }}" class="box" aria-label="Tolak pengajuan">
                        <form method="POST" action="{{ route('hris.approvals.decide', $item->id) }}" class="p-4">
                            @csrf
                            <input type="hidden" name="action" value="rejected">
                            <h2 class="text-base font-bold">Tolak {{ mb_strtolower($item->label) }} {{ $item->employee?->full_name }}</h2>
                            <label class="label mt-4" for="comments-{{ $item->id }}">Alasan penolakan</label>
                            <textarea id="comments-{{ $item->id }}" name="comments" rows="3" required maxlength="2000" class="input"></textarea>
                            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-danger">Tolak pengajuan</button></div>
                        </form>
                    </dialog>
                </li>
            @empty
                <li class="px-4 py-12 text-center text-muted">Tidak ada pengajuan yang menunggu Anda.</li>
            @endforelse
        </ul>
    </div>
</x-layouts.app>
