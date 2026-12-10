<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetItem;
use App\Models\AssetTransaction;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every change to an asset: received, sent out, handed to an employee, adjusted, reported lost,
 * or written down by depreciation. Each change is a transaction with one line per asset that
 * keeps the state before and after, so the history of any unit can be read back.
 */
class AssetLedger
{
    /** type => label, number prefix, reasons */
    public const TYPES = [
        'in' => ['Aset masuk', 'AM', [
            'purchase' => 'Pembelian baru', 'grant' => 'Hibah atau sumber lain', 'transfer_in' => 'Terima mutasi dari cabang lain',
            'service_return' => 'Kembali dari perbaikan', 'loan_return' => 'Kembali dari peminjaman',
        ]],
        'out' => ['Aset keluar', 'AK', [
            'transfer' => 'Mutasi ke cabang lain', 'service' => 'Kirim perbaikan', 'loan' => 'Dipinjamkan ke pihak luar',
            'sale' => 'Dijual', 'disposal' => 'Dihapuskan atau dimusnahkan',
        ]],
        'assignment' => ['Serah terima karyawan', 'ST', ['assign' => 'Serahkan ke karyawan', 'return' => 'Dikembalikan karyawan']],
        'adjustment' => ['Penyesuaian', 'PS', [
            'condition' => 'Ubah kondisi', 'value' => 'Ubah nilai buku', 'location' => 'Koreksi lokasi', 'found' => 'Aset hilang ditemukan',
        ]],
        'lost' => ['Aset hilang', 'AH', ['theft' => 'Dicuri', 'negligence' => 'Kelalaian pemakai', 'accident' => 'Bencana atau kecelakaan', 'unknown' => 'Tidak diketahui']],
        'depreciation' => ['Depresiasi', 'DP', []],
    ];

    /** Reasons that bring new units in instead of moving existing ones. */
    public const NEW_UNITS = ['purchase', 'grant'];

    /** Statuses an asset may be in for each type and reason. */
    private const FROM = [
        'in.transfer_in' => ['in_transit'], 'in.service_return' => ['maintenance'], 'in.loan_return' => ['loaned'],
        'out.transfer' => ['available'], 'out.service' => ['available'], 'out.loan' => ['available'],
        'out.sale' => ['available', 'maintenance'], 'out.disposal' => ['available', 'maintenance'],
        'assignment.assign' => ['available'], 'assignment.return' => ['assigned'],
        'adjustment.condition' => Asset::HELD, 'adjustment.value' => Asset::HELD, 'adjustment.location' => ['available', 'assigned', 'maintenance'], 'adjustment.found' => ['lost'],
        'lost' => Asset::HELD,
    ];

    /** Reasons where the branch chosen on the form filters the assets offered. */
    private const AT_BRANCH = ['out.transfer', 'out.service', 'out.loan', 'out.sale', 'out.disposal', 'assignment.assign'];

    public function __construct(private readonly Notices $notices) {}

    /** @return list<string> */
    public function startingStatuses(string $type, string $reason): array
    {
        return self::FROM["{$type}.{$reason}"] ?? self::FROM[$type] ?? [];
    }

    /** Whether the branch on the form decides which assets are offered, so changing it reloads the list. */
    public function filtersByBranch(string $type, string $reason): bool
    {
        return in_array("{$type}.{$reason}", [...self::AT_BRANCH, 'in.transfer_in'], true);
    }

    /** Assets the form may offer for this type and reason. */
    public function eligible(string $type, string $reason, ?int $branchId = null): Builder
    {
        return Asset::with(['item.category', 'branch', 'holder', 'destination'])
            ->whereIn('status', $this->startingStatuses($type, $reason))
            ->when($branchId && $type === 'in' && $reason === 'transfer_in', fn (Builder $query) => $query->where('destination_branch_id', $branchId))
            ->when($branchId && in_array("{$type}.{$reason}", self::AT_BRANCH, true), fn (Builder $query) => $query->where('asset_branch_id', $branchId))
            ->orderBy('asset_tag');
    }

