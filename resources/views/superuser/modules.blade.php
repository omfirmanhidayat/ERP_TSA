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
</x-layouts.app>
