@php
    $page = fn (string $tab) => route('project.show', [$project, 'tab' => $tab]);
    $format = fn ($amount) => $amount / 1_000_000;
    $quote = $access['finance'] && $project->budget > 0 ? (int) round(100 * $expense / $project->budget) : null;
@endphp
<section class="panel mb-3" aria-label="Tahapan project">
    <div class="panel-head"><h2 class="panel-title">Tahapan project</h2><span class="text-xs text-muted">Klik tahap untuk membukanya</span></div>
    <ol @class(['grid gap-px bg-line-2 sm:grid-cols-2', 'lg:grid-cols-4' => count($stageCards) === 4, 'lg:grid-cols-5' => count($stageCards) === 5])>
        @foreach ($stageCards as $card)
            <li class="bg-surface">
                <a href="{{ $page($card['tab']) }}" class="flex h-full flex-col gap-1.5 p-4 transition-colors hover:bg-mist/60">
                    <span class="flex items-center gap-2">
                        <span @class(['num inline-flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold', 'bg-ok-soft text-ok' => $card['state'] === 'done', 'bg-fiber-soft text-fiber-ink' => $card['state'] === 'active', 'bg-mist text-muted ring-1 ring-line-2' => $card['state'] === 'todo'])>
                            @if ($card['state'] === 'done')<x-icon name="check" class="size-3.5" />@else{{ $loop->iteration }}@endif
                        </span>
                        <span class="text-sm font-semibold">{{ $card['label'] }}</span>
                    </span>
                    <span @class(['text-xs font-semibold', 'text-ok' => $card['state'] === 'done', 'text-fiber-ink' => $card['state'] === 'active', 'text-muted' => $card['state'] === 'todo'])>{{ \App\Services\ProjectStages::STATES[$card['state']] }}</span>
                    <span class="text-xs text-muted">{{ $card['detail'] }}</span>
                </a>
            </li>
        @endforeach
    </ol>
</section>
<section class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-3" aria-label="Ringkasan project">
    <x-stat label="Progres milestone" icon="check" suffix="%" :value="$progress" :href="$page('milestones')">
        {{ $done }} dari {{ $milestoneCount }} milestone
    </x-stat>
    @if ($fieldSummary['items'] > 0)
        <x-stat label="Progres fisik" icon="flow" suffix="%" :value="$fieldSummary['physical'] ?? 0" :href="$page('work')" :order="1">{{ $fieldSummary['items'] }} pekerjaan · volume terpasang</x-stat>
    @endif
    @if ($approvedProgress !== null)
        <x-stat label="Disetujui client" icon="check" suffix="%" :value="$approvedProgress" :href="route('project.show', [$project, 'tab' => 'quality'])" :order="1">Progres pada opname terakhir yang disetujui</x-stat>
    @endif
    @if ($fieldSummary['open_orders'] + $fieldSummary['done_orders'] + $fieldSummary['open_issues'] > 0)
        <x-stat label="WO berjalan" icon="list" :value="$fieldSummary['open_orders']" :href="route('project.show', [$project, 'tab' => 'field', 'section' => 'orders'])" :order="1" :alert="$fieldSummary['high_issues'] > 0">
            {{ $fieldSummary['done_orders'] }} selesai · {{ $fieldSummary['open_issues'] }} kendala terbuka
        </x-stat>
    @endif
    @if ($access['employees'])
        <x-stat label="Karyawan aktif" icon="users" :value="$teamCount" :href="$page('employees')" :order="1">Penugasan project</x-stat>
    @endif
    @if ($access['assets'])
        <x-stat label="Aset siap/pakai" icon="box" :value="$assetCount" :href="$page('assets')" :order="2">Unit teralokasi</x-stat>
    @endif
    @if ($access['finance'])
        <x-stat label="Pagu anggaran" icon="wallet" prefix="Rp" suffix="jt" :value="$format($project->budget)" :href="$page('finance')" :order="3">{{ $money($project->budget) }}</x-stat>
        <x-stat label="Beban aktual" icon="report" prefix="Rp" suffix="jt" :value="$format($expense)" :href="$page('finance')" :order="4">{{ $money($expense) }} terposting</x-stat>
        <x-stat label="Kas keluar" icon="bank" prefix="Rp" suffix="jt" :value="$format($cashOut)" :href="$page('finance')" :order="5">{{ $money($cashOut) }} · operasi & investasi</x-stat>
    @endif