    /**
     * Record one transaction and change the assets with it.
     *
     * @param  array<string, mixed>  $data  validated form: reason, transacted_on, asset_branch_id, destination_branch_id, employee_id, asset_ids,
     *                                      values (asset id => new book value), condition, counterparty, reference, total_value, notes, and for new units
     *                                      asset_item_id, quantity, unit_cost, serial_numbers, warranty_until
     */
    public function record(string $type, array $data, User $by, bool $demo = false): AssetTransaction
    {
        return DB::transaction(function () use ($type, $data, $by, $demo): AssetTransaction {
            $reason = $data['reason'];
            $project = empty($data['project_id']) ? null : Project::lockOpen((int) $data['project_id']);
            $new = $type === 'in' && in_array($reason, self::NEW_UNITS, true);
            $requestId = $type === 'assignment' && $reason === 'assign' ? ($data['asset_request_id'] ?? null) : null;
            $assetRequest = $requestId ? DB::table('asset_requests')->lockForUpdate()->find($requestId) : null;
            if ($requestId && $assetRequest?->status !== 'approved') {
                throw ValidationException::withMessages(['asset_ids' => 'Permintaan aset sudah berubah. Buka kembali daftar permintaan sebelum menyerahkan aset.']);
            }

            if (! $new) {
                $assets = Asset::whereIn('id', $data['asset_ids'] ?? [])->orderBy('id')->lockForUpdate()->get();
                $allowed = $this->startingStatuses($type, $reason);
                if ($assets->isEmpty() || $assets->contains(fn (Asset $asset) => ! in_array($asset->status, $allowed, true))) {
                    throw ValidationException::withMessages(['asset_ids' => 'Ada aset yang statusnya sudah berubah. Muat ulang halaman lalu pilih lagi.']);
                }
                if ($type === 'assignment') {
                    $data = $this->assignmentData($data, $assets, $assetRequest);
                }
            }

            $sourceProject = $project?->id;
            if (! $new && ! $sourceProject && $assets->pluck('project_id')->unique()->count() === 1) {
                $sourceProject = $assets->first()->project_id;
            }
            $transaction = AssetTransaction::create([
                'number' => $this->nextNumber($type, CarbonImmutable::parse($data['transacted_on'])), 'type' => $type, 'reason' => $reason,
                'transacted_on' => $data['transacted_on'], 'asset_branch_id' => $data['asset_branch_id'] ?? null, 'destination_branch_id' => $data['destination_branch_id'] ?? null,
                'employee_id' => $data['employee_id'] ?? null, 'asset_request_id' => $assetRequest?->id, 'counterparty' => $data['counterparty'] ?? null,
                'reference' => $data['reference'] ?? null, 'total_value' => $data['total_value'] ?? 0, 'notes' => $data['notes'] ?? null, 'created_by' => $by->id,
                'project_id' => $sourceProject, 'is_demo' => $demo,
            ]);

            if ($new) {
                $this->receiveNew($transaction, $data, $demo);
            } else {
                foreach ($assets as $asset) {
                    $changes = $this->changes($type, $reason, $asset, $data);
                    if (in_array($changes['status'] ?? null, ['lost', 'disposed'], true)) {
                        $changes['project_id'] = null;
                    } elseif ($project && in_array($type, ['in', 'assignment', 'adjustment'], true)) {
                        $changes['project_id'] = $project->id;
                    }
                    $this->apply($transaction, $asset, $changes);
                }
                if ($type === 'adjustment' && $reason === 'value') {
                    $transaction->update(['total_value' => $transaction->lines()->sum('amount')]);
                }
            }

            if ($transaction->asset_request_id) {
                DB::table('asset_requests')->where('id', $transaction->asset_request_id)->update(['status' => 'fulfilled', 'fulfilled_at' => now(), 'fulfilled_by' => $by->id, 'updated_at' => now()]);
            }
            if ($type === 'assignment' && $reason === 'assign' && $transaction->employee) {
                $this->notices->assetsHandedOver($transaction->employee, $transaction->lines()->with('asset.item')->get()->map(fn ($line): string => $line->asset->item->name)->all(), $transaction->number);
            }

            return $transaction;
        });
    }

