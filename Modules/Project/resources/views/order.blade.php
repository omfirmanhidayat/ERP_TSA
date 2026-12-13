@php
    use App\Services\ProjectFieldWork;
    use App\Services\ProjectOrders;
    use App\Services\ProjectWorkflow;

    $mine = request()->boolean('mine');
    $dateTime = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y H:i') : '—';
    $statusTone = ['inbox' => 'bg-mist text-muted', 'open' => 'bg-fiber-soft text-fiber-ink', 'in_progress' => 'bg-amber-soft text-amber-ink', 'pending' => 'bg-amber-soft text-amber-ink',
        'submitted' => 'bg-fiber-soft text-fiber-ink', 'rejected' => 'bg-danger-soft text-danger', 'done' => 'bg-ok-soft text-ok', 'cancelled' => 'bg-mist text-muted'];
    $photoKinds = $photos->groupBy('kind');
    $openForm = $errors->any() ? old('_form') : null;
    $noun = ProjectWorkflow::orderNoun($workflow);
    $checklist = $order->checklist ? (json_decode($order->checklist, true) ?: []) : [];
    $stepButtons = collect(['validate' => 'check', 'start' => 'flow', 'approve' => 'check', 'reopen' => 'flow'])->filter(fn ($icon, $step) => ($can[$step] ?? false) && in_array($order->status, ProjectOrders::STEPS[$step][0], true));
    $noteSteps = collect(['pending', 'reject', 'cancel'])->filter(fn ($step) => ($can[$step] ?? false) && in_array($order->status, ProjectOrders::STEPS[$step][0], true));
    $hidden = $mine ? '<input type="hidden" name="mine" value="1">' : '';
