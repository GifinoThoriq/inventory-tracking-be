<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inventory';

    protected $fillable = [
        'name',
        'code',
        'description',
        'unit_id',
        'supplier_product_id',
        'supplier_id',
        'price_list',
        'discount',
        'discount_price',
        'tax',
        'discount_type',
        'product_cost',
        'price_factor',
        'selling_price',
        'status',
        'qty'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function poInventory()
    {
        return $this->hasMany(POInventory::class, 'inventory_id', 'id');
    }

    public function pic()
    {
        return $this->hasMany(InventoryPIC::class, 'inventory_id', 'id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    public function supplierProduct()
    {
        return $this->belongsTo(SupplierProduct::class, 'supplier_product_id', 'id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }
}
