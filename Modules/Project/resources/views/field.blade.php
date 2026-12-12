@php
    use App\Services\ProjectFieldWork;

    $canField = auth()->user()->can('project.field.manage') && in_array($project->status, \App\Models\Project::OPEN, true);
    $canFieldEdit = auth()->user()->can('project.field.manage');
    $qty = fn ($milli) => ProjectFieldWork::quantity($milli);
    $formatDate = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y') : '—';
    $openForm = $errors->any() ? old('_form') : null;
    $sectionLink = fn (string $name) => route('project.show', [$project, 'tab' => 'field', 'section' => $name]);
    $sections = [
        'progress' => ['Progres harian', null],
        'orders' => ['Work Order', $fieldSummary['open_orders'] ?: null],
        'issues' => ['Kendala', $fieldSummary['open_issues'] ?: null],
    ];
    $statusTone = ['open' => 'bg-mist text-muted', 'in_progress' => 'bg-fiber-soft text-fiber-ink', 'done' => 'bg-ok-soft text-ok', 'cancelled' => 'bg-mist text-muted line-through'];
    $severityTone = ['low' => 'bg-mist text-muted', 'medium' => 'bg-amber-soft text-amber-ink', 'high' => 'bg-danger/10 text-danger'];
    $blankOrder = ['_method' => 'POST', 'order_id' => '', 'type' => 'install', 'title' => '', 'project_area_id' => '', 'project_team_id' => '', 'employee_id' => '', 'location' => '', 'scheduled_on' => today()->toDateString(), 'notes' => '', 'status' => 'open', 'completed_on' => '', 'heading' => 'Buat Work Order'];
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan lapangan">
    <x-stat label="Progres fisik" icon="check" suffix="%" :value="$fieldSummary['physical'] ?? 0" :href="route('project.show', [$project, 'tab' => 'work'])" :order="0">{{ $fieldSummary['items'] }} pekerjaan</x-stat>
    <x-stat label="WO berjalan" icon="flow" :value="$fieldSummary['open_orders']" :href="$sectionLink('orders')" :order="1">{{ $fieldSummary['done_orders'] }} WO selesai</x-stat>
    <x-stat label="Kendala terbuka" icon="report" :value="$fieldSummary['open_issues']" :href="$sectionLink('issues')" :order="2" :alert="$fieldSummary['high_issues'] > 0">{{ $fieldSummary['high_issues'] }} tingkat tinggi</x-stat>
    <x-stat label="Laporan hari ini" icon="calendar" :value="$fieldSummary['today_reports']" :href="$sectionLink('progress')" :order="3">{{ today()->translatedFormat('j M Y') }}</x-stat>
</section>

@foreach (['project', 'order'] as $key)
    @error($key)<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror
@endforeach

