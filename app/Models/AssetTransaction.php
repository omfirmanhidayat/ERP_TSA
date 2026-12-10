<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One movement document: goods received, sent out, handed over, adjusted, lost, or a month of depreciation. */
class AssetTransaction extends Model
{
    protected $fillable = [
        'number', 'type', 'reason', 'transacted_on', 'asset_branch_id', 'destination_branch_id', 'employee_id', 'asset_request_id',
        'counterparty', 'reference', 'total_value', 'period_code', 'notes', 'created_by', 'project_id', 'is_demo',
    ];

    protected function casts(): array
    {
        return ['transacted_on' => 'immutable_date', 'total_value' => 'float'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AssetTransactionLine::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(AssetBranch::class, 'asset_branch_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(AssetBranch::class, 'destination_branch_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
