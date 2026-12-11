<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class InventoryRequest extends Model
{
    public const TYPES = ['mr' => 'Material Request', 'pr' => 'Purchase Request'];

    public const STATUSES = [
        'pending' => 'Menunggu Persetujuan',
        'approved' => 'Disetujui',
        'fulfilled' => 'Sudah Dipenuhi',
        'converted' => 'Sudah Jadi PO',
        'rejected' => 'Ditolak',
    ];

    protected $fillable = [
        'type', 'document_number', 'request_date', 'needed_date', 'warehouse_id', 'project_id',
        'employee_id', 'source', 'status', 'current_level', 'max_level', 'notes', 'requested_by',
    ];

    protected function casts(): array
    {
        return [
            'request_date' => 'date',
            'needed_date' => 'date',
            'current_level' => 'integer',
            'max_level' => 'integer',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryRequestItem::class, 'request_id');
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(InventoryApproval::class, 'approvable')->orderBy('level');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(InventoryPurchaseOrder::class, 'request_id');
    }
}
