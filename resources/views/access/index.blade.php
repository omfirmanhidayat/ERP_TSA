@php
    use App\Http\Controllers\AccessController;
    $me = auth()->user();
    $editable = fn ($role) => $role->name !== AccessController::SUPER && ($isSuper || ! $role->permissions->contains('name', AccessController::MANAGE));
@endphp
<x-layouts.app title="Role & akses">
    <x-page-head title="Role & akses" meta="Atur menu dan tindakan yang boleh dipakai setiap role, lalu tentukan role setiap akun. Perubahan berlaku saat halaman berikutnya dibuka, di web maupun aplikasi Android.">
        @if ($tab === 'roles')<button type="button" class="btn" data-open="role-dialog" data-action="{{ route('access.roles.store') }}" data-fill="{{ json_encode(['_method' => 'POST', 'name' => '', 'heading' => 'Tambah role']) }}"><x-icon name="plus" class="size-4" />Tambah role</button>@endif
    </x-page-head>

    <nav class="tabs mb-3" aria-label="Bagian">
        <a class="tab" href="{{ route('access.index') }}" @if ($tab === 'roles') aria-current="true" @endif>Akses per role</a>
        <a class="tab" href="{{ route('access.index', ['tab' => 'accounts']) }}" @if ($tab === 'accounts') aria-current="true" @endif>Akun & role</a>
    </nav>
    @error('role')<p class="error mb-3">{{ $message }}</p>@enderror
    @error('roles')<p class="error mb-3">{{ $message }}</p>@enderror

    @if ($tab === 'roles')
        <nav class="tabs panel mb-3" aria-label="Modul akses">
            @foreach ($moduleTabs as $key => $label)
                <a class="tab" href="{{ route('access.index', ['module' => $key]) }}" @if ($key === $module) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        @unless ($isSuper)
            <p class="mb-3 rounded-md border border-line-2 bg-mist px-4 py-2.5 text-[13px] text-muted">Super Admin dan role yang bisa mengatur akses hanya bisa diubah oleh Super Admin.</p>
        @endunless
        <form method="POST" action="{{ route('access.permissions') }}" class="panel">
            @csrf
            @method('PUT')
            <input type="hidden" name="module" value="{{ $module }}">
            <div class="table-wrap max-h-[70vh] overflow-auto">
                <table class="table">
                    <thead class="sticky top-0 z-10 bg-surface">
                        <tr>
                            <th class="sticky left-0 z-10 min-w-64 bg-surface">Akses {{ $moduleTabs[$module] }}</th>
                            @foreach ($roles as $role)
                                <th class="min-w-24 text-center align-bottom">
                                    <span class="block font-semibold text-ink normal-case">{{ $role->name }}</span>
                                    <span class="num block text-[11px] font-normal normal-case">{{ $role->users_count }} akun</span>
                                    @if (! in_array($role->name, AccessController::BUILT_IN, true) && $editable($role))
                                        <button type="button" class="mt-1 text-[11px] font-semibold text-fiber-ink normal-case hover:underline" data-open="role-dialog" data-action="{{ route('access.roles.update', $role) }}" data-fill="{{ json_encode(['_method' => 'PUT', 'name' => $role->name, 'heading' => 'Ubah role '.$role->name]) }}">Ubah</button>
                                    @endif
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($catalog as $group => $permissions)
                            <tr><td colspan="{{ $roles->count() + 1 }}" class="bg-mist/60 py-1.5! text-xs font-bold tracking-wide text-muted uppercase">{{ $group }}</td></tr>
                            @foreach ($permissions as $permission => [$label, $opens])
                                <tr>
                                    <td class="sticky left-0 bg-surface"><b class="font-semibold">{{ $label }}</b><span class="block text-xs text-muted">{{ $opens }}</span></td>
                                    @foreach ($roles as $role)
                                        @php
                                            $locked = ! $editable($role) || ($permission === AccessController::MANAGE && ! $isSuper);
                                            $has = $role->name === AccessController::SUPER || $role->permissions->contains('name', $permission);
                                        @endphp
                                        <td class="text-center">
                                            <input type="checkbox" class="check" name="permissions[{{ $role->id }}][]" value="{{ $permission }}" aria-label="{{ $label }} untuk {{ $role->name }}" @checked($has) @disabled($locked)>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-2 px-4 py-3">
                <p class="text-xs text-muted">Perubahan berlaku untuk tab {{ $moduleTabs[$module] }}.</p>
                <button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan akses {{ $moduleTabs[$module] }}</button>
            </div>
        </form>

        @php
            $removable = $roles->filter(fn ($role) => ! in_array($role->name, AccessController::BUILT_IN, true) && $editable($role));
        @endphp
        @if ($removable->isNotEmpty())
            <section class="panel mt-3">
                <div class="panel-head"><h2 class="panel-title">Role tambahan</h2></div>
                <ul class="divide-y divide-line-2 text-[13px]">
                    @foreach ($removable as $role)
                        <li class="flex items-center gap-3 px-4 py-2.5">
                            <span class="flex-1"><b>{{ $role->name }}</b> <span class="text-muted">{{ $role->users_count }} akun, {{ $role->permissions->count() }} akses</span></span>
                            <form method="POST" action="{{ route('access.roles.destroy', $role) }}" data-confirm="Hapus role {{ $role->name }}?">@csrf @method('DELETE')<button class="btn-icon" aria-label="Hapus role {{ $role->name }}" title="Hapus"><x-icon name="trash" class="size-4" /></button></form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <dialog id="role-dialog" class="box" aria-label="Role">
            <form method="POST" action="{{ route('access.roles.store') }}" class="w-[22rem] max-w-full p-4">
                @csrf
                <input type="hidden" name="_method" value="POST">
                <h2 class="text-base font-bold" data-text="heading">Tambah role</h2>
                <x-field name="name" label="Nama role" hint="Misalnya CEO, CFO, CTO, atau Kepala Cabang." class="mt-4"><x-input name="name" required maxlength="60" /></x-field>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan</button></div>
            </form>
        </dialog>
    @else
        <div class="panel">
            <form class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3" method="GET">
                <input type="hidden" name="tab" value="accounts">
                <input class="input max-w-64" type="search" name="q" value="{{ $search }}" placeholder="Cari nama atau username">
                <select class="input max-w-48" name="role" onchange="this.form.submit()">
                    <option value="">Semua role</option>
                    @foreach ($roles as $role)<option value="{{ $role->name }}" @selected(request('role') === $role->name)>{{ $role->name }}</option>@endforeach
                    <option value="-" @selected(request('role') === '-')>Tanpa role</option>
                </select>
                <button class="btn">Cari</button>
            </form>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Akun</th><th>Karyawan</th><th>Role</th><th><span class="sr-only">Tindakan</span></th></tr></thead>
                    <tbody>
                        @forelse ($accounts as $account)
                            @php
                                $names = $account->roles->pluck('name');
                                $canEdit = ! $account->is($me) && $names->diff($assignable)->isEmpty();
                            @endphp
                            <tr>
                                <td class="min-w-48"><b>{{ $account->name }}</b><span class="block text-xs text-muted">{{ $account->username }}</span></td>
                                <td class="min-w-40">{{ $account->employee?->employee_number ?? '–' }}<span class="block text-xs text-muted">{{ $account->employee?->job_title }}</span></td>
                                <td class="min-w-48">
                                    @forelse ($names as $name)<span class="mr-1 mb-1 inline-block rounded bg-fiber-soft px-1.5 py-0.5 text-xs font-semibold text-fiber-ink">{{ $name }}</span>@empty<span class="text-muted">Tanpa role</span>@endforelse
                                </td>
                                <td class="text-right">
                                    @if ($canEdit)
                                        <button type="button" class="btn" data-open="account-dialog" data-action="{{ route('access.accounts.update', $account) }}" data-fill="{{ json_encode(['roles[]' => $names->all(), 'heading' => 'Role '.$account->name]) }}">Ubah role</button>
                                    @elseif ($account->is($me))
                                        <span class="text-xs text-muted">Akun Anda</span>
                                    @else
                                        <span class="text-xs text-muted">Hanya Super Admin</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-12! text-center text-muted">Tidak ada akun yang cocok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-pagination :paginator="$accounts" />
        </div>

        <dialog id="account-dialog" class="box" aria-label="Role akun">
            <form method="POST" action="#" class="w-[24rem] max-w-full p-4">
                @csrf
                @method('PUT')
                <h2 class="text-base font-bold" data-text="heading">Role akun</h2>
                <p class="mt-1 text-[13px] text-muted">Hapus centang untuk mencabut role. Akun tanpa role tetap bisa masuk dan memakai fitur karyawan.</p>
                <div class="mt-4 grid gap-2">
                    @foreach ($roles as $role)
                        <label @class(['flex items-center gap-2.5 text-[13px]', 'text-muted' => ! $assignable->contains($role->name)])>
                            <input type="checkbox" class="check" name="roles[]" value="{{ $role->name }}" @disabled(! $assignable->contains($role->name))>
                            {{ $role->name }}@unless ($assignable->contains($role->name))<span class="text-xs">(hanya Super Admin)</span>@endunless
                        </label>
                    @endforeach
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan role</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
