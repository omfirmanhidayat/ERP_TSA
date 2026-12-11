@php
    $canManage = \App\Services\InventoryAccess::can(auth()->user(), 'inventory.master.manage');
    $editingWh = old('warehouse_id');
    $openLoc = $errors->any() && old('warehouse_id') === null && old('rack') !== null || ($errors->any() && old('warehouse_id') !== null && old('bin') !== null);
    $openSync = $errors->any() && $errors->has('work_site_ids');
    $openWh = $errors->any() && ! $openLoc && ! $openSync;
    $blankWh = [
        '_method' => 'POST',
        'warehouse_form_id' => '',
        'heading' => 'Tambah gudang',
        'work_site_id' => '',
        'code' => '',
        'name' => '',
        'pic_employee_id' => '',
        'address' => '',
        'is_active' => true,
    ];
    $linkedSiteIds = $warehouses->pluck('work_site_id')->filter()->all();
@endphp
<x-layouts.app title="Gudang, Rak & Bin">
    <x-page-head title="Gudang &amp; Lokasi Rak/Bin" meta="Kelola gudang penyimpanan beserta lokasi kerja HRIS terkait dan sub-lokasi rak/bin.">
        @if ($canManage)
            <button type="button" class="btn" data-open="inv-wh-sync"><x-icon name="pin" class="size-4" />Ambil dari Lokasi Kerja</button>
            <button type="button" class="btn" data-open="inv-loc"><x-icon name="grid" class="size-4" />Tambah rak / bin</button>
            <button type="button" class="btn btn-primary" data-open="inv-wh" data-action="{{ route('inventory.master.warehouses.store') }}" data-fill="{{ json_encode($blankWh) }}"><x-icon name="plus" class="size-4" />Tambah gudang</button>
        @endif
    </x-page-head>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">Daftar Gudang &amp; Lokasi</h2>
            <span class="num text-[13px] text-muted">{{ $warehouses->count() }} gudang</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Gudang</th>
                        <th>Lokasi Kerja (HRIS)</th>
                        <th>PIC</th>
                        <th>Daftar Lokasi (Rak / Bin)</th>
                        <th><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($warehouses as $wh)
                        @php
                            $fill = [
                                '_method' => 'PUT',
                                'warehouse_form_id' => $wh->id,
                                'heading' => 'Sesuaikan '.$wh->name,
                                'work_site_id' => $wh->work_site_id ?? '',
                                'code' => $wh->code,
                                'name' => $wh->name,
                                'pic_employee_id' => $wh->pic_employee_id ?? '',
                                'address' => $wh->address ?? '',
                                'is_active' => (bool) $wh->is_active,
                            ];
                        @endphp
                        <tr @class(['text-muted' => ! $wh->is_active])>
                            <td class="font-mono text-xs font-semibold whitespace-nowrap">{{ $wh->code }}</td>
                            <td class="min-w-44"><b>{{ $wh->name }}</b><span class="block text-xs text-muted">{{ $wh->address ?: '–' }}</span></td>
                            <td class="whitespace-nowrap">
                                @if ($wh->workSite)
                                    <span class="pill">{{ $wh->workSite->code }} · {{ $wh->workSite->name }}</span>
                                @else
                                    <span class="text-xs text-muted">Belum ditautkan</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ $wh->pic?->full_name ?? '–' }}</td>
                            <td>
                                @if ($wh->locations->isNotEmpty())
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($wh->locations as $loc)
                                            <span class="pill">{{ $loc->label() }}</span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-xs text-muted">Belum ada rak/bin spesifik</span>
                                @endif
                            </td>
                            <td class="text-right whitespace-nowrap">
                                @if ($canManage)
                                    <button type="button" class="btn" data-open="inv-wh" data-action="{{ route('inventory.master.warehouses.update', $wh) }}" data-fill="{{ json_encode($fill) }}">Sesuaikan</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-12! text-center text-muted">Belum ada gudang terdaftar. Klik <b>Ambil dari Lokasi Kerja</b> atau <b>Tambah gudang</b>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($canManage)
        <dialog id="inv-wh" class="box max-w-lg" aria-label="Gudang Inventory" @if ($openWh) data-autoopen @endif>
            <form method="POST" action="{{ old('warehouse_form_id') ? route('inventory.master.warehouses.update', old('warehouse_form_id')) : route('inventory.master.warehouses.store') }}" class="p-5">
                @csrf
                <input type="hidden" name="_method" value="{{ old('warehouse_form_id') ? 'PUT' : 'POST' }}">
                <input type="hidden" name="warehouse_form_id" value="{{ old('warehouse_form_id') }}">
                <h2 class="text-base font-bold" data-text="heading">{{ old('warehouse_form_id') ? 'Sesuaikan gudang' : 'Tambah gudang' }}</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <x-field name="work_site_id" label="Lokasi kerja (HRIS)" optional class="sm:col-span-2" hint="Memilih lokasi kerja otomatis mengisi kode, nama, dan alamat gudang saat membuat gudang baru.">
                        <select id="wh_work_site_id" name="work_site_id" class="input" data-wh-site-select>
                            <option value="">— Tidak ditautkan ke lokasi kerja —</option>
                            @foreach ($workSites as $site)
                                <option value="{{ $site->id }}" data-code="{{ $site->code }}" data-name="{{ $site->name }}" data-address="{{ $site->address }}" @selected(old('work_site_id') == $site->id)>{{ $site->code }} — {{ $site->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="code" label="Kode gudang"><input id="wh_code" name="code" class="input font-mono uppercase" value="{{ old('code') }}" placeholder="WH-PUSAT"></x-field>
                    <x-field name="name" label="Nama gudang"><input id="wh_name" name="name" class="input" value="{{ old('name') }}" placeholder="Gudang Utama Jakarta"></x-field>
                    <x-field name="pic_employee_id" label="PIC gudang" optional class="sm:col-span-2">
                        <select id="pic_employee_id" name="pic_employee_id" class="input">
                            <option value="">Pilih PIC karyawan</option>
                            @foreach ($employees as $emp)
                                <option value="{{ $emp->id }}" @selected(old('pic_employee_id') == $emp->id)>{{ $emp->full_name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="address" label="Alamat gudang" optional class="sm:col-span-2"><input id="address" name="address" class="input" value="{{ old('address') }}"></x-field>
                    <label class="sm:col-span-2 flex items-center gap-2 text-[13px]"><input type="checkbox" class="check" name="is_active" value="1" @checked(old('_token') ? old('is_active') : true)> Gudang aktif digunakan</label>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan gudang</button></div>
            </form>
        </dialog>

        <dialog id="inv-wh-sync" class="box max-w-xl" aria-label="Ambil Gudang dari Lokasi Kerja" @if ($openSync) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.master.warehouses.sync-work-sites') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Ambil &amp; sesuaikan gudang dari Lokasi Kerja</h2>
                <p class="mt-1 text-[13px] text-muted">Pilih Lokasi Kerja HRIS yang aktif. Lokasi yang belum punya gudang akan dibuatkan otomatis (<span class="font-mono">WH-KODE</span>); yang sudah ada akan ditautkan.</p>
                @if ($workSites->isEmpty())
                    <p class="mt-4 text-sm text-muted">Belum ada Lokasi Kerja aktif di modul HRIS.</p>
                    <div class="mt-4 flex justify-end"><button type="button" class="btn" data-close>Tutup</button></div>
                @else
                    <div class="mt-3 flex items-center justify-between border-b border-line-2 pb-2 text-xs">
                        <label class="flex items-center gap-2 font-medium"><input type="checkbox" class="check" data-check-group="work_site_ids[]" checked> Pilih semua lokasi ({{ $workSites->count() }})</label>
                        <span class="text-muted">{{ count($linkedSiteIds) }} sudah tertaut</span>
                    </div>
                    <ul class="mt-2 grid max-h-72 gap-1.5 overflow-y-auto pr-1">
                        @foreach ($workSites as $site)
                            @php $alreadyLinked = in_array($site->id, $linkedSiteIds, true); @endphp
                            <li>
                                <label class="choice items-center justify-between gap-3">
                                    <span class="flex min-w-0 items-center gap-2.5">
                                        <input type="checkbox" class="check" name="work_site_ids[]" value="{{ $site->id }}" @checked(! $alreadyLinked || count($linkedSiteIds) === 0)>
                                        <span class="min-w-0">
                                            <b class="block truncate">{{ $site->code }} — {{ $site->name }}</b>
                                            <span class="block truncate text-xs text-muted">{{ $site->address ?: 'Tanpa alamat' }}</span>
                                        </span>
                                    </span>
                                    <span @class(['pill shrink-0', 'bg-ok-soft text-ok' => $alreadyLinked])>{{ $alreadyLinked ? 'Tertaut' : 'Baru / Sesuaikan' }}</span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Ambil &amp; sesuaikan gudang</button></div>
                @endif
            </form>
        </dialog>

        <dialog id="inv-loc" class="box max-w-lg" aria-label="Tambah Rak atau Bin" @if ($openLoc) data-autoopen @endif>
            <form method="POST" action="{{ route('inventory.master.locations.store') }}" class="p-5">
                @csrf
                <h2 class="text-base font-bold">Tambah rak / bin</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <x-field name="warehouse_id" label="Gudang" class="sm:col-span-2">
                        <select id="loc_wh" name="warehouse_id" class="input" required>
                            @foreach ($warehouses as $wh)
                                <option value="{{ $wh->id }}" @selected(old('warehouse_id') == $wh->id)>{{ $wh->code }} — {{ $wh->name }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field name="code" label="Kode lokasi"><input id="loc_code" name="code" class="input font-mono uppercase" value="{{ old('code') }}" placeholder="R1-B2" required></x-field>
                    <x-field name="name" label="Nama lokasi"><input id="loc_name" name="name" class="input" value="{{ old('name') }}" placeholder="Rak 1 Bin 2" required></x-field>
                    <x-field name="rack" label="Rak" optional><input id="rack" name="rack" class="input" value="{{ old('rack') }}" placeholder="R-01"></x-field>
                    <x-field name="bin" label="Bin" optional><input id="bin" name="bin" class="input" value="{{ old('bin') }}" placeholder="B-02"></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Tambah lokasi</button></div>
            </form>
        </dialog>

        <script>
            document.querySelector('[data-wh-site-select]')?.addEventListener('change', (event) => {
                const opt = event.target.selectedOptions[0];
                const form = event.target.closest('form');
                if (!opt?.value || !form) return;
                const isEdit = form.querySelector('[name="_method"]')?.value === 'PUT';
                if (!isEdit) {
                    const code = form.querySelector('[name="code"]');
                    const name = form.querySelector('[name="name"]');
                    if (code && !code.value) code.value = 'WH-' + (opt.dataset.code || '').toUpperCase();
                    if (name && !name.value) name.value = 'Gudang ' + (opt.dataset.name || '');
                }
                const addr = form.querySelector('[name="address"]');
                if (addr && !addr.value && opt.dataset.address) addr.value = opt.dataset.address;
            });
        </script>
    @endif
</x-layouts.app>
