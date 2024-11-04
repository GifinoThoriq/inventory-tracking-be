<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierProductMapping extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'supplier_product_mapping';

    protected $fillable = [
        'product_id',
        'supplier_id',
        'sub_category',
        'manufacture'
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }

    public function product()
    {
        return $this->belongsTo(SupplierProduct::class, 'product_id', 'id');
    }

    public function manufacture_relation()
    {
        return $this->belongsTo(Manufacture::class, 'manufacture', 'id');
    }

    public function sub_category_relation()
    {
        return $this->belongsTo(InventorySubCategory::class, 'sub_category', 'id');
    }
}
