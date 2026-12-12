<x-layouts.app title="Modul">
    <x-page-head title="Modul" meta="Modul yang terpasang di aplikasi. Modul yang dimatikan hilang dari menu web dan aplikasi Android, halamannya tertutup, tetapi datanya tetap tersimpan dan kembali saat modul diaktifkan lagi." />

    <form method="POST" action="{{ route('superuser.modules.update') }}" class="grid gap-3" data-superuser>
        @csrf
        @method('PUT')
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Modul terpasang</h2><span class="text-xs text-muted">{{ count($modules) }} modul · modul baru di folder Modules muncul di sini dengan sendirinya</span></div>
            <ul class="divide-y divide-line-2">
                @foreach ($modules as $module)
                    <li>
                        <label @class(['flex items-start gap-4 px-5 py-4', 'cursor-pointer hover:bg-mist/60' => ! $module['core']])>
                            <span @class(['flex size-10 shrink-0 items-center justify-center rounded-full', 'bg-fiber-soft text-fiber-ink' => $module['active'], 'bg-pill text-muted' => ! $module['active']])><x-icon :name="$module['icon']" class="size-5" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-2 font-medium">{{ $module['label'] }}
                                    <span class="font-mono text-xs font-normal text-muted">{{ $module['alias'] }}</span>
                                    @if ($module['core'])<span class="rounded-full bg-pill px-2 text-[11px] font-normal text-muted">modul inti</span>@endif
                                    <span @class(['rounded-full px-2 text-[11px] font-normal', 'bg-fiber-soft text-fiber-ink' => $module['active'], 'bg-danger/10 text-danger' => ! $module['active']])>{{ $module['active'] ? 'aktif' : 'nonaktif' }}</span>
                                </span>
                                <span class="mt-0.5 block text-sm text-muted">{{ $module['summary'] }}</span>
                            </span>
                            @if ($module['core'])
                                <input type="hidden" name="modules[]" value="{{ $module['alias'] }}">
                                <span class="mt-1 flex items-center gap-1 text-xs text-muted"><x-icon name="lock" class="size-3.5" />Selalu aktif</span>
                            @else
                                <input type="checkbox" class="check mt-1" name="modules[]" value="{{ $module['alias'] }}" @checked($module['active']) aria-label="Aktifkan modul {{ $module['label'] }}">
                            @endif
                        </label>
                    </li>
                @endforeach
            </ul>
        </section>
        <div class="flex justify-end"><button class="btn btn-primary">Simpan modul</button></div>
    </form>

    @php($links = $connections->links())
    <form method="POST" action="{{ route('superuser.modules.links.update') }}" class="mt-6 grid gap-3" data-superuser>
        @csrf
        @method('PUT')
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Standalone atau terhubung</h2><span class="text-xs text-muted">Modul standalone berjalan sendiri tanpa memakai data modul lain</span></div>
            <ul class="divide-y divide-line-2">
                @foreach ($connections->connectable() as $alias)
                    @php($standalone = $connections->standalone($alias))
                    @php($partners = collect($links)->filter(fn ($link) => in_array($alias, $link['modules'], true))->map(fn ($link) => $link['labels'][$link['modules'][0] === $alias ? 1 : 0])->implode(', '))
                    <li class="flex flex-wrap items-center gap-4 px-5 py-4">
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">{{ $connections->label($alias) }}</span>
                            <span class="block text-sm text-muted">Bisa terhubung ke {{ $partners }}</span>
                        </span>
                        <fieldset class="flex gap-2">
                            <legend class="sr-only">Mode {{ $connections->label($alias) }}</legend>
                            <label class="choice"><input type="radio" class="check" name="mode[{{ $alias }}]" value="linked" @checked(! $standalone)><span>Terhubung</span></label>
                            <label class="choice"><input type="radio" class="check" name="mode[{{ $alias }}]" value="standalone" @checked($standalone)><span>Standalone</span></label>
                        </fieldset>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Hubungan antar modul</h2><span class="text-xs text-muted">Matikan satu hubungan saja tanpa membuat modulnya standalone</span></div>
            <ul class="divide-y divide-line-2">
                @foreach ($links as $key => $link)
                    <li>
                        <label class="flex cursor-pointer items-start gap-4 px-5 py-4 hover:bg-mist/60">
                            <span class="min-w-0 flex-1">
                                <span class="flex flex-wrap items-center gap-2 font-medium">{{ $link['labels'][0] }} ↔ {{ $link['labels'][1] }}
                                    @if ($link['working'])
                                        <span class="rounded-full bg-fiber-soft px-2 text-[11px] font-normal text-fiber-ink">terhubung</span>
                                    @elseif (! $link['on'])
                                        <span class="rounded-full bg-pill px-2 text-[11px] font-normal text-muted">dimatikan</span>
                                    @else
                                        <span class="rounded-full bg-danger/10 px-2 text-[11px] font-normal text-danger">tidak berjalan: {{ $link['reason'] }}</span>
                                    @endif
                                </span>
                                <span class="mt-0.5 block text-sm text-muted">{{ $link['detail'] }}</span>
                            </span>
                            <input type="checkbox" class="check mt-1" name="links[]" value="{{ $key }}" @checked($link['on']) aria-label="Hubungkan {{ $link['labels'][0] }} dengan {{ $link['labels'][1] }}">
                        </label>
                    </li>
                @endforeach
            </ul>
            <p class="hint border-t border-line-2 px-5 py-3">Data yang sudah tertaut tetap tersimpan. Saat hubungan dimatikan, pilihan dan tampilan Project atau Accounting di modul itu disembunyikan, dan muncul lagi saat dihubungkan kembali.</p>
        </section>
        <div class="flex justify-end"><button class="btn btn-primary">Simpan hubungan modul</button></div>
    </form>
</x-layouts.app>