@endphp
<x-layouts.app :title="$order->number.' · '.$project->code">
    <x-page-head :title="$noun.' '.$order->number" :meta="$project->code.' · '.$project->name"
        :back="$mine ? route('project.my-orders') : route('project.show', [$project, 'tab' => 'field', 'section' => 'orders'])" :back-label="$mine ? 'WO Saya' : 'Daftar '.$noun" />

    @error('order')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="grid min-w-0 content-start gap-4">
            <section class="panel">
                <div class="panel-head">
                    <div class="min-w-0">
                        <h2 class="panel-title">{{ $order->title }}</h2>
                        <p class="text-xs text-muted">{{ implode(' · ', array_filter([ProjectFieldWork::ORDER_TYPES[$order->type] ?? $order->type, $rate?->name, $order->scope ? ProjectOrders::SCOPES[$order->scope] : null, $order->external_ref ? 'Ref ISP '.$order->external_ref : null])) }}</p>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap {{ $statusTone[$order->status] ?? '' }}">{{ ProjectFieldWork::ORDER_STATUSES[$order->status] ?? $order->status }}</span>
                </div>
                <dl class="grid gap-x-6 gap-y-3 p-4 text-sm sm:grid-cols-2">
                    @foreach (array_filter([
                        'Pelanggan' => implode(' · ', array_filter([$order->customer, $order->service_id ? 'ID '.$order->service_id : null])),
                        'Lokasi' => $order->location,
                        'Jadwal' => \Carbon\CarbonImmutable::parse($order->scheduled_on)->translatedFormat('j M Y'),
                        'Dilaporkan' => $order->reported_at ? $dateTime($order->reported_at) : null,
                        'Batas SLA' => $order->due_at ? $dateTime($order->due_at) : null,
                        'Respons pertama' => $order->responded_at ? $dateTime($order->responded_at) : null,
                        'Closing teknisi' => $order->submitted_at ? $dateTime($order->submitted_at) : null,
                        'Selesai' => $order->completed_at ? $dateTime($order->completed_at) : null,
                        'Pending / alasan' => $order->hold_reason,
                        'Catatan QC' => $order->qc_note,
                        'Penyebab & tindakan' => $order->cause,
                        'Ulang' => ($order->reschedule_count || $order->reject_count || $order->reopen_count) ? implode(' · ', array_filter([$order->reschedule_count ? $order->reschedule_count.'× jadwal ulang' : null, $order->reject_count ? $order->reject_count.'× ditolak QC' : null, $order->reopen_count ? $order->reopen_count.'× dibuka kembali' : null])) : null,
                    ]) as $label => $value)
                        <div><dt class="text-xs text-muted">{{ $label }}</dt><dd class="font-medium">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <div><h2 class="panel-title">Evidence</h2><p class="text-xs text-muted">Data teknis dan foto yang diperiksa QC sebelum {{ mb_strtolower($noun) }} dinyatakan selesai.</p></div>
                    @if ($missing === [])
                        <span class="rounded-full bg-ok-soft px-2 py-0.5 text-xs font-semibold text-ok">Lengkap</span>
                    @else
                        <span class="rounded-full bg-amber-soft px-2 py-0.5 text-xs font-semibold text-amber-ink">{{ count($missing) }} kurang</span>
                    @endif
                </div>
                @if ($missing !== [])
                    <p class="border-b border-line-2 px-4 py-2 text-xs text-amber-ink">Belum ada: {{ implode(', ', $missing) }}.</p>
                @endif
                <dl class="grid gap-x-6 gap-y-3 p-4 text-sm sm:grid-cols-3">
                    <div><dt class="text-xs text-muted">ODP / port</dt><dd class="font-medium">{{ ($pointChoices[$order->network_point_id] ?? '—').($order->odp_port ? ' · port '.$order->odp_port : '') }}</dd></div>
                    <div><dt class="text-xs text-muted">SN ONT</dt><dd class="num font-medium">{{ $order->ont_serial ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-muted">SN perangkat lama</dt><dd class="num font-medium">{{ $order->old_serial ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-muted">Redaman</dt><dd class="num font-medium">{{ $order->attenuation !== null ? rtrim(rtrim(number_format((float) $order->attenuation, 2, ',', ''), '0'), ',').' dBm' : '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-muted">Koordinat</dt><dd class="num font-medium">@if ($order->latitude)<a class="link" href="https://www.google.com/maps?q={{ $order->latitude }},{{ $order->longitude }}" target="_blank" rel="noopener">{{ $order->latitude }}, {{ $order->longitude }}</a>@else — @endif</dd></div>
                </dl>
                <div class="border-t border-line-2 p-4">
                    <h3 class="text-[13px] font-semibold">Foto</h3>
                    <ul class="mt-2 grid gap-3 sm:grid-cols-2">
                        @foreach (array_unique([...$required, ...$photoKinds->keys()->all()]) as $kind)
                            <li class="rounded-md p-2 ring-1 ring-line-2">
                                <p class="flex items-center justify-between text-xs font-semibold">{{ ProjectOrders::PHOTO_KINDS[$kind] ?? $kind }}@if (in_array($kind, $required, true) && ! $photoKinds->has($kind))<span class="text-amber-ink">Wajib</span>@endif</p>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">
                                    @foreach ($photoKinds->get($kind, collect()) as $photo)
                                        <span class="relative">
                                            <a href="{{ route('project.orders.photo', [$project, $photo->id]) }}" target="_blank"><img src="{{ route('project.orders.photo', [$project, $photo->id]) }}" alt="{{ ProjectOrders::PHOTO_KINDS[$kind] ?? $kind }}" class="size-20 rounded object-cover ring-1 ring-line-2" loading="lazy"></a>
                                            @if ($can['evidence'])
                                                <form method="POST" action="{{ route('project.orders.photo.destroy', [$project, $photo->id]) }}" class="absolute -top-1.5 -right-1.5" data-confirm="Hapus foto ini?">@csrf @method('DELETE'){!! $hidden !!}<button class="btn-icon size-6 bg-surface" aria-label="Hapus foto"><x-icon name="x" class="size-3" /></button></form>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
                @if ($checklistItems !== [])
                    <div class="border-t border-line-2 p-4">
                        <h3 class="text-[13px] font-semibold">Checklist</h3>
                        <ul class="mt-2 grid gap-1 text-sm">
                            @foreach ($checklistItems as $index => $item)
                                <li class="flex justify-between gap-2"><span>{{ $item }}</span><span @class(['font-semibold', 'text-ok' => ($checklist[$index] ?? null) === 'pass', 'text-danger' => ($checklist[$index] ?? null) === 'fail', 'text-muted' => ! isset($checklist[$index])])>{{ ['pass' => 'Sesuai', 'fail' => 'Tidak sesuai', 'na' => 'Tidak berlaku'][$checklist[$index] ?? ''] ?? 'Belum diisi' }}</span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($materials->isNotEmpty())
                    <div class="border-t border-line-2 p-4">
                        <h3 class="text-[13px] font-semibold">Material terpakai</h3>
                        <ul class="mt-2 grid gap-1 text-sm">
                            @foreach ($materials as $material)
                                <li class="flex items-center justify-between gap-2"><span>{{ $material->name }}</span>
                                    <span class="flex items-center gap-1"><span class="num font-semibold">{{ ProjectFieldWork::quantity($material->quantity_milli) }} {{ $material->unit }}</span>
                                        @if ($can['evidence'])<form method="POST" action="{{ route('project.orders.materials.destroy', [$project, $order->id, $material->id]) }}" data-confirm="Hapus {{ $material->name }}?">@csrf @method('DELETE'){!! $hidden !!}<button class="btn-icon size-7" aria-label="Hapus {{ $material->name }}"><x-icon name="trash" class="size-3.5" /></button></form>@endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($can['evidence'])
                    <form method="POST" action="{{ route('project.orders.evidence', [$project, $order->id]) }}" enctype="multipart/form-data" class="grid gap-4 border-t border-line-2 p-4 sm:grid-cols-2" data-geo>
                        @csrf {!! $hidden !!}
                        <input type="hidden" name="_form" value="evidence">
                        <h3 class="text-[13px] font-semibold sm:col-span-2">Isi evidence</h3>
                        @if ($pointChoices !== [])
                            <x-field name="network_point_id" label="ODP / ODC" optional><x-select name="network_point_id" :options="$pointChoices" :value="$order->network_point_id" empty="Pilih titik" /></x-field>
                        @endif
                        <x-field name="odp_port" label="Port ODP" optional><x-input name="odp_port" maxlength="10" :value="$order->odp_port" /></x-field>
                        <x-field name="ont_serial" label="SN ONT terpasang" optional><x-input name="ont_serial" maxlength="60" :value="$order->ont_serial" class="num uppercase" /></x-field>
                        <x-field name="old_serial" label="SN perangkat lama (bila diganti)" optional><x-input name="old_serial" maxlength="60" :value="$order->old_serial" class="num uppercase" /></x-field>
                        <x-field name="attenuation" label="Redaman (dBm)" optional><x-input name="attenuation" inputmode="decimal" maxlength="8" :value="$order->attenuation" placeholder="-21,5" class="num" /></x-field>
                        <div class="grid grid-cols-[1fr_1fr_auto] items-end gap-2 sm:col-span-2">
                            <x-field name="latitude" label="Latitude" optional><x-input name="latitude" inputmode="decimal" maxlength="14" :value="$order->latitude" class="num" data-geo-lat /></x-field>
                            <x-field name="longitude" label="Longitude" optional><x-input name="longitude" inputmode="decimal" maxlength="14" :value="$order->longitude" class="num" data-geo-lng /></x-field>
                            <button type="button" class="btn" data-geo-button><x-icon name="pin" class="size-4" />Lokasi saya</button>
                        </div>
                        <p class="text-xs text-muted sm:col-span-2" data-geo-status></p>
                        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2 sm:col-span-2">
                            <x-field name="photo_kind" label="Jenis foto" optional><x-select name="photo_kind" :options="ProjectOrders::PHOTO_KINDS" :value="collect($required)->first(fn ($kind) => ! $photoKinds->has($kind))" empty="Pilih jenis" /></x-field>
                            <x-field name="photos" label="Foto" optional><input id="photos" name="photos[]" type="file" accept="image/*" capture="environment" multiple class="input"></x-field>
                        </div>
                        @if ($checklistItems !== [])
                            <fieldset class="grid gap-1.5 sm:col-span-2"><legend class="text-[13px] font-semibold">Checklist</legend>
                                @foreach ($checklistItems as $index => $item)
                                    <label class="flex items-center justify-between gap-2 text-sm"><span>{{ $item }}</span>
                                        <select name="checklist[{{ $index }}]" class="input input-sm w-36"><option value="">—</option>@foreach (['pass' => 'Sesuai', 'fail' => 'Tidak sesuai', 'na' => 'Tidak berlaku'] as $value => $label)<option value="{{ $value }}" @selected(($checklist[$index] ?? null) === $value)>{{ $label }}</option>@endforeach</select>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endif
                        <fieldset class="grid gap-2 sm:col-span-2"><legend class="text-[13px] font-semibold">Tambah material terpakai</legend>
                            @foreach (range(0, 2) as $index)
                                <div class="grid grid-cols-[minmax(0,2fr)_minmax(0,1fr)_5rem] gap-2">
                                    @if ($itemChoices !== [])
                                        <select name="material_item[{{ $index }}]" class="input input-sm" aria-label="Barang Inventory {{ $index + 1 }}"><option value="">Barang Inventory atau ketik nama →</option>@foreach ($itemChoices as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                                    @endif
                                    <input name="material_name[{{ $index }}]" maxlength="160" class="input input-sm" placeholder="Nama material" aria-label="Nama material {{ $index + 1 }}" @if ($itemChoices === []) style="grid-column: span 1" @endif>
                                    <input name="material_qty[{{ $index }}]" inputmode="decimal" maxlength="20" class="input input-sm num" placeholder="Jumlah" aria-label="Jumlah material {{ $index + 1 }}">
                                    <input type="hidden" name="material_unit[{{ $index }}]" value="pcs">
                                </div>
                                @error('material_qty.'.$index)<p class="text-xs text-danger">{{ $message }}</p>@enderror
                            @endforeach
                        </fieldset>
                        <div class="flex justify-end sm:col-span-2"><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan evidence</button></div>
                    </form>
                @endif
            </section>

            @if ($order->type === 'dismantle' || $devices->isNotEmpty())
                <section class="panel">
                    <div class="panel-head"><div><h2 class="panel-title">Perangkat ditarik</h2><p class="text-xs text-muted">Daftar SN yang harus ditarik dari pelanggan, statusnya, dan pengembaliannya ke gudang dan ISP.</p></div></div>
                    <div class="table-wrap"><table class="table">
                        <thead><tr><th>SN</th><th>Status</th><th>Gudang</th><th>Kirim ISP</th>@if ($can['evidence'])<th><span class="sr-only">Aksi</span></th>@endif</tr></thead>
                        <tbody>
                            @forelse ($devices as $device)
                                <tr>
                                    <td><span class="num font-semibold">{{ $device->serial }}</span><span class="block text-xs text-muted">{{ $device->device }}{{ $device->condition ? ' · '.$device->condition : '' }}</span></td>
                                    <td>{{ ProjectOrders::DEVICE_STATUSES[$device->status] ?? $device->status }}</td>
                                    <td class="whitespace-nowrap">{{ $device->warehouse_on ? \Carbon\CarbonImmutable::parse($device->warehouse_on)->translatedFormat('j M Y') : '—' }}</td>
                                    <td class="whitespace-nowrap">{{ $device->sent_on ? \Carbon\CarbonImmutable::parse($device->sent_on)->translatedFormat('j M Y') : '—' }}</td>
                                    @if ($can['evidence'])
                                        <td>
                                            <form method="POST" action="{{ route('project.orders.devices.update', [$project, $order->id, $device->id]) }}" class="flex flex-wrap justify-end gap-1.5">
                                                @csrf @method('PUT') {!! $hidden !!}
                                                <select name="status" class="input input-sm w-32" aria-label="Status {{ $device->serial }}">@foreach (ProjectOrders::DEVICE_STATUSES as $value => $label)<option value="{{ $value }}" @selected($device->status === $value)>{{ $label }}</option>@endforeach</select>
                                                <input name="condition" value="{{ $device->condition }}" maxlength="120" placeholder="Kondisi" class="input input-sm w-32" aria-label="Kondisi {{ $device->serial }}">
                                                <input name="warehouse_on" type="date" value="{{ $device->warehouse_on }}" class="input input-sm w-36" aria-label="Tanggal terima gudang {{ $device->serial }}">
                                                <button class="btn">Simpan</button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-6! text-center text-muted">Belum ada SN yang harus ditarik.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                    @if ($can['dispatch'] || $can['evidence'])
                        <form method="POST" action="{{ route('project.orders.devices.store', [$project, $order->id]) }}" class="flex flex-wrap items-end gap-2 border-t border-line-2 p-4">
                            @csrf {!! $hidden !!}
                            <x-field name="serial" label="SN"><x-input name="serial" maxlength="60" class="num uppercase" required /></x-field>
                            <x-field name="device" label="Perangkat"><x-input name="device" maxlength="60" value="ONT" required /></x-field>
                            <button class="btn"><x-icon name="plus" class="size-4" />Tambah SN</button>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <aside class="grid content-start gap-4">
            @if ($stepButtons->isNotEmpty() || $noteSteps->isNotEmpty() || ($can['dispatch'] && in_array($order->status, ['open', 'pending'], true)) || ($can['submit'] && in_array($order->status, ProjectOrders::STEPS['submit'][0], true)) || $can['evidence'])
                <section class="panel p-4">
                    <h2 class="panel-title">Tindakan</h2>
                    <div class="mt-3 grid gap-2">
                        @foreach ($stepButtons as $step => $icon)
                            <form method="POST" action="{{ route('project.orders.step', [$project, $order->id, $step]) }}">@csrf {!! $hidden !!}<button @class(['btn w-full justify-center', 'btn-primary' => in_array($step, ['validate', 'start', 'approve'], true)])><x-icon :name="$icon" class="size-4" />{{ ProjectOrders::STEP_LABELS[$step] }}</button></form>
                        @endforeach
                        @if ($can['dispatch'] && in_array($order->status, ['open', 'pending'], true))
                            <button type="button" class="btn w-full justify-center" data-open="dispatch-dialog"><x-icon name="calendar" class="size-4" />{{ $order->status === 'pending' ? 'Jadwal ulang' : 'Dispatch & jadwal' }}</button>
                        @endif
                        @if ($can['submit'] && in_array($order->status, ProjectOrders::STEPS['submit'][0], true))
                            <button type="button" class="btn btn-primary w-full justify-center" data-open="submit-dialog" @disabled($missing !== [])><x-icon name="check" class="size-4" />Closing {{ $noun }}</button>
                            @if ($missing !== [])<p class="text-xs text-muted">Lengkapi evidence dulu untuk closing.</p>@endif
                        @endif
                        @foreach ($noteSteps as $step)
                            <button type="button" class="btn w-full justify-center" data-open="note-dialog" data-action="{{ route('project.orders.step', [$project, $order->id, $step]) }}" data-fill="{{ json_encode(['heading' => ProjectOrders::STEP_LABELS[$step].' '.$order->number, 'note' => '']) }}">{{ ProjectOrders::STEP_LABELS[$step] }}</button>
                        @endforeach
                        @if ($can['evidence'])
                            <button type="button" class="btn w-full justify-center" data-open="failed-dialog"><x-icon name="pin" class="size-4" />Kunjungan gagal</button>
                        @endif
                    </div>
                </section>
            @endif

            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Riwayat</h2></div>
                <ol class="grid gap-3 p-4 text-sm">
                    @forelse ($history as $event)
                        <li class="border-l-2 border-line-2 pl-3">
                            <p class="font-semibold">{{ ProjectOrders::ACTIONS[$event->action] ?? $event->action }}@if ($event->status)<span class="ml-1 text-xs font-normal text-muted">→ {{ ProjectFieldWork::ORDER_STATUSES[$event->status] ?? $event->status }}</span>@endif</p>
                            <p class="text-xs text-muted">{{ $dateTime($event->created_at) }} · {{ $event->user_name ?? 'Sistem' }}</p>
                            @if ($event->note)<p class="mt-0.5">{{ $event->note }}</p>@endif
                            @if ($event->latitude)<a class="link text-xs" href="https://www.google.com/maps?q={{ $event->latitude }},{{ $event->longitude }}" target="_blank" rel="noopener">{{ $event->latitude }}, {{ $event->longitude }}</a>@endif
                            @if ($event->photo_path)<a href="{{ route('project.orders.event-photo', [$project, $event->id]) }}" target="_blank" class="mt-1 block"><img src="{{ route('project.orders.event-photo', [$project, $event->id]) }}" alt="Foto bukti" class="size-20 rounded object-cover ring-1 ring-line-2" loading="lazy"></a>@endif
                        </li>
                    @empty
                        <li class="text-muted">Belum ada riwayat.</li>
                    @endforelse
                </ol>
            </section>
        </aside>
    </div>

    @if ($can['dispatch'])
        <dialog id="dispatch-dialog" class="box max-w-md" aria-label="Dispatch" @if ($openForm === 'dispatch') data-autoopen @endif>
            <form method="POST" action="{{ route('project.orders.step', [$project, $order->id, $order->status === 'pending' ? 'reschedule' : 'dispatch']) }}" class="grid gap-4 p-4">
                @csrf {!! $hidden !!}<input type="hidden" name="_form" value="dispatch">
                <h2 class="text-base font-bold">{{ $order->status === 'pending' ? 'Jadwal ulang' : 'Dispatch & jadwal' }} {{ $order->number }}</h2>
                <x-field name="scheduled_on" label="Jadwal"><x-input name="scheduled_on" type="date" :value="$order->scheduled_on" required /></x-field>
                <x-field name="project_team_id" label="Regu" optional><x-select name="project_team_id" :options="$teamChoices" :value="$order->project_team_id" empty="Tanpa regu" /></x-field>
                <x-field name="employee_id" label="Teknisi" optional><x-select name="employee_id" :options="$employeeChoices" :value="$order->employee_id" empty="Pilih teknisi" /></x-field>
                <div class="flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan</button></div>
            </form>
        </dialog>
    @endif
    <dialog id="note-dialog" class="box max-w-md" aria-label="Alasan" @if ($openForm === 'note') data-autoopen @endif>
        <form method="POST" action="" class="grid gap-4 p-4">
            @csrf {!! $hidden !!}<input type="hidden" name="_form" value="note">
            <h2 class="text-base font-bold" data-text="heading">Alasan</h2>
            <x-field name="note" label="Alasan"><textarea id="note" name="note" maxlength="500" rows="3" class="input" required></textarea></x-field>
            <div class="flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan</button></div>
        </form>
    </dialog>
    @if ($can['submit'])
        <dialog id="submit-dialog" class="box max-w-md" aria-label="Closing">
            <form method="POST" action="{{ route('project.orders.step', [$project, $order->id, 'submit']) }}" class="grid gap-4 p-4">
                @csrf {!! $hidden !!}
                <h2 class="text-base font-bold">Closing {{ $order->number }}</h2>
                <p class="text-sm text-muted">{{ $noun }} masuk ke QC evidence. Bila lulus, {{ mb_strtolower($noun) }} selesai; bila ditolak, kembali ke teknisi untuk rework.</p>
                @if ($order->type === 'maintenance')
                    <x-field name="cause" label="Penyebab & tindakan"><x-input name="cause" maxlength="255" :value="$order->cause" required /></x-field>
                @endif
                <x-field name="note" label="Catatan" optional><x-input name="note" maxlength="500" /></x-field>
                <div class="flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Kirim ke QC</button></div>
            </form>
        </dialog>
    @endif
    @if ($can['evidence'])
        <dialog id="failed-dialog" class="box max-w-md" aria-label="Kunjungan gagal" @if ($openForm === 'failed') data-autoopen @endif>
            <form method="POST" action="{{ route('project.orders.failed', [$project, $order->id]) }}" enctype="multipart/form-data" class="grid gap-4 p-4" data-geo>
                @csrf {!! $hidden !!}<input type="hidden" name="_form" value="failed">
                <h2 class="text-base font-bold">Kunjungan gagal</h2>
                <p class="text-sm text-muted">Bukti ini menjadi dasar menolak penalti: alasan, foto lokasi, koordinat, dan waktu kunjungan.</p>
                <x-field name="reason" label="Alasan"><x-input name="reason" maxlength="500" placeholder="Rumah kosong, pelanggan menolak, alamat tidak ditemukan" required /></x-field>
                <x-field name="photo" label="Foto lokasi"><input id="photo" name="photo" type="file" accept="image/*" capture="environment" class="input" required></x-field>
                <div class="grid grid-cols-[1fr_1fr_auto] items-end gap-2">
                    <x-field name="latitude" label="Latitude"><x-input name="latitude" inputmode="decimal" maxlength="14" class="num" data-geo-lat required /></x-field>
                    <x-field name="longitude" label="Longitude"><x-input name="longitude" inputmode="decimal" maxlength="14" class="num" data-geo-lng required /></x-field>
                    <button type="button" class="btn" data-geo-button aria-label="Ambil lokasi saya"><x-icon name="pin" class="size-4" /></button>
                </div>
                <p class="text-xs text-muted" data-geo-status></p>
                <div class="flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary">Simpan bukti</button></div>
            </form>
        </dialog>
    @endif
</x-layouts.app>