    /** @param  Collection<int, Asset>  $assets */
    private function assignmentData(array $data, Collection $assets, ?object $assetRequest): array
    {
        if ($data['reason'] === 'return') {
            $holders = $assets->pluck('assigned_employee_id')->uniqueStrict();
            $holder = $holders->first() === null ? null : (int) $holders->first();
            if ($holders->count() !== 1 || (isset($data['employee_id']) && (int) $data['employee_id'] !== $holder)) {
                throw ValidationException::withMessages(['asset_ids' => 'Pilih aset dari satu pemakai untuk setiap berita acara pengembalian.']);
            }
            if ($assets->contains(fn (Asset $asset) => $asset->assigned_at && $asset->assigned_at->toDateString() > $data['transacted_on'])) {
                throw ValidationException::withMessages(['transacted_on' => 'Tanggal pengembalian tidak boleh lebih awal dari tanggal penyerahan.']);
            }
            $data['employee_id'] = $holder;

            return $data;
        }

        $branches = $assets->pluck('asset_branch_id')->uniqueStrict();
        $branch = (int) $branches->first();
        if ($branches->count() !== 1 || (isset($data['asset_branch_id']) && (int) $data['asset_branch_id'] !== $branch)) {
            throw ValidationException::withMessages(['asset_ids' => 'Pilih unit yang masih tersedia di cabang pengambilan.']);
        }
        if ($assetRequest && (
            (int) $data['employee_id'] !== (int) $assetRequest->employee_id
            || $assets->count() !== (int) $assetRequest->quantity
            || ($assetRequest->asset_item_id && $assets->contains(fn (Asset $asset) => (int) $asset->asset_item_id !== (int) $assetRequest->asset_item_id))
        )) {
            throw ValidationException::withMessages(['asset_ids' => 'Penerima, item, dan jumlah unit harus sesuai dengan permintaan aset yang disetujui.']);
        }
        $data['asset_branch_id'] = $branch;

        return $data;
    }

