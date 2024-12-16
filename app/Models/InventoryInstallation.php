<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryInstallation extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inventory_installation';

    protected $fillable = [
        'inventory_id',
        'unit_inch_qty',
        'price',
        'price_type',
        'price_per_unit',
        'price_factor',
        'selling_price',
        'gross_margin'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }
}
