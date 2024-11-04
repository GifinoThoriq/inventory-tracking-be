<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryItemMapping extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inventory_items_mapping';

    protected $fillable = [
        'inventory_id',
        'supplier_id',
        'discount_1',
        'discount_type_1',
        'product_cost_1',
        'discount_2',
        'discount_type_2',
        'product_cost_2',
        'price_factor',
        'qty',
        'selling_price',
        'is_default',
        'gross_margin'
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }

    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }
}