    /**
     * What happens to one asset.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function changes(string $type, string $reason, Asset $asset, array $data): array
    {
        $condition = $data['condition'] ?? $asset->condition;

        return match ("{$type}.{$reason}") {
            'in.transfer_in' => ['status' => 'available', 'asset_branch_id' => $asset->destination_branch_id ?? $data['asset_branch_id'], 'destination_branch_id' => null, 'condition' => $condition],
            'in.service_return', 'in.loan_return' => ['status' => 'available', 'condition' => $condition],
            'out.transfer' => ['status' => 'in_transit', 'destination_branch_id' => $data['destination_branch_id']],
            'out.service' => ['status' => 'maintenance'],
            'out.loan' => ['status' => 'loaned'],
            'out.sale', 'out.disposal' => ['status' => 'disposed', 'accumulated_depreciation' => $asset->acquisition_cost],
            'assignment.assign' => ['status' => 'assigned', 'assigned_employee_id' => $data['employee_id'], 'assigned_at' => $data['transacted_on'], 'condition' => $condition],
            'assignment.return' => ['status' => 'available', 'assigned_employee_id' => null, 'assigned_at' => null, 'asset_branch_id' => $data['asset_branch_id'] ?? $asset->asset_branch_id, 'condition' => $condition],
            'adjustment.condition' => ['condition' => $condition],
            'adjustment.value' => ['accumulated_depreciation' => max(0, $asset->acquisition_cost - (float) ($data['values'][$asset->id] ?? $asset->bookValue()))],
            'adjustment.location' => ['asset_branch_id' => $data['destination_branch_id']],
            'adjustment.found' => ['status' => 'available', 'asset_branch_id' => $data['asset_branch_id'] ?? $asset->asset_branch_id, 'condition' => $condition],
            default => ['status' => 'lost', 'assigned_employee_id' => null, 'assigned_at' => null, 'destination_branch_id' => null],
        };
    }

    /** @param array<string, mixed> $data */
    private function receiveNew(AssetTransaction $transaction, array $data, bool $demo): void
    {
        $item = AssetItem::with('category')->findOrFail($data['asset_item_id']);
        $serials = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($data['serial_numbers'] ?? '')))));
        $cost = (float) $data['unit_cost'];
        foreach (range(1, (int) $data['quantity']) as $index) {
            $asset = Asset::create([
                'asset_item_id' => $item->id, 'asset_branch_id' => $data['asset_branch_id'], 'asset_tag' => $this->nextTag($item->category->code, CarbonImmutable::parse($data['transacted_on'])),
                'serial_number' => $serials[$index - 1] ?? null, 'status' => 'available', 'condition' => $data['condition'] ?? 'good',
                'project_id' => $transaction->project_id,
                'is_demo' => $demo,
                'acquired_on' => $data['transacted_on'], 'acquisition_cost' => $cost, 'residual_value' => round($cost * $item->category->residual_percent / 100, 2),
                'depreciation_method' => $item->category->depreciation_method, 'useful_life_months' => $item->category->useful_life_months,
                'supplier' => $data['counterparty'] ?? null, 'purchase_reference' => $data['reference'] ?? null, 'warranty_until' => $data['warranty_until'] ?? null,
            ]);
            $transaction->lines()->create([
                'asset_id' => $asset->id, 'status_after' => 'available', 'branch_after_id' => $asset->asset_branch_id, 'condition_after' => $asset->condition,
                'value_after' => $cost, 'amount' => $cost, 'project_id' => $asset->project_id,
            ]);
        }
        $transaction->update(['total_value' => $cost * (int) $data['quantity']]);
    }

    /** @param array<string, mixed> $changes */
    private function apply(AssetTransaction $transaction, Asset $asset, array $changes, ?float $amount = null): void
    {
        $before = [$asset->status, $asset->asset_branch_id, $asset->condition, $asset->assigned_employee_id, $asset->bookValue()];
        $project = $transaction->project_id ?? $asset->project_id;
        $asset->fill($changes)->save();
        $transaction->lines()->create([
            'asset_id' => $asset->id, 'status_before' => $before[0], 'status_after' => $asset->status, 'branch_before_id' => $before[1], 'branch_after_id' => $asset->asset_branch_id,
            'condition_before' => $before[2], 'condition_after' => $asset->condition, 'employee_before_id' => $before[3], 'employee_after_id' => $asset->assigned_employee_id,
            'value_before' => $before[4], 'value_after' => $asset->bookValue(), 'amount' => $amount ?? round($asset->bookValue() - $before[4], 2),
            'project_id' => $project,
        ]);
    }

    /**
     * What a month of depreciation would write down, per asset.
     *
     * @return Collection<int, array{asset:Asset, amount:float}>
     */
    public function depreciationPreview(CarbonImmutable $month): Collection
    {
        $end = $month->endOfMonth()->startOfDay();

        return Asset::with(['item.category', 'branch'])->whereIn('status', Asset::HELD)->where('depreciation_method', '!=', 'none')
            ->whereDate('acquired_on', '<=', $end->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('depreciated_until')->orWhereDate('depreciated_until', '<', $end->toDateString()))
            ->orderBy('asset_tag')->get()
            ->map(fn (Asset $asset) => ['asset' => $asset, 'amount' => round(max(0, $this->expectedAccumulated($asset, $end) - $asset->accumulated_depreciation), 2)])
            ->filter(fn (array $row) => $row['amount'] > 0)->values();
    }

    /** Post a month of depreciation. Months go in order: none earlier than the last one posted, none in the future. */
    public function depreciate(CarbonImmutable $month, User $by, bool $demo = false): AssetTransaction
    {
        $code = $month->format('Y-m');
        if ($month->startOfMonth()->gt(CarbonImmutable::today()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => 'Depresiasi bulan yang belum berjalan belum bisa dicatat.']);
        }
        if (AssetTransaction::where('type', 'depreciation')->where('period_code', '>=', $code)->exists()) {
            throw ValidationException::withMessages(['month' => 'Depresiasi bulan ini atau sesudahnya sudah dicatat.']);
        }
        $rows = $this->depreciationPreview($month);
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['month' => 'Tidak ada aset yang perlu disusutkan bulan ini.']);
        }

        return DB::transaction(function () use ($month, $code, $rows, $by, $demo): AssetTransaction {
            $end = $month->endOfMonth()->startOfDay();
            $transaction = AssetTransaction::create([
                'number' => $this->nextNumber('depreciation', $end), 'type' => 'depreciation', 'transacted_on' => $end, 'period_code' => $code,
                'total_value' => $rows->sum('amount'), 'notes' => 'Depresiasi '.$month->translatedFormat('F Y'), 'created_by' => $by->id, 'is_demo' => $demo,
            ]);
            foreach ($rows as ['asset' => $asset, 'amount' => $amount]) {
                $this->apply($transaction, $asset, ['accumulated_depreciation' => $asset->accumulated_depreciation + $amount, 'depreciated_until' => $end], $amount);
            }

            return $transaction;
        });
    }

    /** Take back the newest month of depreciation, for when it was posted too early or with wrong data. */
    public function reverseDepreciation(AssetTransaction $transaction): void
    {
        $latest = AssetTransaction::where('type', 'depreciation')->orderByDesc('period_code')->first();
        if ($transaction->type !== 'depreciation' || $latest?->id !== $transaction->id) {
            throw ValidationException::withMessages(['month' => 'Hanya depresiasi bulan terakhir yang bisa dibatalkan.']);
        }
        DB::transaction(function () use ($transaction) {
            $transaction = AssetTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if (DB::table('accounting_asset_links')->whereIn('asset_transaction_line_id', $transaction->lines()->select('id'))->exists()) {
                throw ValidationException::withMessages(['month' => 'Balik jurnal depresiasi yang terhubung di Accounting sebelum membatalkan depresiasi di Modul Aset.']);
            }

            $previous = AssetTransaction::where('type', 'depreciation')->where('period_code', '<', $transaction->period_code)->orderByDesc('period_code')->first();
            foreach ($transaction->lines()->with('asset')->get() as $line) {
                $line->asset->update([
                    'accumulated_depreciation' => max(0, $line->asset->accumulated_depreciation - $line->amount),
                    'depreciated_until' => $previous && $previous->lines()->where('asset_id', $line->asset_id)->exists() ? $previous->transacted_on : null,
                ]);
            }
            $transaction->delete();
        });
    }

    /**
     * Depreciation that should have built up by the end of a month, counting the month of purchase.
     * Straight line spreads the depreciable amount evenly. Declining balance takes twice the
     * straight-line rate of what is left each month, and the rest in the last month of its life.
     */
    public function expectedAccumulated(Asset $asset, CarbonImmutable $end): float
    {
        $months = ($end->year * 12 + $end->month) - ($asset->acquired_on->year * 12 + $asset->acquired_on->month) + 1;
        $life = max(1, $asset->useful_life_months);
        $depreciable = max(0, $asset->acquisition_cost - $asset->residual_value);
        if ($months <= 0 || $asset->depreciation_method === 'none') {
            return 0;
        }
        if ($asset->depreciation_method === 'straight_line') {
            return min($depreciable, round($depreciable / $life * $months, 2));
        }
        $total = 0.0;
        foreach (range(1, min($months, $life)) as $month) {
            $total = $month === $life ? $depreciable : min($depreciable, $total + round(($asset->acquisition_cost - $total) * 2 / $life, 2));
        }

        return round($total, 2);
    }

    private function nextNumber(string $type, CarbonImmutable $date): string
    {
        $prefix = self::TYPES[$type][1].'-'.$date->format('ym').'-';
        $last = AssetTransaction::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }

    private function nextTag(string $category, CarbonImmutable $date): string
    {
        $prefix = $category.'-'.$date->format('y');
        $last = Asset::where('asset_tag', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('asset_tag')->value('asset_tag');

        return $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }
}