<div class="panel">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-2 pr-3">
        <nav class="tabs border-0" aria-label="Bagian lapangan">
            @foreach ($sections as $name => [$label, $badge])
                <a class="tab" href="{{ $sectionLink($name) }}" @if ($section === $name) aria-current="page" @endif>{{ $label }}@if ($badge)<span class="num ml-1.5 rounded-full bg-fiber-soft px-1.5 text-[11px] font-semibold text-fiber-ink">{{ $badge }}</span>@endif</a>
            @endforeach
        </nav>
        @if ($canField)
            @if ($section === 'progress')
                <button type="button" class="btn btn-primary my-2" data-open="report-dialog"><x-icon name="plus" class="size-4" />Lapor progres</button>
            @elseif ($section === 'orders')
                <button type="button" class="btn btn-primary my-2" data-open="order-dialog" data-action="{{ route('project.field-orders.store', $project) }}" data-fill="{{ json_encode($blankOrder) }}"><x-icon name="plus" class="size-4" />Buat WO</button>
            @else
                <button type="button" class="btn btn-primary my-2" data-open="issue-dialog"><x-icon name="plus" class="size-4" />Catat kendala</button>
            @endif
        @endif
    </div>

    @if ($section === 'progress')
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Tanggal</th><th>Pekerjaan</th><th class="text-right">Volume</th><th>Regu / WO</th><th>Bukti</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            <tbody>
                @forelse ($reports as $report)
                    <tr>
                        <td class="whitespace-nowrap">{{ $formatDate($report->report_date) }}<span class="block text-xs text-muted">{{ $report->reporter_name ?? '—' }}</span></td>
                        <td class="min-w-52">
                            <span class="font-semibold">{{ $report->item_name ?? 'Catatan lapangan' }}</span>
                            @if ($report->notes)<span class="block text-sm text-muted">{{ $report->notes }}</span>@endif
                        </td>
                        <td class="num text-right whitespace-nowrap">{{ $report->item_name ? $qty($report->volume_milli).' '.$report->unit : '—' }}</td>
                        <td class="text-sm">{{ $report->team_name ?? '—' }}@if ($report->order_number)<span class="block text-xs text-muted">{{ $report->order_number }}</span>@endif</td>
                        <td>
                            <div class="flex items-center gap-2">
                                @if ($report->photo_path)
                                    <a href="{{ route('project.progress.photo', [$project, $report->id]) }}" target="_blank" rel="noopener" class="block size-11 overflow-hidden rounded ring-1 ring-line-2" title="Lihat foto">
                                        <img src="{{ route('project.progress.photo', [$project, $report->id]) }}" alt="Foto progres {{ $formatDate($report->report_date) }}" class="size-full object-cover" loading="lazy">
                                    </a>
                                @endif
                                @if ($report->latitude !== null)
                                    <a class="link text-xs whitespace-nowrap" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ number_format((float) $report->latitude, 7, '.', '') }},{{ number_format((float) $report->longitude, 7, '.', '') }}"><x-icon name="pin" class="inline size-3.5" />Peta</a>
                                @endif
                                @if (! $report->photo_path && $report->latitude === null)<span class="text-muted">—</span>@endif
                            </div>
                        </td>
                        <td class="text-right">
                            @if ($canFieldEdit && ((int) $report->reported_by === auth()->id() || auth()->user()->can('project.manage')))
                                <form method="POST" action="{{ route('project.progress.destroy', [$project, $report->id]) }}" data-confirm="Hapus laporan progres ini?">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon" aria-label="Hapus laporan"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10! text-center text-muted">{{ $workItemChoices ? 'Belum ada laporan progres.' : 'Belum ada laporan progres. Susun daftar pekerjaan di tab Pekerjaan supaya volume terpasang bisa dihitung.' }}</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($reports->hasPages())<div class="p-4">{{ $reports->links() }}</div>@endif
    @elseif ($section === 'orders')
        <form method="GET" data-filter class="flex flex-wrap items-center gap-2 border-b border-line-2 px-4 py-3">
            <input type="hidden" name="tab" value="field"><input type="hidden" name="section" value="orders">
            <x-select name="type" :options="ProjectFieldWork::ORDER_TYPES" :value="$filters['type'] ?? null" empty="Semua jenis" class="input-sm w-auto" aria-label="Jenis WO" />
            <x-select name="status" :options="ProjectFieldWork::ORDER_STATUSES" :value="$filters['status'] ?? null" empty="Semua status" class="input-sm w-auto" aria-label="Status WO" />
            <button class="btn" type="submit">Tampilkan</button>
        </form>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>WO</th><th>Jadwal</th><th>Dikerjakan oleh</th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            <tbody>
                @forelse ($fieldOrders as $order)
                    <tr>
                        <td class="min-w-56">
                            <span class="num font-semibold">{{ $order->number }}</span> <span class="pill text-xs">{{ ProjectFieldWork::ORDER_TYPES[$order->type] ?? $order->type }}</span>
                            <span class="block">{{ $order->title }}</span>
                            <span class="block text-xs text-muted">{{ implode(' · ', array_filter([$order->area_code, $order->location])) ?: '' }}</span>
                        </td>
                        <td class="whitespace-nowrap">{{ $formatDate($order->scheduled_on) }}@if ($order->completed_on)<span class="block text-xs text-ok">Selesai {{ $formatDate($order->completed_on) }}</span>@endif</td>
                        <td class="text-sm">{{ $order->technician_name ?? '—' }}@if ($order->team_name)<span class="block text-xs text-muted">{{ $order->team_name }}</span>@endif</td>
                        <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap {{ $statusTone[$order->status] ?? '' }}">{{ ProjectFieldWork::ORDER_STATUSES[$order->status] ?? $order->status }}</span></td>
                        <td>
                            @if ($canFieldEdit)
                                <div class="flex justify-end gap-1">
                                    @if (in_array($order->status, ['open', 'in_progress'], true))
                                        <form method="POST" action="{{ route('project.field-orders.complete', [$project, $order->id]) }}">
                                            @csrf @method('PATCH')
                                            <button class="btn whitespace-nowrap"><x-icon name="check" class="size-4" />Selesai</button>
                                        </form>
                                    @endif
                                    <button type="button" class="btn-icon" aria-label="Ubah {{ $order->number }}" data-open="order-dialog" data-action="{{ route('project.field-orders.update', [$project, $order->id]) }}"
                                        data-fill="{{ json_encode(['_method' => 'PUT', 'order_id' => $order->id, 'type' => $order->type, 'title' => $order->title, 'project_area_id' => $order->project_area_id, 'project_team_id' => $order->project_team_id, 'employee_id' => $order->employee_id, 'location' => $order->location, 'scheduled_on' => $order->scheduled_on, 'notes' => $order->notes, 'status' => $order->status, 'completed_on' => $order->completed_on, 'heading' => 'Ubah '.$order->number]) }}"><x-icon name="edit" class="size-4" /></button>
                                    @if ($order->status !== 'done')
                                        <form method="POST" action="{{ route('project.field-orders.destroy', [$project, $order->id]) }}" data-confirm="Hapus {{ $order->number }}?">
                                            @csrf @method('DELETE')
                                            <button class="btn-icon" aria-label="Hapus {{ $order->number }}"><x-icon name="trash" class="size-4" /></button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-10! text-center text-muted">Belum ada Work Order{{ ($filters['status'] ?? null) || ($filters['type'] ?? null) ? ' dengan saringan ini' : '' }}. WO selesai dihitung otomatis untuk Bonus WO di Payroll HRIS.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($fieldOrders->hasPages())<div class="p-4">{{ $fieldOrders->links() }}</div>@endif
    @else
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Kendala</th><th>Tingkat</th><th>Dilaporkan</th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            <tbody>
                @forelse ($issues as $issue)
                    <tr @class(['text-muted' => $issue->status === 'resolved'])>
                        <td class="min-w-56">
                            <span class="font-semibold">{{ $issue->title }}</span>@if ($issue->area_code)<span class="ml-1 text-xs text-muted">{{ $issue->area_code }}</span>@endif
                            @if ($issue->description)<span class="block text-sm text-muted">{{ $issue->description }}</span>@endif
                            @if ($issue->resolution)<span class="block text-sm text-ok">Penyelesaian: {{ $issue->resolution }}</span>@endif
                        </td>
                        <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $severityTone[$issue->severity] ?? '' }}">{{ ProjectFieldWork::SEVERITIES[$issue->severity] ?? $issue->severity }}</span></td>
                        <td class="whitespace-nowrap">{{ $formatDate($issue->reported_on) }}<span class="block text-xs text-muted">{{ $issue->reporter_name ?? '—' }}</span></td>
                        <td class="whitespace-nowrap">{{ $issue->status === 'resolved' ? 'Selesai '.$formatDate($issue->resolved_on) : 'Terbuka' }}</td>
                        <td>
                            @if ($canFieldEdit)
                                <div class="flex justify-end gap-1">
                                    @if ($issue->status === 'open')
                                        <button type="button" class="btn whitespace-nowrap" data-open="resolve-dialog" data-action="{{ route('project.issues.update', [$project, $issue->id]) }}" data-fill="{{ json_encode(['issue_id' => $issue->id, 'resolution' => '', 'heading' => $issue->title]) }}"><x-icon name="check" class="size-4" />Selesaikan</button>
                                    @else
                                        <form method="POST" action="{{ route('project.issues.update', [$project, $issue->id]) }}">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="status" value="open">
                                            <button class="btn whitespace-nowrap">Buka lagi</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('project.issues.destroy', [$project, $issue->id]) }}" data-confirm="Hapus kendala {{ $issue->title }}?">
                                        @csrf @method('DELETE')
                                        <button class="btn-icon" aria-label="Hapus {{ $issue->title }}"><x-icon name="trash" class="size-4" /></button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-10! text-center text-muted">Belum ada kendala lapangan.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($issues->hasPages())<div class="p-4">{{ $issues->links() }}</div>@endif
    @endif
