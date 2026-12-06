@php
    use App\Models\ActivityLog;
    $filters = ['q', 'user', 'event', 'module', 'channel', 'from', 'until'];
    $eventColor = fn (string $event) => match ($event) {
        'login_failed' => 'text-danger', 'delete' => 'text-danger', 'login', 'logout' => 'text-muted', 'decide' => 'text-fiber-ink', 'create' => 'text-ok', default => 'text-amber-ink',
    };
@endphp
<x-layouts.app title="Log aktivitas">
    <x-page-head title="Log aktivitas" meta="Siapa melakukan apa, kapan, dan dari mana: masuk dan keluar akun, serta setiap perubahan data di web dan aplikasi Android. Hanya Super Admin yang bisa membuka halaman ini.">
        <a href="{{ route('superuser.activity.export', request()->query()) }}" class="btn"><x-icon name="download" class="size-4" />Unduh Excel</a>
    </x-page-head>

    <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Aktivitas hari ini" icon="activity" :value="$stats['today']" :order="0" :href="route('superuser.activity', ['from' => today()->format('Y-m-d')])">tercatat sejak pukul 00.00</x-stat>
        <x-stat label="Akun aktif hari ini" icon="users" :value="$stats['people']" :order="1">akun yang melakukan sesuatu</x-stat>
        <x-stat label="Lewat aplikasi" icon="phone" :value="$stats['app']" :order="2" :href="route('superuser.activity', ['channel' => 'app', 'from' => today()->format('Y-m-d')])">aktivitas hari ini dari Android</x-stat>
        <x-stat label="Gagal masuk" icon="warn" :value="$stats['failed']" :order="3" :alert="$stats['failed'] > 0" :href="route('superuser.activity', ['event' => 'login_failed', 'from' => today()->subDays(6)->format('Y-m-d')])">7 hari terakhir</x-stat>
    </div>

    <div class="panel">
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <label class="relative w-full sm:w-60"><span class="sr-only">Cari</span><x-icon name="search" class="absolute top-2.5 left-3 size-4 text-muted" /><input name="q" type="search" value="{{ request('q') }}" placeholder="Aktivitas, akun, data, alamat IP" class="input input-sm pl-9"></label>
            <select name="user" aria-label="Akun" class="input input-sm w-auto max-w-48">
                <option value="">Semua akun</option>
                @foreach ($accounts as $account)<option value="{{ $account->id }}" @selected((string) request('user') === (string) $account->id)>{{ $account->name }}</option>@endforeach
            </select>
            <select name="event" aria-label="Jenis" class="input input-sm w-auto">
                <option value="">Semua jenis</option>
                @foreach (ActivityLog::EVENTS as $key => $label)<option value="{{ $key }}" @selected(request('event') === $key)>{{ $label }}</option>@endforeach
            </select>
            <select name="module" aria-label="Modul" class="input input-sm w-auto">
                <option value="">Semua modul</option>
                @foreach (ActivityLog::MODULES as $key => $label)<option value="{{ $key }}" @selected(request('module') === $key)>{{ $label }}</option>@endforeach
            </select>
            <select name="channel" aria-label="Kanal" class="input input-sm w-auto">
                <option value="">Web dan aplikasi</option>
                @foreach (ActivityLog::CHANNELS as $key => $label)<option value="{{ $key }}" @selected(request('channel') === $key)>{{ $label }}</option>@endforeach
            </select>
            <label class="flex items-center gap-1.5 text-[13px] text-muted">Dari<input name="from" type="date" value="{{ request('from') }}" class="input input-sm w-auto"></label>
            <label class="flex items-center gap-1.5 text-[13px] text-muted">sampai<input name="until" type="date" value="{{ request('until') }}" class="input input-sm w-auto"></label>
            @if (request()->hasAny($filters))<a href="{{ route('superuser.activity') }}" class="text-[13px] font-semibold text-fiber hover:underline">Hapus saringan</a>@endif
            <span class="num text-[13px] text-muted sm:ml-auto">{{ number_format($logs->total(), 0, ',', '.') }} aktivitas</span>
        </form>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Waktu</th><th>Akun</th><th>Aktivitas</th><th>Modul</th><th>Kanal</th><th>Alamat IP</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="num whitespace-nowrap"><b class="font-semibold">{{ $log->created_at->translatedFormat('j M Y') }}</b><span class="block text-xs text-muted">{{ $log->created_at->format('H:i:s') }} · {{ $log->created_at->diffForHumans() }}</span></td>
                            <td class="min-w-40">
                                @if ($log->user)
                                    <a href="{{ route('superuser.activity', ['user' => $log->user_id]) }}" class="font-semibold hover:underline">{{ $log->user->name }}</a>
                                    <span class="block text-xs text-muted">{{ $log->user->primaryRoleName() ?? 'Tanpa role' }}</span>
                                @else
                                    <b class="font-semibold">{{ $log->actor ?? 'Tidak dikenal' }}</b><span class="block text-xs text-muted">{{ $log->actor ? 'Akun tidak ditemukan' : '' }}</span>
                                @endif
                            </td>
                            <td class="min-w-72">
                                <span class="text-[11px] font-bold tracking-wide uppercase {{ $eventColor($log->event) }}">{{ ActivityLog::EVENTS[$log->event] ?? $log->event }}</span>
                                <b class="block font-semibold">{{ $log->description }}@if ($log->subject)<span class="font-normal text-muted"> · {{ $log->subject }}</span>@endif</b>
                                @if ($log->result)<span class="block max-w-xl text-xs text-muted">{{ $log->result }}</span>@endif
                                @if ($log->properties || $log->user_agent)
                                    <details class="mt-1 text-xs">
                                        <summary class="cursor-pointer font-semibold text-fiber-ink">Rincian</summary>
                                        <dl class="mt-1.5 grid max-w-xl grid-cols-[9rem_minmax(0,1fr)] gap-x-3 gap-y-1 rounded-md border border-line-2 bg-mist/50 px-3 py-2">
                                            @foreach ($log->properties ?? [] as $field => $value)
                                                <dt class="truncate text-muted" title="{{ $field }}">{{ $field }}</dt><dd class="num break-words">{{ is_bool($value) ? ($value ? 'ya' : 'tidak') : ($value === null || $value === '' ? '–' : $value) }}</dd>
                                            @endforeach
                                            @if ($log->method)<dt class="text-muted">Alamat</dt><dd class="num break-all">{{ $log->method }} {{ $log->url }}</dd>@endif
                                            @if ($log->user_agent)<dt class="text-muted">Perangkat</dt><dd class="break-words">{{ $log->user_agent }}</dd>@endif
                                        </dl>
                                    </details>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ ActivityLog::MODULES[$log->module] ?? $log->module }}</td>
                            <td class="whitespace-nowrap"><span class="inline-flex items-center gap-1.5"><x-icon :name="$log->channel === 'app' ? 'phone' : 'monitor'" class="size-4 text-muted" />{{ ActivityLog::CHANNELS[$log->channel] ?? $log->channel }}</span></td>
                            <td class="num whitespace-nowrap text-muted">{{ $log->ip_address ?? '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada aktivitas{{ request()->hasAny($filters) ? ' yang cocok dengan saringan' : '' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())<div class="border-t border-line-2 px-4 py-3">{{ $logs->links() }}</div>@endif
    </div>
</x-layouts.app>
