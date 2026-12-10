<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class PayrollPeriod extends Model
{
    public const STATUSES = ['draft' => 'Draf', 'calculated' => 'Sudah dihitung', 'approved' => 'Disetujui', 'paid' => 'Dibayar'];

    protected $fillable = [
        'period_code', 'starts_on', 'ends_on', 'payment_date', 'status', 'processed_by', 'processed_at',
        'approved_by', 'approved_at', 'paid_by', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'payment_date' => 'immutable_date',
            'processed_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'paid_at' => 'immutable_datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /** Amounts may still change: not approved and not paid. */
    public function isOpen(): bool
    {
        return in_array($this->status, ['draft', 'calculated'], true);
    }

    public function lockForBonusEdit(): self
    {
        $locked = self::whereKey($this)->lockForUpdate()->firstOrFail();
        if (! $locked->isOpen()) {
            throw ValidationException::withMessages(['period' => 'Periode gaji sudah dikunci. Buka kembali periode sebelum mengubah bonus.']);
        }

        return $locked;
    }

    public function invalidateCalculation(): void
    {
        if ($this->status === 'calculated') {
            $this->update(['status' => 'draft', 'processed_by' => null, 'processed_at' => null]);
        }
    }

    /** Month name the pay belongs to, e.g. "November 2026". */
    public function title(): string
    {
        return $this->ends_on->translatedFormat('F Y');
    }
}
