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
        'product_code',
        'unit_id',
        'product_category_id',
        'quantity',
        'unit_cost',
        'selling_price',
        'supplier_id',
        'pic'
    ];

    public function photos()
    {
        return $this->hasMany(InventoryPhotos::class, 'inventory_id', 'id');
    }

    public function poInventory()
    {
        return $this->hasMany(POInventory::class, 'inventory_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'pic', 'user_id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    public function product_category()
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id', 'id');
    }
}
