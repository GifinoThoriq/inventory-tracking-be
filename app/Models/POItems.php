<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class POItems extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'purchase_order_items';

    protected $fillable = [
        'po_id',
        'inventory_item_id',
        'qty',
        'discount_type',
        'discount',
        'total_cost_per_product',
        'include_inventory_tax'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function inventory()
    {
        return $this->belongsTo(InventoryItemMapping::class, 'inventory_item_id', 'id');
    }

}
