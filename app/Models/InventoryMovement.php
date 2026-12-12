<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    public const TYPES = [
        'grn' => 'Barang Masuk (GRN)',
        'issue' => 'Barang Keluar',
        'transfer_out' => 'Transfer Keluar',
        'transfer_in' => 'Transfer Masuk',
        'return_supplier' => 'Retur ke Supplier',
        'return_field' => 'Retur dari Lapangan',
        'adjustment' => 'Stock Adjustment',
        'opname' => 'Stock Opname',
    ];

    public const RECEIPT_SOURCES = [
        'purchase_po' => 'Pembelian (PO)',
        'project_supplier' => 'Supplier Project',
        'borrow' => 'Sistem Borrow / Pinjam',
    ];

    protected $fillable = [
        'document_number', 'transaction_type', 'receipt_source', 'movement_date', 'item_id', 'warehouse_id', 'location_id',
        'uom_id', 'input_qty', 'conversion_factor', 'direction', 'base_qty', 'signed_qty', 'balance_after',
        'unit_cost', 'total_cost', 'project_id', 'project_area_id', 'employee_id', 'project_client_id', 'supplier_id',
        'reference_type', 'reference_id', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'movement_date' => 'date',
            'input_qty' => 'float',
            'conversion_factor' => 'float',
            'base_qty' => 'float',
            'signed_qty' => 'float',
            'balance_after' => 'float',
            'unit_cost' => 'float',
            'total_cost' => 'float',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'location_id');
    }

    public function uom(): BelongsTo
    {
        return $this->belongsTo(InventoryUom::class, 'uom_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(ProjectClient::class, 'project_client_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InventorySupplier::class, 'supplier_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
