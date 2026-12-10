@php
    use App\Services\PayrollWorkOrderBonuses;
    $money = fn ($amount) => 'Rp '.number_format($amount, 0, ',', '.');
    $format = fn ($value) => number_format($value, 0, ',', '.');
    $storedTiers = $preset?->tiers ?: [['min' => 0, 'base' => null, 'fee' => null]];
    $oldTiers = old('tiers', $storedTiers);
    $tiers = is_array($oldTiers) && $oldTiers !== [] ? array_slice(array_values($oldTiers), 0, PayrollWorkOrderBonuses::MAX_TIERS) : $storedTiers;
    $preview = session('wo_preview');
    $modes = ['tier' => 'Tarif per tier', 'flat' => 'Satu tarif per WO', 'none' => 'Tanpa bonus'];
@endphp
<x-layouts.app :title="'Bonus WO '.$period->title()">
    @include('hris::payroll._work-order-header', ['mode' => 'individual'])

    @if ($preview)
        <section class="panel mb-4 border-fiber/30 bg-fiber-soft/45">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Hasil simulasi: {{ $preview['employee'] }}</h2>
                    <p class="text-xs text-muted">Simulasi ini belum disimpan ke periode gaji.</p>
                </div>
                <span class="num rounded-full bg-surface px-3 py-1 text-xs font-semibold ring-1 ring-line-2">
                    {{ $format($preview['wo_count']) }} WO @if ($preview['tier']) · Tier {{ $preview['tier'] }} @endif
                </span>
            </div>
            <dl class="grid grid-cols-2 gap-4 px-5 py-4 lg:grid-cols-4">
                <div>
                    <dt class="text-xs text-muted">Bonus WO</dt>
                    <dd class="num mt-0.5 text-base font-semibold text-fiber-ink">{{ $preview['fee_per_wo'] === null ? 'Tanpa bonus' : $money($preview['amount']) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">Gaji pokok</dt>
                    <dd class="num mt-0.5 text-base font-semibold">{{ $preview['base_salary'] === null ? 'Ikuti pengaturan gaji' : $money($preview['base_salary']) }}</dd>
                </div>
                @if ($preview['revenue'] !== null)
                    <div>
                        <dt class="text-xs text-muted">Pendapatan vendor</dt>
                        <dd class="num mt-0.5 text-base font-semibold">{{ $money($preview['revenue']) }}</dd>
                    </div>
                @endif
                @if ($preview['margin'] !== null)
                    <div>
                        <dt class="text-xs text-muted">Margin simulasi</dt>
                        <dd class="num mt-0.5 text-base font-semibold @if ($preview['margin'] < 0) text-danger @endif">{{ $money($preview['margin']) }}</dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif

    @if ($canEdit)
        <section class="panel mb-4">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">{{ $entry ? 'Ubah catatan WO '.$entry->full_name : 'Catat WO karyawan' }}</h2>
                    <p class="text-xs text-muted">Untuk karyawan yang tidak mengikuti skema tim project, atau memiliki tarif khusus individu.</p>
                </div>
                @if ($preset)
                    <a href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'legacy' => 1]) }}" class="btn">Catatan baru</a>
                @endif
            </div>
            <form method="POST" action="{{ $entry ? route('hris.payroll.wo-bonuses.update', [$period, $entry->id]) : route('hris.payroll.wo-bonuses.store', $period) }}"
                  class="space-y-4 p-5" data-wo-entry data-max-tiers="{{ PayrollWorkOrderBonuses::MAX_TIERS }}">
                @csrf
                @if ($entry)
                    @method('PUT')
                    <input type="hidden" name="entry" value="{{ $entry->id }}">
                @endif
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-field name="employee_id" label="Karyawan">
                        <x-select name="employee_id" :options="$employees" :value="$entry?->employee_id" empty="Pilih karyawan…" required />
                    </x-field>
                    <x-field name="wo_count" label="Total WO dalam periode">
                        <x-input name="wo_count" type="number" class="num" :value="$entry?->wo_count" min="0" max="100000" placeholder="0" required />
                    </x-field>
                </div>
                @include('hris::payroll.work-order-scheme-fields', [
                    'woRules' => (array) $preset,
                    'vendorRate' => $preset ? $preset->vendor_rate : PayrollWorkOrderBonuses::DEFAULT_VENDOR_RATE,
                ])
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-2 pt-4">
                    <span class="text-xs text-muted">Gunakan tombol Simulasikan untuk mengecek tier &amp; margin sebelum menyimpan.</span>
                    <div class="flex flex-wrap gap-2">
                        <button class="btn" type="submit" formaction="{{ route('hris.payroll.wo-bonuses.preview', $period) }}">Simulasikan</button>
                        <button class="btn btn-primary" type="submit"><x-icon name="check" /> {{ $entry ? 'Perbarui catatan' : 'Simpan catatan' }}</button>
                    </div>
                </div>
            </form>
        </section>
    @endif

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title">WO karyawan tersimpan ({{ $entries->count() }})</h2>
            <strong class="num text-sm">{{ $money($entries->sum('numbers.amount')) }} total bonus</strong>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Karyawan</th>
                        <th class="text-right">WO</th>
                        <th>Tier</th>
                        <th class="text-right">Gaji pokok</th>
                        <th class="text-right">Bonus WO</th>
                        @if ($canEdit)<th class="text-right">Aksi</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $row)
                        <tr @class(['bg-fiber-soft/35' => $entry?->id === $row->id])>
                            <td class="min-w-40">
                                <strong>{{ $row->full_name }}</strong>
                                <span class="block text-xs text-muted">{{ $row->employee_number }}</span>
                            </td>
                            <td class="num text-right">{{ $format($row->wo_count) }}</td>
                            <td>{{ $row->numbers['tier'] ? 'Tier '.$row->numbers['tier'] : '—' }}</td>
                            <td class="num text-right whitespace-nowrap">{{ $row->numbers['base_salary'] === null ? 'Ikuti pengaturan gaji' : $money($row->numbers['base_salary']) }}</td>
                            <td class="num text-right whitespace-nowrap">
                                <span class="font-semibold">{{ $money($row->numbers['amount']) }}</span>
                                <span class="block text-xs text-muted">{{ $modes[$row->bonus_mode] }}</span>
                            </td>
                            @if ($canEdit)
                                <td class="text-right whitespace-nowrap">
                                    <a class="btn" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'entry' => $row->id]) }}">Ubah</a>
                                    <a class="btn" href="{{ route('hris.payroll.wo-bonuses.index', ['period' => $period, 'copy' => $row->id]) }}">Salin skema</a>
                                    <form method="POST" class="inline" action="{{ route('hris.payroll.wo-bonuses.destroy', [$period, $row->id]) }}" data-confirm="Hapus catatan WO {{ $row->full_name }} dari periode ini?">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-icon text-danger" aria-label="Hapus catatan WO {{ $row->full_name }}"><x-icon name="trash" /></button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 6 : 5 }}" class="py-10! text-center text-muted">Belum ada catatan WO per karyawan (non-project) pada periode ini.</td></tr>
                    @endforelse
                </tbody>
                @if ($entries->isNotEmpty())
                    <tfoot class="border-t border-line bg-mist/70 font-semibold">
                        <tr>
                            <td>Total ({{ $entries->count() }} karyawan)</td>
                            <td class="num text-right">{{ $format($entries->sum('wo_count')) }}</td>
                            <td></td>
                            <td></td>
                            <td class="num text-right text-fiber-ink">{{ $money($entries->sum('numbers.amount')) }}</td>
                            @if ($canEdit)<td></td>@endif
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        @if ($teams->isNotEmpty() || $legacyEntries->isNotEmpty())
            <details class="border-t border-line-2 px-5 py-4">
                <summary class="flex items-center justify-between text-sm font-medium">
                    <span>Arsip pencatatan tim &amp; format lama ({{ $teams->count() + $legacyEntries->count() }})</span>
                    <x-icon name="down" class="size-4 text-muted" />
                </summary>
                <ul class="space-y-2 pt-3 text-sm text-muted">
                    @foreach ($teams as $team)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-line-2 px-3 py-2">
                            <span><strong class="text-ink">{{ $team->name }}</strong> · {{ $team->members->pluck('full_name')->join(', ') }} · <span class="num font-medium text-ink">{{ $money($team->numbers['fee_team']) }}</span></span>
                            @if ($canEdit)
                                <form method="POST" action="{{ route('hris.payroll.wo-bonuses.teams.destroy', [$period, $team->id]) }}" data-confirm="Hapus catatan WO tim {{ $team->name }} dari periode ini?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-danger">Hapus catatan tim</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                    @foreach ($legacyEntries as $legacy)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-line-2 px-3 py-2">
                            <span><strong class="text-ink">{{ $legacy->full_name }}</strong> · {{ $legacy->reference }}</span>
                            <span class="num font-medium text-ink">{{ $money($legacy->amount) }}</span>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </section>
</x-layouts.app>
