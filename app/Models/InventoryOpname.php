<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryOpname extends Model
{
    public const STATUSES = ['draft' => 'Draf Hitungan', 'posted' => 'Diposting'];

    protected $fillable = ['document_number', 'opname_date', 'warehouse_id', 'status', 'notes', 'created_by', 'posted_by', 'posted_at'];

    protected function casts(): array
    {
        return ['opname_date' => 'date', 'posted_at' => 'datetime'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryOpnameItem::class, 'opname_id');
    }
}
