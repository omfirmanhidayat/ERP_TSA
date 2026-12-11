<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventorySupplier extends Model
{
    protected $fillable = ['code', 'name', 'contact_name', 'phone', 'email', 'address', 'npwp', 'payment_terms', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