</section>

@if ($workflow !== 'nro' && isset($opsSummary))
    @php($fieldOrders = fn (?string $status) => route('project.show', array_filter([$project, 'tab' => 'field', 'section' => 'orders', 'status' => $status])))
    <section class="panel mb-3" aria-label="Operasional">
        <div class="panel-head"><h2 class="panel-title">Operasional</h2><span class="text-xs text-muted">{{ \App\Services\ProjectOrders::BILLING_MODELS[$opsSummary['model']] }}</span></div>
        <div class="grid grid-cols-2 gap-3 p-4 md:grid-cols-3 xl:grid-cols-6">
            <x-stat label="Inbox" icon="inbox" :value="$fieldSummary['inbox_orders']" :href="$fieldOrders('inbox')" :alert="$fieldSummary['inbox_orders'] > 0">Belum divalidasi</x-stat>
            <x-stat label="Menunggu QC" icon="eye" :value="$fieldSummary['qc_orders']" :href="$fieldOrders('submitted')" :order="1" :alert="$fieldSummary['qc_orders'] > 0">Sudah closing teknisi</x-stat>
            <x-stat label="Rework" icon="warn" :value="$fieldSummary['rework_orders']" :href="$fieldOrders('rejected')" :order="2" :alert="$fieldSummary['rework_orders'] > 0">Ditolak QC</x-stat>
            <x-stat label="Lewat SLA / jadwal" icon="clock" :value="$fieldSummary['overdue_orders']" :href="route('project.show', [$project, 'tab' => 'field', 'section' => 'orders', 'overdue' => 1])" :order="3" :alert="$fieldSummary['overdue_orders'] > 0">Masih dikerjakan</x-stat>
            <x-stat label="Selesai bulan ini" icon="check" :value="$fieldSummary['done_this_month']" :href="$fieldOrders('done')" :order="4">{{ $fieldSummary['sla_met'] !== null ? 'SLA '.$fieldSummary['sla_met'].'%' : 'Lulus QC' }}</x-stat>
            @if ($opsSummary['active'] !== null)
                <x-stat label="Pelanggan aktif" icon="users" :value="$opsSummary['active']" :href="$page('customers')" :order="5">Snapshot terakhir</x-stat>
            @elseif ($opsSummary['outstanding'] !== null)
                <x-stat label="Tagihan belum lunas" icon="receipt" prefix="Rp" suffix="jt" :value="round($opsSummary['outstanding'] / 1_000_000, 1)" :href="$page('billing')" :order="5" :alert="$opsSummary['overdue'] > 0">{{ $opsSummary['overdue'] ? $opsSummary['overdue'].' lewat jatuh tempo' : 'Draf & terkirim' }}</x-stat>
            @endif
        </div>
        @if ($opsSummary['recon'])
            <p class="border-t border-line-2 px-4 py-2.5 text-sm">Rekon terakhir <a class="num link" href="{{ route('project.show', [$project, 'tab' => 'recon', 'recon' => $opsSummary['recon']->id]) }}">{{ $opsSummary['recon']->number }}</a> sampai {{ \Carbon\CarbonImmutable::parse($opsSummary['recon']->period_end)->translatedFormat('j M Y') }} · {{ $opsSummary['recon']->status === 'agreed' ? 'disepakati' : 'draf' }}. Order lulus QC belum direkon: <b class="num">{{ $opsSummary['unreconciled'] }}</b>.</p>
        @endif
    </section>
@endif

