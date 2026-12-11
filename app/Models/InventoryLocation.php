<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryLocation extends Model
{
    protected $fillable = ['warehouse_id', 'code', 'rack', 'bin', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function label(): string
    {
        $parts = array_filter([$this->code, $this->rack ? 'Rak '.$this->rack : null, $this->bin ? 'Bin '.$this->bin : null]);

        return $this->name.' ('.implode(' · ', $parts).')';
    }
}
