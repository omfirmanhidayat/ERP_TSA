@php
    use App\Services\ProjectQuality;

    $open = in_array($project->status, \App\Models\Project::OPEN, true);
    $canOpname = auth()->user()->can('project.opname.manage');
    $canMinutes = auth()->user()->can('project.acceptance.manage');
    $canQc = auth()->user()->can('project.qc.manage');
    $formatDate = fn ($value) => $value ? \Carbon\CarbonImmutable::parse($value)->translatedFormat('j M Y') : '—';
    $openForm = $errors->any() ? old('_form') : null;
    $sectionLink = fn (string $name) => route('project.show', [$project, 'tab' => 'quality', 'section' => $name]);
    $sections = [
        'opname' => ['Opname progres', null],
        'minutes' => ['Berita acara', null],
        'qc' => ['QC & rework', $reworkCount ?: null],
    ];
    $sections = array_intersect_key($sections, array_flip($qualitySections ?? array_keys($sections)));
    $opnameTone = ['draft' => 'bg-mist text-muted', 'verified' => 'bg-fiber-soft text-fiber-ink', 'approved' => 'bg-ok-soft text-ok'];
    $qcTone = ['passed' => 'bg-ok-soft text-ok', 'rework' => 'bg-danger/10 text-danger', 'reworked' => 'bg-fiber-soft text-fiber-ink'];
@endphp
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan kualitas">
    <x-stat label="Progres disetujui client" icon="check" suffix="%" :value="$approvedProgress ?? 0" :href="$sectionLink('opname')" :order="0">{{ $approvedProgress === null ? 'Belum ada opname disetujui' : 'Dari opname terakhir yang disetujui' }}</x-stat>
    <x-stat label="Opname" icon="list" :value="$opnames->count()" :href="$sectionLink('opname')" :order="1">{{ $opnames->where('status', '!=', 'approved')->count() }} menunggu persetujuan</x-stat>
    <x-stat label="Berita acara" icon="report" :value="$acceptanceCount" :href="$sectionLink('minutes')" :order="2">BA progres, BAST I, dan BAST II</x-stat>
    <x-stat label="Perlu rework" icon="flow" :value="$reworkCount" :href="$sectionLink('qc')" :order="3" :alert="$reworkCount > 0">Temuan QC yang belum diperbaiki</x-stat>
</section>

@error('opname')<p role="alert" class="panel mb-3 p-3 text-sm text-danger">{{ $message }}</p>@enderror

