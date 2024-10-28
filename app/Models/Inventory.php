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
        'code',
        'alias',
        'description',
        'unit_id',
        'unit_report_id',
        'supplier_product_id',
        'sub_category',
        'manufacturer',
        'price_list',
        'tax',
        'inventory_source',
        'hs_code',
        'attachment_path',
        'status'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function poInventory()
    {
        return $this->hasMany(POInventory::class, 'inventory_id', 'id');
    }

    public function inventory_items()
    {
        return $this->hasMany(InventoryItemMapping::class, 'inventory_id', 'id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    public function unit_report()
    {
        return $this->belongsTo(UnitOfReport::class, 'unit_report_id', 'id');
    }

    public function supplierProduct()
    {
        return $this->belongsTo(SupplierProduct::class, 'supplier_product_id', 'id');
    }
}
