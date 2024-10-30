<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssemblyItems extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'assembly_items';

    protected $fillable = [
        'assembly_id',
        'inventory_id',
        'qty',
        'total_qty',
        'type',
        'each_product_cost',
        'total_product_cost'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    // Relationship when type is 'inventory'
    public function inventory()
    {
        return $this->belongsTo(InventoryItemMapping::class, 'inventory_id', 'id');
    }

    // Relationship when type is 'assembly'
    public function assemblyInventory()
    {
        return $this->belongsTo(AssemblyInventory::class, 'inventory_id', 'id');
    }
}