<div class="panel">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-2 pr-3">
        <nav class="tabs border-0" aria-label="Bagian kualitas">
            @foreach ($sections as $name => [$label, $badge])
                <a class="tab" href="{{ $sectionLink($name) }}" @if ($qualitySection === $name) aria-current="page" @endif>{{ $label }}@if ($badge)<span class="num ml-1.5 rounded-full bg-danger/10 px-1.5 text-[11px] font-semibold text-danger">{{ $badge }}</span>@endif</a>
            @endforeach
        </nav>
        @if ($qualitySection === 'opname' && $canOpname && $open)
            <button type="button" class="btn btn-primary my-2" data-open="opname-dialog"><x-icon name="plus" class="size-4" />Buat opname</button>
        @elseif ($qualitySection === 'minutes' && $canMinutes)
            <button type="button" class="btn btn-primary my-2" data-open="acceptance-dialog"><x-icon name="plus" class="size-4" />Buat berita acara</button>
        @elseif ($qualitySection === 'qc' && $canQc && $open && $qcTemplates->isNotEmpty())
            @if ($qcTemplates->count() === 1)
                <button type="button" class="btn btn-primary my-2" data-open="qc-dialog-{{ $qcTemplates->first()->id }}"><x-icon name="plus" class="size-4" />Catat QC</button>
            @else
                <details class="relative my-2" data-menu>
                    <summary class="btn btn-primary list-none"><x-icon name="plus" class="size-4" />Catat QC<x-icon name="down" class="size-4" /></summary>
                    <div class="absolute right-0 z-20 mt-1 grid min-w-56 rounded-lg border border-line bg-surface p-1 shadow-lg">
                        @foreach ($qcTemplates as $template)
                            <button type="button" class="rounded-md px-3 py-2 text-left text-sm hover:bg-mist" data-open="qc-dialog-{{ $template->id }}">{{ $template->name }}</button>
                        @endforeach
                    </div>
                </details>
            @endif
        @endif
    </div>

    @if ($qualitySection === 'opname')
        <p class="border-b border-line-2 px-4 py-2.5 text-xs text-muted">Opname mengambil volume dari laporan progres harian sampai akhir periode. Tim memeriksa dan memverifikasi volumenya, lalu volume yang disetujui client dicatat sebagai dasar BA progres dan penagihan termin.</p>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Opname</th><th>Sampai tanggal</th><th>Status</th><th class="text-right">Progres</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            <tbody>
                @forelse ($opnames as $opname)
                    <tr>
                        <td><a class="link num font-semibold" href="{{ route('project.opnames.show', [$project, $opname->id]) }}">{{ $opname->number }}</a>@if ($opname->notes)<span class="block text-xs text-muted">{{ $opname->notes }}</span>@endif</td>
                        <td class="whitespace-nowrap">{{ $formatDate($opname->period_end) }}</td>
                        <td><span class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap {{ $opnameTone[$opname->status] ?? '' }}">{{ ProjectQuality::OPNAME_STATUSES[$opname->status] ?? $opname->status }}</span></td>
                        <td class="num text-right">{{ $opname->percent === null ? '—' : $opname->percent.'%' }}</td>
                        <td class="text-right whitespace-nowrap">
                            <a class="btn" href="{{ route('project.opnames.show', [$project, $opname->id]) }}">{{ $opname->status === 'approved' ? 'Lihat' : 'Periksa' }}</a>
                            @if ($canOpname && $opname->status !== 'approved')
                                <form method="POST" action="{{ route('project.opnames.destroy', [$project, $opname->id]) }}" class="inline" data-confirm="Hapus opname {{ $opname->number }}?">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon" aria-label="Hapus {{ $opname->number }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">{{ $workItemCount ? 'Belum ada opname. Buat opname di akhir periode penagihan.' : 'Susun daftar pekerjaan di tab Pekerjaan terlebih dahulu.' }}</td></tr>
                @endforelse
            </tbody>
        </table></div>
    @elseif ($qualitySection === 'minutes')
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Berita acara</th><th>Tanggal</th><th>Dasar</th><th class="text-right">Progres</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            <tbody>
                @forelse ($acceptances as $acceptance)
                    <tr>
                        <td><span class="num font-semibold">{{ $acceptance->number }}</span><span class="block text-xs text-muted">{{ ProjectQuality::ACCEPTANCE_KINDS[$acceptance->kind] ?? $acceptance->kind }}</span></td>
                        <td class="whitespace-nowrap">{{ $formatDate($acceptance->signed_on) }}</td>
                        <td class="text-sm">{{ $acceptance->opname_number ?? '—' }}<span class="block text-xs text-muted">{{ $acceptance->first_party }} · {{ $acceptance->second_party }}</span></td>
                        <td class="num text-right">{{ $acceptance->progress_percent === null ? '—' : $acceptance->progress_percent.'%' }}</td>
                        <td class="text-right whitespace-nowrap">
                            <a class="btn" href="{{ route('project.acceptances.print', [$project, $acceptance->id]) }}"><x-icon name="printer" class="size-4" />Cetak</a>
                            @if ($canMinutes)
                                <form method="POST" action="{{ route('project.acceptances.destroy', [$project, $acceptance->id]) }}" class="inline" data-confirm="Hapus berita acara {{ $acceptance->number }}?">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon" aria-label="Hapus {{ $acceptance->number }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada berita acara. BA progres dibuat dari opname yang sudah disetujui client.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <p class="border-t border-line-2 px-4 py-2.5 text-xs text-muted">Unggah berita acara yang sudah ditandatangani di tab Kontrak & SPK, bagian Dokumen project.</p>
    @else
        @if ($qcTemplates->isEmpty())
            <p class="border-b border-line-2 px-4 py-2.5 text-sm text-muted">Belum ada checklist QC aktif. @can('project.settings.manage')<a class="link" href="{{ route('project.settings.qc') }}">Buat checklist di Pengaturan Project</a>.@endcan</p>
        @endif
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Tanggal</th><th>Objek pemeriksaan</th><th>Hasil</th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            <tbody>
                @forelse ($checks as $check)
                    @php($results = collect(json_decode($check->results, true) ?: []))
                    <tr>
                        <td class="whitespace-nowrap">{{ $formatDate($check->checked_on) }}<span class="block text-xs text-muted">{{ $check->inspector ?? '—' }}</span></td>
                        <td class="min-w-52">
                            <span class="font-semibold">{{ $check->title }}</span>
                            <span class="block text-xs text-muted">{{ collect([$check->order_number, $check->area_code])->filter()->implode(' · ') ?: 'Tanpa WO/area' }}</span>
                        </td>
                        <td class="text-sm">
                            <span class="num">{{ $results->where('result', 'pass')->count() }}/{{ $results->where('result', '!=', 'na')->count() }}</span> sesuai
                            @foreach ($results->where('result', 'fail') as $failed)
                                <span class="block text-xs text-danger">✕ {{ $failed['item'] }}</span>
                            @endforeach
                        </td>
                        <td class="min-w-44">
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap {{ $qcTone[$check->status] ?? '' }}">{{ ProjectQuality::QC_STATUSES[$check->status] ?? $check->status }}</span>
                            @if ($check->rework_note)
                                <span class="mt-1 block text-xs text-muted">{{ $check->rework_note }}@if ($check->rework_due) · target {{ $formatDate($check->rework_due) }}@endif @if ($check->rework_done_on) · selesai {{ $formatDate($check->rework_done_on) }}@endif</span>
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">
                            @if ($canQc && $check->status === 'rework')
                                <form method="POST" action="{{ route('project.qc.rework', [$project, $check->id]) }}" class="inline" data-confirm="Tandai rework {{ $check->title }} selesai?">
                                    @csrf @method('PATCH')
                                    <button class="btn"><x-icon name="check" class="size-4" />Rework selesai</button>
                                </form>
                            @endif
                            @if ($canQc)
                                <form method="POST" action="{{ route('project.qc.destroy', [$project, $check->id]) }}" class="inline" data-confirm="Hapus catatan QC {{ $check->title }}?">
                                    @csrf @method('DELETE')
                                    <button class="btn-icon" aria-label="Hapus QC {{ $check->title }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8! text-center text-muted">Belum ada QC. Catat pemeriksaan setelah WO atau area selesai dikerjakan.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($checks->hasPages())<div class="border-t border-line-2 p-4">{{ $checks->links() }}</div>@endif
    @endif
</div>

@if ($qualitySection === 'opname' && $canOpname && $open)
    <dialog id="opname-dialog" class="box" aria-label="Buat opname" @if ($openForm === 'opname' || $errors->has('period_end')) data-autoopen @endif>
        <form method="POST" action="{{ route('project.opnames.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="opname">
            <h2 class="text-base font-bold">Buat opname progres</h2>
            <p class="text-sm text-muted">Volume diambil dari laporan progres harian sampai tanggal ini.</p>
            <div class="mt-4 grid gap-4">
                <x-field name="period_end" label="Akhir periode"><x-input name="period_end" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required /></x-field>
                <x-field name="notes" label="Catatan" optional><x-input name="notes" maxlength="500" placeholder="Opname termin 1" /></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Buat opname</button></div>
        </form>
    </dialog>
@elseif ($qualitySection === 'minutes' && $canMinutes)
    <dialog id="acceptance-dialog" class="box max-w-xl" aria-label="Buat berita acara" @if ($openForm === 'acceptance') data-autoopen @endif>
        <form method="POST" action="{{ route('project.acceptances.store', $project) }}" class="p-4">
            @csrf
            <input type="hidden" name="_form" value="acceptance">
            <h2 class="text-base font-bold">Buat berita acara</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <x-field name="kind" label="Jenis"><x-select name="kind" :options="ProjectQuality::ACCEPTANCE_KINDS" value="progress" required /></x-field>
                <x-field name="number" label="Nomor" input-id="acceptance_number"><input id="acceptance_number" name="number" class="input" maxlength="60" placeholder="BA/{{ $project->code }}/001" value="{{ old('_form') === 'acceptance' ? old('number') : '' }}" required></x-field>
                <x-field name="signed_on" label="Tanggal"><x-input name="signed_on" type="date" :value="today()->toDateString()" required /></x-field>
                <x-field name="project_opname_id" label="Opname disetujui" hint="Wajib untuk BA progres. BAST memakai progres opname terakhir.">
                    <x-select name="project_opname_id" :options="$approvedOpnames" empty="Pilih opname" />
                </x-field>
                <x-field name="first_party" label="Pihak pertama"><x-input name="first_party" maxlength="120" :value="$project->displayedClient()" required /></x-field>
                <x-field name="second_party" label="Pihak kedua"><x-input name="second_party" maxlength="120" :value="$brand->company()" required /></x-field>
                <x-field name="notes" label="Catatan" optional class="sm:col-span-2"><textarea id="notes" name="notes" rows="3" maxlength="1000" class="input" placeholder="Pekerjaan diterima dengan baik dan lengkap.">{{ old('_form') === 'acceptance' ? old('notes') : '' }}</textarea></x-field>
            </div>
            <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan & cetak</button></div>
        </form>
    </dialog>
@elseif ($qualitySection === 'qc' && $canQc && $open)
    @foreach ($qcTemplates as $template)
        @php($formKey = 'qc-'.$template->id)
        <dialog id="qc-dialog-{{ $template->id }}" class="box max-w-2xl" aria-label="Catat QC {{ $template->name }}" @if ($openForm === $formKey) data-autoopen @endif>
            <form method="POST" action="{{ route('project.qc.store', $project) }}" class="p-4">
                @csrf
                <input type="hidden" name="_form" value="{{ $formKey }}">
                <input type="hidden" name="project_qc_template_id" value="{{ $template->id }}">
                <h2 class="text-base font-bold">QC · {{ $template->name }}</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <x-field name="title" label="Objek pemeriksaan" class="sm:col-span-2" :input-id="'qc_title_'.$template->id"><input id="qc_title_{{ $template->id }}" name="title" class="input" maxlength="160" placeholder="ODP-CL01-03" value="{{ $openForm === $formKey ? old('title') : '' }}" required></x-field>
                    <x-field name="project_field_order_id" label="Work Order" optional :input-id="'qc_order_'.$template->id"><x-select name="project_field_order_id" :id="'qc_order_'.$template->id" :options="$orderChoices" empty="Tanpa WO" /></x-field>
                    <x-field name="project_area_id" label="Area / cluster" optional :input-id="'qc_area_'.$template->id"><x-select name="project_area_id" :id="'qc_area_'.$template->id" :options="$areaChoices" empty="Tanpa area" /></x-field>
                    <x-field name="checked_on" label="Tanggal periksa" :input-id="'qc_date_'.$template->id"><input id="qc_date_{{ $template->id }}" name="checked_on" type="date" class="input" value="{{ $openForm === $formKey ? old('checked_on') : today()->toDateString() }}" max="{{ today()->toDateString() }}" required></x-field>
                </div>
                <fieldset class="mt-4 rounded-lg border border-line-2">
                    <legend class="px-2 text-sm font-semibold">Butir pemeriksaan</legend>
                    @error('results')<p class="px-3 text-sm text-danger">{{ $message }}</p>@enderror
                    <div class="divide-y divide-line-2">
                        @foreach (json_decode($template->items, true) ?: [] as $index => $item)
                            @php($chosen = $openForm === $formKey ? old('results.'.$index, 'pass') : 'pass')
                            <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                <span class="text-sm">{{ $item }}</span>
                                <span class="flex gap-3 text-sm">
                                    @foreach (ProjectQuality::QC_RESULTS as $value => $label)
                                        <label class="inline-flex items-center gap-1"><input type="radio" name="results[{{ $index }}]" value="{{ $value }}" @checked($chosen === $value) required>{{ $label }}</label>
                                    @endforeach
                                </span>
                            </div>
                        @endforeach
                    </div>
                </fieldset>
                <div class="mt-4 grid gap-4 sm:grid-cols-[minmax(0,1fr)_12rem]">
                    <x-field name="rework_note" label="Perbaikan yang diperlukan" optional hint="Wajib bila ada butir tidak sesuai." :input-id="'qc_note_'.$template->id"><input id="qc_note_{{ $template->id }}" name="rework_note" class="input" maxlength="500" value="{{ $openForm === $formKey ? old('rework_note') : '' }}"></x-field>
                    <x-field name="rework_due" label="Target rework" optional :input-id="'qc_due_'.$template->id"><input id="qc_due_{{ $template->id }}" name="rework_due" type="date" class="input" value="{{ $openForm === $formKey ? old('rework_due') : '' }}"></x-field>
                </div>
                <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn" data-close>Batal</button><button class="btn btn-primary"><x-icon name="check" class="size-4" />Simpan QC</button></div>
            </form>
        </dialog>
    @endforeach
@endif
