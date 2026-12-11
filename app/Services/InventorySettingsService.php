<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configuration and document auto-numbering for the Inventory module:
 * valuation method (FIFO vs Weighted Average), period lock date, prefixes, and approval roles.
 */
class InventorySettingsService
{
    /** @var array<string, string|null> */
    public const DEFAULTS = [
        'valuation_method' => 'average',
        'period_lock_date' => null,
        'number_reset' => 'monthly',
        'prefix_grn' => 'GRN',
        'prefix_out' => 'OUT',
        'prefix_trf' => 'TRF',
        'prefix_ret' => 'RET',
        'prefix_adj' => 'ADJ',
        'prefix_opn' => 'OPN',
        'prefix_mr' => 'MR',
        'prefix_pr' => 'PR',
        'prefix_po' => 'PO',
        'prefix_scn' => 'SCN',
        'mr_approval_l1_role' => 'Atasan',
        'mr_approval_l2_role' => 'Warehouse',
        'pr_approval_l1_role' => 'Atasan',
        'pr_approval_l2_role' => 'Finance',
    ];

    /** @return array<string, string|null> */
    public function all(): array
    {
        $stored = DB::table('inventory_settings')->pluck('value', 'key')->all();

        return array_combine(
            array_keys(self::DEFAULTS),
            array_map(fn (string $key) => array_key_exists($key, $stored) ? $stored[$key] : self::DEFAULTS[$key], array_keys(self::DEFAULTS))
        );
    }

    public function get(string $key): ?string
    {
        return $this->all()[$key] ?? null;
    }

    /** @param array<string, string|null> $values */
    public function save(array $values): void
    {
        $now = now();
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            $clean = is_string($value) ? trim($value) : $value;
            DB::table('inventory_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $clean === '' ? null : $clean, 'updated_at' => $now, 'created_at' => $now]
            );
        }
    }

    public function valuationMethod(): string
    {
        return $this->get('valuation_method') === 'fifo' ? 'fifo' : 'average';
    }

    public function periodLockDate(): ?string
    {
        return $this->get('period_lock_date');
    }

    public function assertDateOpen(string|CarbonInterface $date): void
    {
        $lock = $this->periodLockDate();
        if (! $lock) {
            return;
        }
        $target = ($date instanceof CarbonInterface ? $date : CarbonImmutable::parse($date))->toDateString();
        if ($target <= $lock) {
            throw ValidationException::withMessages([
                'date' => "Transaksi pada {$target} ditolak karena periode hingga {$lock} sudah ditutup buku.",
            ]);
        }
    }

    public function nextNumber(string $docType, string|CarbonInterface|null $date = null): string
    {
        $carbon = match (true) {
            $date instanceof CarbonInterface => CarbonImmutable::instance($date),
            is_string($date) && trim($date) !== '' => CarbonImmutable::parse($date),
            default => CarbonImmutable::today(),
        };

        $key = strtolower($docType);
        $prefix = strtoupper((string) ($this->get('prefix_'.$key) ?: $docType));
        $periodKey = $this->get('number_reset') === 'yearly'
            ? $carbon->format('Y')
            : $carbon->format('Ym');

        return DB::transaction(function () use ($key, $prefix, $periodKey): string {
            $row = DB::table('inventory_sequences')
                ->where('doc_type', $key)
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            $next = ($row?->last_number ?? 0) + 1;
            $now = now();
            if ($row) {
                DB::table('inventory_sequences')->where('id', $row->id)->update([
                    'last_number' => $next,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('inventory_sequences')->insert([
                    'doc_type' => $key,
                    'period_key' => $periodKey,
                    'last_number' => $next,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return sprintf('%s-%s-%04d', $prefix, $periodKey, $next);
        });
    }
}
