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
        'inventory_id',
        'qty',
        'product_cost',
        'discount_type',
        'discount',
        'discount_price',
        'total_cost_per_product'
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
