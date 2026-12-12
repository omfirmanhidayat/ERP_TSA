@php
    use App\Services\PayrollWorkOrderBonuses;
    $money = fn ($amount) => $amount === null ? '—' : 'Rp '.number_format($amount, 0, ',', '.');
    $format = fn ($value) => number_format((float) $value, 0, ',', '.');
    $woRules = $scheme?->rules ?? [];
    $storedTiers = ($woRules['tiers'] ?? []) ?: [['min' => 0, 'base' => null, 'fee' => null]];
    $oldTiers = old('tiers', $storedTiers);
    $tiers = is_array($oldTiers) && $oldTiers !== [] ? array_slice(array_values($oldTiers), 0, PayrollWorkOrderBonuses::MAX_TIERS) : $storedTiers;
    $modes = ['tier' => 'Tarif per tier', 'flat' => 'Satu tarif per WO', 'none' => 'Tanpa bonus'];
    $projectLink = fn ($targetTab) => route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $project, 'tab' => $targetTab]);
    $archived = ! $canEdit ? $entries : ($archivedEntries ?? collect());
    $useTierBase = (bool) ($woRules['use_tier_base'] ?? false);
    $bonusMode = $woRules['bonus_mode'] ?? 'tier';
@endphp
<x-layouts.app :title="'Bonus WO '.$period->title()">
    @include('hris::payroll._work-order-header', ['mode' => 'project'])

    <section class="panel mb-4">
        <div class="panel-head">
            <div>
                <h2 class="panel-title">Catat WO karyawan per project</h2>
                <p class="text-xs text-muted">Pilih project untuk mengatur skema tarif satu kali dan mengisi jumlah WO seluruh anggota tim.</p>
            </div>
            @if ($project)
                <a class="btn" href="{{ route('hris.payroll.wo-bonuses.index', $period) }}"><x-icon name="list" class="size-4" /> Semua project</a>
            @endif
        </div>
        <form method="GET" action="{{ route('hris.payroll.wo-bonuses.index', $period) }}" data-filter data-wo-project class="flex flex-wrap items-end gap-2.5 px-5 py-4">
            @if ($tab === 'settings')
                <input type="hidden" name="tab" value="settings">
            @endif
            <x-field name="project" label="Project" class="w-full max-w-md">
                <x-select name="project" :options="$projects" :value="$project?->id" empty="Pilih project…" />
            </x-field>
            <button class="btn" type="submit">Buka project</button>
        </form>

        @if ($project)
            <nav class="tabs border-t border-line-2" aria-label="Bonus WO project">
                <a class="tab" href="{{ $projectLink('entry') }}" @if ($tab === 'entry') aria-current="page" @endif>
                    <span>1. Input jumlah WO</span>
                    <span class="num rounded-full bg-pill px-2 py-0.5 text-xs">{{ $entries->count() }}</span>
                </a>
                <a class="tab" href="{{ $projectLink('settings') }}" @if ($tab === 'settings') aria-current="page" @endif>
                    <span>2. Pengaturan skema</span>
                    <span class="rounded-full px-2 py-0.5 text-xs {{ $scheme ? 'bg-ok-soft text-ok' : 'bg-amber-soft text-amber-ink' }}">{{ $scheme ? 'Aktif v'.$scheme->version : 'Belum diatur' }}</span>
                </a>
            </nav>
        @endif
    </section>

    @if (! $project)
        @if ($projectSummaries->isNotEmpty())
            <section class="panel mb-4">
                <div class="panel-head">
                    <h2 class="panel-title">Daftar project ({{ $projectSummaries->count() }})</h2>
                    @if ($projectSummaries->count() > 5)
                        <input type="search" class="input input-sm max-w-xs" data-filter-list="wo-project-directory" aria-label="Cari project" placeholder="Cari kode atau nama project…">
                    @endif
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Project</th>
                                <th>Skema Bonus WO</th>
                                <th class="text-right">Anggota</th>
                                <th class="text-right">Tercatat</th>
                                <th class="text-right">Total WO</th>
                                <th class="text-right">Total Bonus</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="wo-project-directory">
                            @foreach ($projectSummaries as $item)
                                <tr data-filter-text="{{ mb_strtolower($item->code.' '.$item->name.' '.($item->scheme_summary ?? '')) }}">
                                    <td class="min-w-48">
                                        <a class="font-semibold text-ink hover:text-fiber-ink hover:underline" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $item->id, 'tab' => $item->has_scheme ? 'entry' : 'settings']) }}">{{ $item->name }}</a>
                                        <span class="block text-xs text-muted">{{ $item->code }} · {{ $item->status_label }}</span>
                                    </td>
                                    <td>
                                        @if ($item->has_scheme)
                                            <span class="inline-flex items-center gap-1 rounded-full bg-ok-soft px-2.5 py-0.5 text-xs font-medium text-ok"><x-icon name="check" class="size-3.5" /> {{ $item->scheme_summary }}</span>
                                        @else
                                            <span class="inline-flex items-center rounded-full bg-pill px-2.5 py-0.5 text-xs text-muted">Belum ada skema</span>
                                        @endif
                                    </td>
                                    <td class="num text-right">{{ $format($item->member_count) }}</td>
                                    <td class="num text-right">{{ $item->recorded_count > 0 ? $format($item->recorded_count).' orang' : '—' }}</td>
                                    <td class="num text-right">{{ $item->recorded_count > 0 ? $format($item->wo_count) : '—' }}</td>
                                    <td class="num text-right font-semibold">{{ $item->recorded_count > 0 ? $money($item->bonus_amount) : '—' }}</td>
                                    <td class="text-right whitespace-nowrap">
                                        @if ($item->has_scheme)
                                            <a class="btn {{ $item->member_count > 0 && $canEdit ? 'btn-primary' : '' }}" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $item->id, 'tab' => 'entry']) }}">
                                                {{ $canEdit ? 'Input WO' : 'Lihat WO' }}
                                            </a>
                                            <a class="btn" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $item->id, 'tab' => 'settings']) }}">Skema</a>
                                        @elseif ($canEdit)
                                            <a class="btn" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'project' => $item->id, 'tab' => 'settings']) }}"><x-icon name="sliders" class="size-4" /> Atur skema</a>
                                        @else
                                            <span class="text-xs text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @else
            <section class="panel mb-4 px-5 py-10 text-center text-sm text-muted">
                <p>{{ $projectsAvailable ? 'Belum ada data project yang terdaftar.' : 'Modul Project tidak aktif atau akun Anda tidak memiliki akses lihat project.' }}</p>
                <p class="mt-2">Anda tetap dapat mencatat Bonus WO individu melalui tab <a class="link font-medium" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'legacy' => 1]) }}">Per Karyawan (Non-Project)</a>.</p>
            </section>
        @endif

        @if ($hasHistory)
            <section class="panel flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                <div class="text-sm">
                    <strong class="font-semibold">Catatan WO Per Karyawan (Non-Project)</strong>
                    <p class="text-xs text-muted">
                        {{ $format($summary['individual_count']) }} karyawan tercatat ({{ $format($summary['individual_wo']) }} WO · {{ $money($summary['individual_bonus']) }})
                        @if ($summary['legacy_count'] > 0) · {{ $format($summary['legacy_count']) }} riwayat pencatatan lama @endif
                    </p>
                </div>
                <a class="btn" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'legacy' => 1]) }}">Riwayat pencatatan lama &amp; per karyawan</a>
            </section>
        @endif
    @elseif ($tab === 'settings' && ($canEdit || $scheme))
        <section class="panel mb-4">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Skema {{ $project->name }}</h2>
                    <p class="text-xs text-muted">Skema ini berlaku lintas periode untuk project ini. Catatan yang sudah disimpan tetap memakai tarif saat dicatat kecuali diperbarui.</p>
                </div>
                @if ($scheme)
                    <span class="rounded-full bg-pill px-2.5 py-1 text-xs font-medium text-muted">Versi {{ $scheme->version }}</span>
                @endif
            </div>
            <form method="POST" action="{{ route('hris.payroll.wo-bonuses.scheme', [$period, $project]) }}" class="p-5"
                  data-wo-entry data-max-tiers="{{ PayrollWorkOrderBonuses::MAX_TIERS }}">
                @csrf @method('PUT')
                <input type="hidden" name="scheme_version" value="{{ $scheme?->version ?? 0 }}">
                <fieldset class="space-y-4" @disabled(! $canEdit)>
                    @include('hris::payroll.work-order-scheme-fields', [
                        'woRules' => $woRules,
                        'vendorRate' => $scheme ? ($woRules['vendor_rate'] ?? null) : PayrollWorkOrderBonuses::DEFAULT_VENDOR_RATE,
                    ])
                    @if ($canEdit)
                        <div class="flex flex-wrap items-center gap-2 border-t border-line-2 pt-4">
                            <button class="btn btn-primary" type="submit"><x-icon name="check" /> Simpan skema project</button>
                            @if ($scheme)
                                <a class="btn" href="{{ $projectLink('entry') }}">Batal &amp; kembali ke input WO</a>
                            @endif
                        </div>
                    @endif
                </fieldset>
            </form>
        </section>
    @elseif (! $scheme)
        <section class="panel flex flex-wrap items-center justify-between gap-4 p-5">
            <div class="space-y-1">
                <h2 class="text-base font-semibold">{{ $project->name }} belum memiliki skema Bonus WO</h2>
                <p class="text-sm text-muted">Tentukan aturan tarif bonus (per tier atau tarif tetap) dan aturan gaji pokok project terlebih dahulu sebelum mengisi jumlah WO anggota.</p>
            </div>
            @if ($canEdit)
                <a class="btn btn-primary" href="{{ $projectLink('settings') }}"><x-icon name="plus" /> Buat skema project</a>
            @endif
        </section>
    @elseif ($tab === 'entry' && $canEdit)
        <section class="panel mb-4">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">{{ $project->name }}</h2>
                    <p class="text-xs text-muted">{{ $project->code }} · Isi jumlah WO anggota lalu simpan sekaligus. Baris yang dikosongkan akan dilewati.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="num rounded-full bg-fiber-soft px-3 py-1 text-xs font-semibold text-fiber-ink" data-wo-batch-badge>
                        {{ $entries->count() }} karyawan tercatat · {{ $money($entries->sum('numbers.amount')) }} total bonus
                    </span>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-2 bg-mist/60 px-5 py-3 text-xs">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="font-semibold text-ink">Skema aktif (v{{ $scheme->version }}):</span>
                    <span class="rounded-full bg-surface px-2.5 py-0.5 font-medium text-ink ring-1 ring-line-2">{{ $modes[$bonusMode] ?? $bonusMode }}</span>
                    <span class="rounded-full bg-surface px-2.5 py-0.5 text-muted ring-1 ring-line-2">{{ $useTierBase ? 'Pakai gaji pokok tier' : 'Gaji pokok reguler' }}</span>
                    @if ($bonusMode === 'flat')
                        <span class="num rounded-full bg-fiber-soft px-2.5 py-0.5 font-medium text-fiber-ink">{{ $money($woRules['flat_fee'] ?? 0) }} / WO</span>
                    @endif
                    @if ($useTierBase || $bonusMode === 'tier')
                        @foreach ($woRules['tiers'] ?? [] as $idx => $rule)
                            <span class="num rounded-full bg-surface px-2.5 py-0.5 text-muted ring-1 ring-line-2">
                                T{{ $idx + 1 }} ≥ {{ $format($rule['min']) }} WO:{{ $useTierBase ? ' Pokok '.$money($rule['base'] ?? 0) : '' }}{{ $useTierBase && $bonusMode === 'tier' ? ' +' : '' }}{{ $bonusMode === 'tier' ? ' '.$money($rule['fee'] ?? 0).'/WO' : '' }}
                            </span>
                        @endforeach
                    @endif
                </div>
                <a class="link shrink-0 font-medium" href="{{ $projectLink('settings') }}">Ubah skema</a>
            </div>

            <form method="POST" action="{{ route('hris.payroll.wo-bonuses.counts', [$period, $project]) }}" data-wo-batch
                  data-wo-rules="{{ json_encode($woRules, JSON_THROW_ON_ERROR) }}">
                @csrf @method('PUT')
                <input type="hidden" name="scheme_version" value="{{ $scheme->version }}">
                <input type="hidden" name="page" value="{{ $members->currentPage() }}">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <div class="relative w-full max-w-xs">
                        <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
                        <input type="search" class="input pl-9" data-filter-list="wo-project-roster" aria-label="Cari karyawan di halaman ini" placeholder="Cari nama atau NIP…">
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="text-xs text-muted" data-wo-dirty-note>Tekan Enter untuk pindah ke baris berikutnya.</span>
                        @if ($fieldCounts->isNotEmpty())
                            <button type="button" class="btn" data-wo-fill-project title="Isi jumlah WO dari Work Order Project yang selesai pada periode gaji ini"><x-icon name="flow" class="size-4" />Isi dari WO Project</button>
                        @endif
                    </div>
                </div>
                @error('counts')<p class="error px-5 pb-2">{{ $message }}</p>@enderror
                @error('scheme_version')<p class="error px-5 pb-2">{{ $message }}</p>@enderror
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>NIP</th>
                                <th>Karyawan</th>
                                <th>Jumlah WO</th>
                                <th>Tier</th>
                                <th class="text-right">Gaji pokok tier</th>
                                <th class="text-right">Bonus WO</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="wo-project-roster">
                            @forelse ($members as $member)
                                @php
                                    $saved = $entries->get($member->id);
                                    $numbers = $saved?->numbers;
                                    $quantity = old('counts.'.$member->id, $saved?->wo_count);
                                @endphp
                                <tr data-wo-row data-filter-text="{{ mb_strtolower($member->employee_number.' '.$member->full_name) }}">
                                    <td class="num whitespace-nowrap text-muted">{{ $member->employee_number }}</td>
                                    <td class="min-w-40">
                                        <span class="font-semibold">{{ $member->full_name }}</span>
                                        <span data-wo-state class="ml-1.5 inline-block rounded-full px-2 py-0.5 text-[11px] {{ $saved ? 'bg-ok-soft text-ok' : 'hidden' }}">{{ $saved ? 'Tersimpan' : '' }}</span>
                                    </td>
                                    <td>
                                        <input class="input input-sm num w-28" data-wo-count data-wo-original="{{ $saved?->wo_count }}" data-wo-project="{{ $fieldCounts->get($member->id) }}"
                                               data-wo-saved="{{ json_encode($numbers, JSON_THROW_ON_ERROR) }}" type="number" name="counts[{{ $member->id }}]"
                                               min="0" max="100000" step="1" placeholder="—" value="{{ is_scalar($quantity) ? $quantity : '' }}" aria-label="Jumlah WO {{ $member->full_name }}">
                                        @if ($fieldCounts->has($member->id))<span class="mt-0.5 block text-[11px] text-muted">WO Project selesai: <span class="num font-semibold">{{ $fieldCounts->get($member->id) }}</span></span>@endif
                                        @error('counts.'.$member->id)<p class="error">{{ $message }}</p>@enderror
                                    </td>
                                    <td class="whitespace-nowrap" data-wo-result="tier">{{ isset($numbers['tier']) && $numbers['tier'] !== null ? 'Tier '.$numbers['tier'] : '—' }}</td>
                                    <td class="num text-right whitespace-nowrap text-muted" data-wo-result="base_salary">{{ $money($numbers['base_salary'] ?? null) }}</td>
                                    <td class="num text-right whitespace-nowrap font-semibold" data-wo-result="amount">{{ $money($numbers['amount'] ?? null) }}</td>
                                    <td class="text-right">
                                        @if ($saved)
                                            <button class="btn btn-icon text-danger" type="submit" form="wo-delete-{{ $member->id }}" title="Hapus catatan WO" aria-label="Hapus catatan WO {{ $member->full_name }}"><x-icon name="trash" /></button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="py-10! text-center text-muted">Belum ada anggota project yang aktif bekerja pada periode gaji ini. Tambahkan anggota melalui menu Project › Tim.</td></tr>
                            @endforelse
                        </tbody>
                        @if ($members->isNotEmpty())
                            <tfoot class="border-t border-line bg-mist/70 font-semibold">
                                <tr>
                                    <td colspan="2">Total halaman ini (<span class="num" data-wo-page-filled>{{ $entries->whereIn('employee_id', $members->pluck('id'))->count() }}</span> terisi)</td>
                                    <td class="num" data-wo-page-wo>{{ $format($entries->whereIn('employee_id', $members->pluck('id'))->sum('wo_count')) }} WO</td>
                                    <td></td>
                                    <td class="num text-right" data-wo-page-base>{{ $useTierBase ? $money($entries->whereIn('employee_id', $members->pluck('id'))->sum('numbers.base_salary')) : '—' }}</td>
                                    <td class="num text-right text-fiber-ink" data-wo-page-bonus>{{ $money($entries->whereIn('employee_id', $members->pluck('id'))->sum('numbers.amount')) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
                @if ($members->isNotEmpty())
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-2 px-5 py-4">
                        <div>
                            @if ($entries->isNotEmpty())
                                <label class="flex items-center gap-2 text-sm text-muted">
                                    <input type="checkbox" class="check" name="refresh_scheme" value="1" @checked(old('refresh_scheme'))>
                                    <span>Terapkan skema terbaru (v{{ $scheme->version }}) pada semua catatan di halaman ini</span>
                                </label>
                            @endif
                        </div>
                        <button class="btn btn-primary" type="submit"><x-icon name="check" /> Simpan jumlah WO</button>
                    </div>
                @endif
            </form>
            @foreach ($members as $member)
                @if ($entries->has($member->id))
                    <form id="wo-delete-{{ $member->id }}" method="POST" action="{{ route('hris.payroll.wo-bonuses.counts.destroy', [$period, $project, $member->id]) }}"
                          data-confirm="Hapus catatan WO {{ $member->full_name }} pada project ini?">
                        @csrf @method('DELETE')
                    </form>
                @endif
            @endforeach
            @if ($members->hasPages())<div class="px-5 pb-4">{{ $members->links() }}</div>@endif
        </section>
    @endif

    @if ($project && $tab === 'entry' && ($archived->isNotEmpty() || ! $canEdit))
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">{{ $canEdit ? 'Catatan anggota di luar daftar aktif project' : 'Catatan WO '.$project->name }}</h2>
                @if ($archived->isNotEmpty())
                    <span class="num text-sm font-semibold">{{ $money($archived->sum('numbers.amount')) }}</span>
                @endif
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            <th class="text-right">Jumlah WO</th>
                            <th>Tier</th>
                            <th class="text-right">Gaji pokok tier</th>
                            <th class="text-right">Bonus WO</th>
                            @if ($canEdit)<th class="text-right">Aksi</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($archived as $row)
                            <tr>
                                <td class="font-semibold">{{ $row->full_name }}</td>
                                <td class="num text-right">{{ $format($row->wo_count) }}</td>
                                <td>{{ isset($row->numbers['tier']) && $row->numbers['tier'] !== null ? 'Tier '.$row->numbers['tier'] : '—' }}</td>
                                <td class="num text-right">{{ $money($row->numbers['base_salary']) }}</td>
                                <td class="num text-right font-semibold">{{ $money($row->numbers['amount']) }}</td>
                                @if ($canEdit)
                                    <td class="text-right">
                                        <form method="POST" action="{{ route('hris.payroll.wo-bonuses.counts.destroy', [$period, $project, $row->employee_id]) }}"
                                              data-confirm="Hapus catatan WO {{ $row->full_name }} pada project ini?">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-icon text-danger" type="submit" aria-label="Hapus catatan WO {{ $row->full_name }}"><x-icon name="trash" /></button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $canEdit ? 6 : 5 }}" class="py-8! text-center text-muted">Belum ada catatan WO untuk project ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.app>