</div>

@if ($canFieldEdit && $section === 'progress')
    <dialog id="report-dialog" class="box max-w-xl" aria-label="Lapor progres harian" @if ($openForm === 'report') data-autoopen @endif>
        <form method="POST" action="{{ route('project.progress.store', $project) }}" enctype="multipart/form-data" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="report">
            <h2 class="text-base font-bold">Lapor progres harian</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="report_date" label="Tanggal"><x-input name="report_date" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                @if ($teamChoices)
                    <x-field name="project_team_id" label="Regu" optional><x-select name="project_team_id" :options="$teamChoices" empty="Pilih regu" /></x-field>
                @endif
                <x-field name="project_work_item_id" label="Pekerjaan" optional class="sm:col-span-2" :hint="$workItemChoices ? null : 'Belum ada daftar pekerjaan; laporan disimpan sebagai catatan.'">
                    <x-select name="project_work_item_id" :options="$workItemChoices" empty="Hanya catatan" />
                </x-field>
                <x-field name="volume" label="Volume terpasang" optional hint="Isi bila memilih pekerjaan, misalnya 120,5."><x-input name="volume" inputmode="decimal" maxlength="20" class="num" /></x-field>
                @if ($orderChoices)
                    <x-field name="project_field_order_id" label="Work Order" optional><x-select name="project_field_order_id" :options="$orderChoices" empty="Tanpa WO" /></x-field>
                @endif
                <x-field name="notes" label="Catatan" optional class="sm:col-span-2"><textarea id="notes" name="notes" rows="2" maxlength="500" class="input">{{ old('notes') }}</textarea></x-field>
                <x-field name="photo" label="Foto bukti" optional hint="Dari kamera atau galeri. Foto otomatis dikecilkan.">
                    <input id="photo" name="photo" type="file" accept="image/*" capture="environment" class="input min-w-0 py-1.5 text-sm">
                </x-field>
                <div data-geo>
                    <span class="label">Koordinat <span class="font-normal text-muted">(opsional)</span></span>
                    <input type="hidden" name="latitude" value="{{ old('latitude') }}" data-geo-lat>
                    <input type="hidden" name="longitude" value="{{ old('longitude') }}" data-geo-lng>
                    <button type="button" class="btn w-full justify-center" data-geo-button><x-icon name="pin" class="size-4" />Ambil lokasi saya</button>
                    <p class="hint mt-1" data-geo-status>{{ old('latitude') ? old('latitude').', '.old('longitude') : 'Belum diambil.' }}</p>
                    @error('latitude')<p class="error">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan laporan</button></div>
        </form>
    </dialog>