<div class="mb-3 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
    <section class="panel min-w-0">
        <div class="panel-head"><h2 class="panel-title">Profil Project</h2><x-icon name="flow" class="size-4 text-fiber" /></div>
        <dl class="grid gap-3 p-4 text-sm sm:grid-cols-2">
            <div><dt class="text-muted">Client</dt><dd class="font-semibold">{{ $project->displayedClient() ?: '—' }}</dd></div>
            <div>
                <dt class="text-muted">Jenis Project</dt>
                <dd class="font-semibold">{{ $project->projectType?->label ?? '—' }}
                    <a class="pill ml-1 align-middle text-xs font-medium" href="{{ route('project.guide', ['w' => $workflow]) }}" title="Lihat alur proses">Alur {{ \App\Services\ProjectWorkflow::TYPES[$workflow] }}</a>
                </dd>
            </div>
            @if ($access['employees'])
                <div><dt class="text-muted">PIC</dt><dd class="font-semibold">{{ $project->pic?->full_name ?? '—' }}</dd></div>
            @endif
            @can('project.documents.view')
                <div><dt class="text-muted">Nilai kontrak</dt><dd class="num font-semibold">{{ $project->contract_value !== null ? $money($project->contract_value) : '—' }}</dd></div>
            @endcan
            @if (isset($teamSummary) && $teamSummary->isNotEmpty())
                <div class="sm:col-span-2">
                    <dt class="text-muted">Regu lapangan</dt>
                    <dd class="mt-1 flex flex-wrap gap-1.5">
                        @foreach ($teamSummary as $team)
                            <a class="rounded bg-mist px-2 py-0.5 text-xs font-semibold ring-1 ring-line-2 hover:bg-line-2" href="{{ $page('employees') }}#regu">{{ $team->name }} · {{ $team->members->count() }} orang{{ $team->leader_name ? ' · Mandor '.$team->leader_name : '' }}</a>
                        @endforeach
                    </dd>
                </div>
            @endif
            <div>
                <dt class="text-muted">Lokasi Project</dt>
                <dd class="mt-0.5 font-semibold">
                    @if ($project->workSites->count() > 1)
                        <ul class="flex flex-wrap gap-1.5">
                            @foreach ($project->workSites as $site)
                                <li class="rounded bg-mist px-2 py-0.5 text-xs font-semibold ring-1 ring-line-2">{{ $site->name }}</li>
                            @endforeach
                        </ul>
                    @else
                        {{ $project->displayedLocation() ?: '—' }}
                    @endif
                </dd>
            </div>
            @if ($project->description)
                <div class="sm:col-span-2"><dt class="text-muted">Ruang lingkup</dt><dd class="mt-1 whitespace-pre-line">{{ $project->description }}</dd></div>
            @endif
        </dl>
    </section>
    <section class="panel min-w-0">
        <div class="panel-head"><h2 class="panel-title">Jadwal & realisasi</h2><a class="btn" href="{{ $page('timeline') }}"><x-icon name="calendar" class="size-4" />Buka Timeline</a></div>
        <div class="space-y-4 p-4 text-sm">
            <dl class="grid gap-3 sm:grid-cols-2">
                <div><dt class="text-muted">Mulai</dt><dd class="font-semibold">{{ $project->starts_on->translatedFormat('j M Y') }}</dd></div>
                <div><dt class="text-muted">Target selesai</dt><dd class="font-semibold">{{ $project->ends_on?->translatedFormat('j M Y') ?? 'Belum ditentukan' }}</dd></div>
            </dl>
            <div>
                <div class="mb-1.5 flex items-center justify-between gap-2"><span>Milestone selesai</span><strong class="num">{{ $done }} / {{ $milestoneCount }}</strong></div>
                <div class="flex h-2.5 rounded-full bg-mist ring-1 ring-line-2" role="progressbar" aria-label="Milestone selesai"
                    aria-valuenow="{{ $progress }}" aria-valuetext="{{ $done }} / {{ $milestoneCount }} ({{ $progress }}%)">
                    <span class="rounded-full bg-fiber" style="width: {{ $progress }}%"></span>
                </div>
            </div>
            @if ($quote !== null)
                <div>
                    <div class="mb-1.5 flex items-center justify-between gap-2"><span>Realisasi pagu</span><strong class="num">{{ $quote }}%</strong></div>
                    <div class="flex h-2.5 rounded-full bg-mist ring-1 ring-line-2" aria-hidden="true"><span @class(['rounded-full', 'bg-danger' => $quote > 100, 'bg-ok' => $quote <= 100]) style="width: {{ min(100, max(0, $quote)) }}%"></span></div>
                </div>
            @endif
        </div>
    </section>
</div>
