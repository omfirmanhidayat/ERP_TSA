<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one transaction did to one asset, before and after. */
class AssetTransactionLine extends Model
{
    protected $fillable = [
        'asset_transaction_id', 'asset_id', 'status_before', 'status_after', 'branch_before_id', 'branch_after_id', 'condition_before', 'condition_after',
        'employee_before_id', 'employee_after_id', 'value_before', 'value_after', 'amount', 'project_id',
    ];

    protected function casts(): array
    {
        return ['value_before' => 'float', 'value_after' => 'float', 'amount' => 'float'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function employeeBefore(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_before_id');
    }

    public function branchAfter(): BelongsTo
    {
        return $this->belongsTo(AssetBranch::class, 'branch_after_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(AssetTransaction::class, 'asset_transaction_id');
    }
}