@elseif ($canFieldEdit && $section === 'orders')
    <dialog id="order-dialog" class="box max-w-xl" aria-label="Work Order" @if ($openForm === 'order') data-autoopen @endif>
        <form method="POST" action="{{ old('order_id') ? route('project.field-orders.update', [$project, (int) old('order_id')]) : route('project.field-orders.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="order">
            <input type="hidden" name="_method" value="{{ old('order_id') ? 'PUT' : 'POST' }}">
            <input type="hidden" name="order_id" value="{{ old('order_id') }}">
            <h2 class="text-base font-bold" data-text="heading">{{ old('order_id') ? 'Ubah Work Order' : 'Buat Work Order' }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="type" label="Jenis WO"><x-select name="type" :options="ProjectFieldWork::ORDER_TYPES" value="install" required /></x-field>
                <x-field name="scheduled_on" label="Jadwal"><x-input name="scheduled_on" type="date" :value="today()->toDateString()" required /></x-field>
                <x-field name="title" label="Pekerjaan" class="sm:col-span-2"><x-input name="title" maxlength="160" placeholder="Pasang baru pelanggan Bpk. Andi" required /></x-field>
                <x-field name="location" label="Alamat / lokasi" optional class="sm:col-span-2"><x-input name="location" maxlength="255" placeholder="Jl. Melati No. 5, ODP-MLT-03" /></x-field>
                <x-field name="project_area_id" label="Area / cluster" optional><x-select name="project_area_id" :options="$areaChoices" empty="Tanpa area" /></x-field>
                @if ($hrisLinked)
                    <x-field name="project_team_id" label="Regu" optional><x-select name="project_team_id" :options="$teamChoices" empty="Pilih regu" /></x-field>
                    <x-field name="employee_id" label="Teknisi" optional hint="WO tanpa teknisi dihitung untuk semua anggota regu."><x-select name="employee_id" :options="$employeeChoices" empty="Pilih teknisi" /></x-field>
                @endif
                <x-field name="status" label="Status"><x-select name="status" :options="ProjectFieldWork::ORDER_STATUSES" value="open" /></x-field>
                <x-field name="completed_on" label="Tanggal selesai" optional hint="Kosongkan untuk hari ini bila status Selesai."><x-input name="completed_on" type="date" :max="today()->toDateString()" /></x-field>
                <x-field name="notes" label="Catatan" optional class="sm:col-span-2"><x-input name="notes" maxlength="500" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan WO</button></div>
        </form>
    </dialog>

@elseif ($canFieldEdit && $section === 'issues')
    <dialog id="issue-dialog" class="box max-w-xl" aria-label="Catat kendala" @if ($openForm === 'issue') data-autoopen @endif>
        <form method="POST" action="{{ route('project.issues.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="issue">
            <h2 class="text-base font-bold">Catat kendala lapangan</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="title" label="Kendala" class="sm:col-span-2" input-id="issue_title"><input id="issue_title" name="title" class="input" maxlength="160" placeholder="Izin galian belum keluar" value="{{ old('_form') === 'issue' ? old('title') : '' }}" required></x-field>
                <x-field name="severity" label="Tingkat"><x-select name="severity" :options="ProjectFieldWork::SEVERITIES" value="medium" required /></x-field>
                <x-field name="reported_on" label="Tanggal"><x-input name="reported_on" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                <x-field name="project_area_id" label="Area / cluster" optional input-id="issue_area"><x-select name="project_area_id" id="issue_area" :options="$areaChoices" empty="Tanpa area" /></x-field>
                <x-field name="description" label="Rincian" optional class="sm:col-span-2"><textarea id="description" name="description" rows="3" maxlength="1000" class="input">{{ old('description') }}</textarea></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan kendala</button></div>
        </form>
    </dialog>

    <dialog id="resolve-dialog" class="box" aria-label="Selesaikan kendala" @if ($openForm === 'resolve') data-autoopen @endif>
        <form method="POST" action="{{ old('issue_id') ? route('project.issues.update', [$project, (int) old('issue_id')]) : '#' }}" class="p-4">
            @csrf @method('PUT')
            <input type="hidden" name="_form" value="resolve">
            <input type="hidden" name="issue_id" value="{{ old('issue_id') }}">
            <input type="hidden" name="status" value="resolved">
            <h2 class="text-base font-bold">Selesaikan kendala</h2>
            <p class="text-sm text-muted" data-text="heading"></p>
            <div class="mt-4"><x-field name="resolution" label="Cara penyelesaian"><textarea id="resolution" name="resolution" rows="3" maxlength="500" class="input" required>{{ old('resolution') }}</textarea></x-field></div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Tandai selesai</button></div>
        </form>
    </dialog>
@endif
