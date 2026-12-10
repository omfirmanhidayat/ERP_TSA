@php
    use Illuminate\Support\Str;
    $display = function (array $column, mixed $value): ?string {
        if ($value === null) {
            return null;
        }

        return $column['secret'] ? '••••••' : (string) $value;
    };
    $sortUrl = fn (string $column) => request()->fullUrlWithQuery(['sort' => $column, 'dir' => $sort === $column && $direction === 'desc' ? 'asc' : 'desc', 'page' => null]);
@endphp
<x-layouts.app :title="$label">
    <x-page-head :title="$label" :meta="$table.' · '.number_format($rows->total(), 0, ',', '.').' baris · '.count($columns).' kolom'" :back="route('superuser.database.index')" back-label="Database">
        @if ($emptyable && $rows->total() > 0)
            <button type="button" class="btn btn-danger" data-open="empty-dialog"><x-icon name="trash" class="size-4" />Kosongkan tabel</button>
        @endif
    </x-page-head>

    @if ($locked)
        <p class="mb-3 flex items-start gap-2.5 rounded-md border border-line-2 bg-mist px-4 py-2.5 text-sm text-muted"><x-icon name="lock" class="mt-0.5 size-4" />Tabel ini hanya bisa dilihat: isinya menjaga akun, role, dan struktur aplikasi tetap berjalan. Ubah role dan akses lewat halaman <a href="{{ route('access.index') }}" class="link">Role & akses</a>.</p>
    @elseif (! $emptyable)
        <p class="mb-3 flex items-start gap-2.5 rounded-md border border-line-2 bg-mist px-4 py-2.5 text-sm text-muted"><x-icon name="warn" class="mt-0.5 size-4" />Data utama: baris bisa dihapus satu per satu, tetapi tabel tidak bisa dikosongkan sekaligus. Bila memungkinkan, hapus lewat menu aplikasi agar data terkait ikut dirapikan.</p>
    @endif

    <section class="panel" data-superuser>
        <div class="flex flex-wrap items-center gap-2 border-b border-line-2 px-5 py-3">
            <form method="GET" class="flex min-w-0 flex-1 gap-2" role="search">
                @if ($sort)<input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="dir" value="{{ $direction }}">@endif
                <label class="sr-only" for="cari-baris">Cari di tabel</label>
                <input id="cari-baris" type="search" name="q" value="{{ request('q') }}" class="input max-w-80" placeholder="Cari di semua kolom">
                <button class="btn"><x-icon name="search" class="size-4" />Cari</button>
            </form>
            @unless ($locked)
                <button type="submit" form="rows-form" class="btn" @disabled($rows->isEmpty())><x-icon name="trash" class="size-4" />Hapus yang dicentang</button>
            @endunless
        </div>
        @error('ids')<p class="error border-b border-line-2 px-5 py-2.5">{{ $message }}</p>@enderror

        <form id="rows-form" method="POST" action="{{ route('superuser.database.rows.destroy', $table) }}" data-confirm="Hapus baris yang dicentang dari {{ $label }}? Data ini tidak bisa dikembalikan.">
            @csrf
            @method('DELETE')
            <div class="table-wrap max-h-[68vh] overflow-auto">
                <table class="table">
                    <thead class="sticky top-0 z-10 bg-surface">
                        <tr>
                            @unless ($locked)<th class="w-0"><input type="checkbox" class="check" data-check-group="ids[]" aria-label="Centang semua baris di halaman ini"></th>@endunless
                            @foreach ($columns as $column)
                                <th>
                                    <a href="{{ $sortUrl($column['name']) }}" class="inline-flex items-center gap-1 hover:text-ink" title="Urutkan menurut {{ $column['name'] }}">
                                        <span class="font-mono normal-case">{{ $column['name'] }}</span>
                                        @if ($sort === $column['name'] || (! $sort && $column['name'] === $key))<x-icon name="down" :class="$direction === 'asc' ? 'size-3.5 rotate-180' : 'size-3.5'" />@endif
                                    </a>
                                    <span class="block text-[10px] font-normal text-muted/80 normal-case">{{ $column['type'] }}</span>
                                </th>
                            @endforeach
                            <th class="w-0"><span class="sr-only">Rincian</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php
                                $values = [];
                                foreach ($columns as $column) {
                                    $values[$column['name']] = $display($column, $row->{$column['name']} ?? null);
                                }
                                $id = $key ? (string) $row->{$key} : null;
                            @endphp
                            <tr>
                                @unless ($locked)<td><input type="checkbox" class="check" name="ids[]" value="{{ $id }}" aria-label="Centang baris {{ $id }}"></td>@endunless
                                @foreach ($columns as $column)
                                    @php $value = $values[$column['name']]; @endphp
                                    <td class="max-w-64 truncate whitespace-nowrap" @if ($value !== null && mb_strlen($value) > 40) title="{{ Str::limit($value, 500) }}" @endif>
                                        @if ($value === null)<span class="text-xs text-muted/70 italic">kosong</span>@else{{ Str::limit($value, 60) }}@endif
                                    </td>
                                @endforeach
                                <td><button type="button" class="btn-icon" data-open="row-dialog" data-fill="{{ json_encode(['heading' => $label.($id !== null ? ' #'.$id : '')] + array_map(fn ($value) => $value === null ? '—' : Str::limit($value, 2000), $values)) }}" aria-label="Lihat rincian baris {{ $id }}" title="Lihat rincian"><x-icon name="eye" class="size-4" /></button></td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($columns) + 2 }}" class="py-12 text-center text-sm text-muted">{{ request('q') ? 'Tidak ada baris yang cocok.' : 'Tabel ini kosong.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        @if ($rows->hasPages())<div class="border-t border-line-2 px-5 py-3">{{ $rows->links() }}</div>@endif
    </section>

    <dialog id="row-dialog" class="sheet" aria-labelledby="row-heading">
        <div class="flex items-center justify-between gap-3 border-b border-line-2 px-5 py-3">
            <h2 id="row-heading" class="text-base font-semibold" data-text="heading"></h2>
            <button type="button" class="btn-icon" data-close aria-label="Tutup"><x-icon name="x" class="size-4" /></button>
        </div>
        <dl class="divide-y divide-line-2 overflow-y-auto text-sm">
            @foreach ($columns as $column)
                <div class="grid gap-1 px-5 py-2.5 sm:grid-cols-[10rem_minmax(0,1fr)]">
                    <dt class="font-mono text-xs text-muted">{{ $column['name'] }}</dt>
                    <dd class="break-words whitespace-pre-wrap" data-text="{{ $column['name'] }}"></dd>
                </div>
            @endforeach
        </dl>
    </dialog>

    @if ($emptyable)
        <dialog id="empty-dialog" data-preserve-search class="box" aria-labelledby="empty-heading" @if ($errors->has('confirm')) data-autoopen @endif>
            <form method="POST" action="{{ route('superuser.database.empty', $table) }}" class="w-[26rem] max-w-full p-5" data-superuser>
                @csrf
                @method('DELETE')
                <div class="flex items-start gap-3.5">
                    <span class="confirm-icon is-danger"><x-icon name="warn" class="size-5" /></span>
                    <div>
                        <h2 id="empty-heading" class="text-base font-bold">Kosongkan {{ $label }}?</h2>
                        <p class="mt-1 text-sm text-muted">Semua {{ number_format($rows->total(), 0, ',', '.') }} baris akan dihapus dan tidak bisa dikembalikan. Ketik <b class="font-mono text-ink">{{ $table }}</b> untuk memastikan.</p>
                    </div>
                </div>
                <x-field name="confirm" label="Nama tabel" class="mt-4"><x-input name="confirm" autocomplete="off" spellcheck="false" class="font-mono" :data-confirm-name="$table" /></x-field>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="btn" data-close>Batal</button>
                    <button class="btn btn-danger" data-confirm-target><x-icon name="trash" class="size-4" />Kosongkan</button>
                </div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
